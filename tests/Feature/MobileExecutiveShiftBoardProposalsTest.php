<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GoodsReceipt;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\MobileExecutiveShiftBoardProposalsFixture;
use Tests\TestCase;

final class MobileExecutiveShiftBoardProposalsTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/mobile/v1/executive/shift-board/proposals';

    private const CAPABILITY = 'executive.shift-board.proposals.read';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.executive_shift_board_proposals' => true]);
        foreach (['administracion' => Role::ADMINISTRACION, 'direccion' => Role::SUPERADMIN, 'almacen' => Role::ALMACEN] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'active' => true,
            ]);
        }
        Mail::fake();
        Http::preventStrayRequests();
    }

    public function test_both_roles_page_and_filter_only_accredited_pair_and_preserve_sources(): void
    {
        $fixture = new MobileExecutiveShiftBoardProposalsFixture('RL31DEC82A001');
        $manifest = $fixture->seed();
        $query = $this->query($manifest);
        $external = $this->query($manifest, 'otherClientId', 'otherWarehouseId');
        $crossed = $this->query($manifest, 'clientId', 'otherWarehouseId');
        $first = $manifest['proposals'][0];
        $second = $manifest['proposals'][1];
        $third = $manifest['proposals'][2];
        $this->assertSame(['recepcion', 'recepcion', 'carga'], array_column($manifest['proposals'], 'type'));
        $this->assertSame(['MOB-RL31DEC82A001-DOC-A1', 'MOB-RL31DEC82A001-DOC-A2', 'LAB-31DEC82A001-P'], array_column($manifest['proposals'], 'reference'));
        $this->assertSame([today()->toDateString(), today()->toDateString(), today()->addWeekday()->toDateString()], array_column($manifest['proposals'], 'referenceDate'));
        $scope = ['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']];
        foreach (['adminLogin', 'executiveLogin'] as $login) {
            $this->signIn($manifest[$login]);
            $session = $this->getJson('/api/mobile/v1/me')->assertOk()->json('capabilities');
            $capability = collect($session)->firstWhere('key', self::CAPABILITY);
            $this->assertSame([$scope], collect($capability['scopes'])->map(fn ($pair): array => array_intersect_key($pair, $scope))->all());
            $this->getJson($query.'&limit=1')->assertOk()->assertExactJson($scope + ['items' => [$first], 'page' => 1, 'nextPage' => 2]);
            $this->getJson($query.'&limit=1&page=2')->assertOk()->assertExactJson($scope + ['items' => [$second], 'page' => 2, 'nextPage' => 3]);
            $this->getJson($query.'&limit=1&page=3')->assertOk()->assertExactJson($scope + ['items' => [$third], 'page' => 3, 'nextPage' => null]);
            $this->getJson($query.'&type=carga')->assertOk()->assertExactJson($scope + ['items' => [$third], 'page' => 1, 'nextPage' => null]);
            $this->getJson($query.'&type=recepcion')->assertOk()->assertJsonPath('items', [$first, $second]);
            $this->getJson($query.'&type=reposicion')->assertOk()->assertJsonPath('items', []);
            $this->getJson($external)->assertNotFound()->assertJsonMissingPath('items');
            $this->getJson($crossed)->assertNotFound();
        }
        $this->signIn($manifest['controlLogin']);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson($query)->assertForbidden();
        $this->assertSame(0, $fixture->audit($manifest['baseline'])['shiftBoardProposalsChanges']);
        $this->assertSame(['retiredAccounts' => 3, 'retiredWarehouses' => 2, 'receiptTaskCreationScopesRetired' => 5, 'receiptTaskCreationClientsArchived' => 2], $fixture->close());
        $this->getJson($query)->assertUnauthorized();
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    public function test_validates_filters_and_rechecks_live_scopes_flag_and_legacy_source_fields(): void
    {
        $fixture = new MobileExecutiveShiftBoardProposalsFixture('RL31DEC82A002');
        $manifest = $fixture->seed();
        $query = $this->query($manifest);
        $this->getJson($query)->assertUnauthorized();
        $this->signIn($manifest['adminLogin']);
        foreach (['&type=adivinado', '&clientIds[]=1', '&page=1001', '&limit=51', '&type=', '&warehouseId=0001'] as $invalid) {
            $this->getJson($query.$invalid)->assertUnprocessable();
        }
        $this->getJson(self::PATH.'?clientId='.$manifest['clientId'])->assertUnprocessable();
        $this->postJson($query)->assertMethodNotAllowed();

        config(['shift_board.proposal_priorities.carga' => -5]);
        $this->getJson($query.'&limit=1')->assertOk()->assertJsonPath('items.0.type', 'carga');
        $receipt = GoodsReceipt::query()->where('receipt_number', $manifest['proposals'][0]['reference'])->sole();
        DB::table('goods_receipts')->where('id', $receipt->id)->update(['receipt_number' => null, 'received_at' => '2026-02-31 13:15:00']);
        $this->getJson($query.'&type=recepcion')->assertOk()->assertJsonFragment([
            'type' => 'recepcion', 'reference' => null, 'referenceDate' => null,
        ]);
        $scope = OperationalTaskScope::query()->where('user_id', User::query()->where('email', $manifest['adminLogin'])->sole()->id)->sole();
        $scope->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson($query)->assertNotFound();
        $this->signIn($manifest['executiveLogin']);
        config(['mobile.executive_shift_board_proposals' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson($query)->assertNotFound();
    }

    private function query(array $manifest, string $client = 'clientId', string $warehouse = 'warehouseId'): string
    {
        return self::PATH.'?'.http_build_query(['clientId' => $manifest[$client], 'warehouseId' => $manifest[$warehouse]]);
    }

    private function signIn(string $login): void
    {
        $session = app(MobileSessionService::class)->signIn(Request::create('https://localhost:18191'), $login, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web']);
        $this->withToken($session['accessToken']);
    }
}
