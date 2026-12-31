<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\DailyOperationDay;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\MobileExecutiveDailyOperationsAuditException;
use Tests\Support\MobileExecutiveDailyOperationsFixture;
use Tests\TestCase;

final class MobileExecutiveDailyOperationsTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/mobile/v1/executive/daily-operations';

    private const CAPABILITY = 'executive.daily-operations.read';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.executive_daily_operations' => true]);
        foreach (['direccion' => Role::SUPERADMIN, 'administracion' => Role::ADMINISTRACION, 'almacen' => Role::ALMACEN] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'active' => true,
            ]);
        }
        Mail::fake();
        Http::preventStrayRequests();
    }

    public function test_direction_reads_registered_days_and_lines_for_the_selected_active_client_only(): void
    {
        $fixture = new MobileExecutiveDailyOperationsFixture('RL31DEC83A001');
        $manifest = $fixture->seed();
        $this->signIn($manifest['executiveLogin']);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => self::CAPABILITY]);
        $query = $this->query($manifest['clientId'], $manifest['date']);
        $this->assertSame([37, 43, 10, 39], array_slice(array_values($manifest['day']), 0, 4));
        $this->assertSame([12, 12, 3, 9], array_slice(array_values($manifest['otherDay']), 0, 4));
        $this->assertSame([6, 0, 4, 2, 2, 1, 0, 0, 0], array_values($manifest['day']['sectionTotals']));
        $this->assertSame([6, 1, 4, 1, 1, 2], array_column($manifest['items'], 'quantity'));
        $this->getJson($query)->assertOk()->assertExactJson($this->expected($manifest['clientId'], $manifest['date'], $manifest['day'], $manifest['items']));
        $this->getJson($query.'&page=3&limit=1')->assertOk()->assertExactJson(
            $this->expected($manifest['clientId'], $manifest['date'], $manifest['day'], [$manifest['items'][2]], 3, 4),
        );
        $this->getJson($query.'&page=6&limit=1')->assertOk()->assertExactJson(
            $this->expected($manifest['clientId'], $manifest['date'], $manifest['day'], [$manifest['items'][5]], 6),
        );
        $this->getJson($query.'&page=7&limit=1')->assertOk()->assertExactJson(
            $this->expected($manifest['clientId'], $manifest['date'], $manifest['day'], [], 7),
        );
        $this->getJson($this->query($manifest['otherClientId'], $manifest['date']))->assertOk()->assertExactJson(
            $this->expected($manifest['otherClientId'], $manifest['date'], $manifest['otherDay'], $manifest['otherItems']),
        );
        $this->getJson($this->query($manifest['clientId'], $manifest['emptyDate']))->assertOk()->assertExactJson(
            $this->expected($manifest['clientId'], $manifest['emptyDate'], null, []),
        );
        $this->getJson($this->query($manifest['otherClientId'], $manifest['emptyDate']))->assertOk()->assertJsonPath('day.openingPallets', 0)
            ->assertJsonPath('day.expectedPalletsTomorrow', 0)->assertJsonPath('items', []);
        $this->getJson($this->query($manifest['inactiveClientId'], $manifest['date']))->assertNotFound()->assertJsonMissingPath('day');
        $this->getJson($this->query('99999', $manifest['date']))->assertNotFound()->assertJsonMissingPath('day');
        $this->assertSame(0, $fixture->audit($manifest['baseline'])['dailyOperationsChanges']);
        $this->assertSame(['retiredAccounts' => 3, 'retiredScopes' => 2, 'retiredWarehouses' => 3, 'retiredClients' => 2, 'archivedClients' => 3], $fixture->close());
        $this->getJson($query)->assertUnauthorized();
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    public function test_a_warehouse_pair_never_grants_a_client_wide_ledger(): void
    {
        $manifest = (new MobileExecutiveDailyOperationsFixture('RL31DEC83A002'))->seed();
        $query = $this->query($manifest['clientId'], $manifest['date']);
        $this->getJson($query)->assertUnauthorized();
        $portal = User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->create(['client_id' => $manifest['clientId']]);
        $tenantExecutive = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())
            ->create(['client_id' => $manifest['clientId']]);
        foreach ([$manifest['adminLogin'], $manifest['controlLogin'], $portal->email, $tenantExecutive->email] as $login) {
            $this->signIn($login);
            $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
            $this->getJson($query)->assertForbidden()->assertJsonMissingPath('day');
        }
        $this->signIn($manifest['executiveLogin']);
        config(['mobile.executive_daily_operations' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson($query)->assertNotFound();
        config(['mobile.variant' => 'baseline', 'mobile.executive_daily_operations' => true]);
        $this->getJson($query)->assertNotFound();
    }

    public function test_date_validation_uses_madrid_and_reads_saved_values_without_recalculation(): void
    {
        $this->travelTo(Carbon::parse('2030-07-14 22:30:00', 'UTC'));
        $fixture = new MobileExecutiveDailyOperationsFixture('RL31DEC83A003');
        $manifest = $fixture->seed();
        $this->signIn($manifest['executiveLogin']);
        $query = self::PATH.'?clientId='.$manifest['clientId'];
        $this->getJson($query)->assertOk()->assertJsonPath('date', '2030-07-15')->assertJsonPath('day', null);
        foreach (['&date=2030-02-31', '&date=0999-12-31', '&date=10000-01-01', '&date=2030-7-02', '&date=2030-07-14T22%3A30%3A00Z', '&date=', '&warehouseId=1', '&page=1001', '&limit=51', '&clientId=01'] as $invalid) {
            $this->getJson($query.$invalid)->assertUnprocessable();
        }
        $this->getJson($query.'&date=1000-01-01')->assertOk()->assertJsonPath('day', null);
        $this->getJson($query.'&date=9999-12-31')->assertOk()->assertJsonPath('day', null);
        $this->postJson($query)->assertMethodNotAllowed();
        $this->getJson(self::PATH)->assertUnprocessable();
        $selected = DailyOperationDay::query()->where('client_id', $manifest['clientId'])->whereDate('operation_date', $manifest['date'])->sole();
        $selected->update(['stored_pallets_today' => null, 'moved_pallets_today' => 88]);
        DailyOperationDay::query()->create(['operation_date' => $manifest['emptyDate'], 'client_id' => null, 'opening_pallets' => 99]);
        DB::table('daily_operation_lines')->insert([
            'day_id' => $selected->id, 'section' => 'historica_desconocida', 'counterparty_name' => 'Privada', 'pallets' => 100,
        ]);
        $this->getJson($this->query($manifest['clientId'], $manifest['date']))->assertOk()->assertExactJson($this->expected(
            $manifest['clientId'], $manifest['date'], array_replace($manifest['day'], ['storedPalletsToday' => null, 'movedPalletsToday' => 88]), $manifest['items'],
        ));
        $this->getJson($this->query($manifest['clientId'], $manifest['emptyDate']))->assertOk()->assertJsonPath('day', null)->assertJsonPath('items', []);
        $this->assertNull($selected->fresh()->stored_pallets_today);
        Client::query()->whereKey($manifest['clientId'])->update(['active' => false]);
        $this->getJson($this->query($manifest['clientId'], $manifest['date']))->assertNotFound();
        $this->expectException(MobileExecutiveDailyOperationsAuditException::class);
        $this->expectExceptionMessage('dias');
        $fixture->audit($manifest['baseline']);
    }

    private function query(string $client, string $date): string
    {
        return self::PATH.'?'.http_build_query(['clientId' => $client, 'date' => $date]);
    }

    private function expected(string $client, string $date, ?array $day, array $items, int $page = 1, ?int $next = null): array
    {
        return ['clientId' => $client, 'date' => $date, 'day' => $day, 'items' => $items, 'page' => $page, 'nextPage' => $next];
    }

    private function signIn(string $login): void
    {
        $session = app(MobileSessionService::class)->signIn(Request::create('https://localhost:18191'), $login, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web']);
        $this->withToken($session['accessToken']);
    }
}
