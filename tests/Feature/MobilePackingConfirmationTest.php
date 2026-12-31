<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobilePackingConfirmation;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\PackingStation;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobilePackingLabFixture;
use Tests\TestCase;

final class MobilePackingConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private User $other;

    private User $admin;

    private array $fixture;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_confirm' => true, 'mobile.packing_parcel' => true]);
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $this->actor('aurora', Role::CLIENTE, $client);
        $this->admin = $this->actor('administracion', Role::ADMINISTRACION);
        $this->operator = $this->actor('almacen', Role::ALMACEN);
        $this->other = $this->actor('almacen2', Role::ALMACEN);
        $this->fixture = (new MobilePackingLabFixture('RL30DEC32F7'))->seed();
        $this->path = '/api/mobile/v1/tasks/packing/'.$this->fixture['packingId'];
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $this->fixture['packingWarehouseId'],
            'user_id' => $this->admin->id, 'enabled' => true,
        ]);
    }

    public function test_the_canonical_confirmation_is_atomic_recoverable_and_keeps_shipping_and_stock_untouched(): void
    {
        $this->authenticate($this->operator);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'packing.confirm']);
        $before = $this->getJson($this->path.'/confirmation-context')->assertOk()->assertJsonPath('parcels', 1)
            ->assertJsonPath('remainingUnits', 5)->assertJsonPath('precondition', null);
        $this->postJson($this->path.'/confirm', ['precondition' => str_repeat('0', 64)], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertSame($this->fixture['packingWarehouseId'], $before->json('warehouseId'));

        $this->fillTheJob();
        $precondition = $this->precondition();
        $key = (string) Str::uuid();
        $input = ['precondition' => $precondition];
        $receipt = $this->postJson($this->path.'/confirm', $input, ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('state', 'packed')->json();
        $this->getJson($this->path.'/confirmation-context')->assertOk()->assertJsonPath('state', 'packed')
            ->assertJsonPath('parcels', 2)->assertJsonPath('remainingUnits', 0)->assertJsonPath('precondition', null);

        $this->authenticate($this->other);
        $this->getJson($this->path.'/confirmation-operations/'.$key)->assertNotFound();
        $this->postJson($this->path.'/confirm', $input, ['Idempotency-Key' => $key])->assertNotFound();
        $this->authenticate($this->admin);
        $this->getJson($this->path.'/confirmation-context')->assertForbidden();
        $this->authenticate($this->operator);
        $this->getJson($this->path.'/confirmation-operations/'.$key)->assertOk()->assertExactJson($receipt);
        $this->postJson($this->path.'/confirm', $input, ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($this->path.'/confirm', ['precondition' => str_repeat('0', 64)], ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($this->path.'/confirm', $input, ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseHas('audit_logs', ['event' => MobilePackingConfirmation::EVENT, 'correlation_id' => $key, 'source' => 'mobile']);
        $this->assertDatabaseHas('packing_jobs', [
            'id' => $this->fixture['packingId'], 'state' => 'packed', 'packed_by' => $this->operator->id,
            'handed_by' => null, 'handed_at' => null, 'goods_dispatch_id' => null,
        ]);
        $this->assertDatabaseCount('packing_parcels', 2);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        DB::table('packing_profiles')->where('warehouse_id', $this->fixture['packingWarehouseId'])->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'packing.confirm']);
        $this->getJson($this->path.'/confirmation-operations/'.$key)->assertOk()->assertExactJson($receipt);
        $this->getJson($this->path.'/confirmation-context')->assertConflict();
    }

    public function test_the_gate_excludes_non_unit_work_and_does_not_change_the_parcel_route(): void
    {
        $this->authenticate($this->operator);
        config(['mobile.packing_confirm' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'packing.confirm']);
        $this->getJson($this->path.'/confirmation-context')->assertNotFound();
        $this->fillTheJob();
        config(['mobile.packing_confirm' => true, 'mobile.packing_parcel' => false]);
        $this->getJson($this->path.'/parcel-context')->assertNotFound();
        $valid = $this->precondition();
        $this->postJson($this->path.'/confirm', ['precondition' => $valid, 'dispatch_id' => 1], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable();
        $order = MerchandiseRequest::query()->where('notes', 'MOB-RL30DEC32F7-PACK-A')->sole();
        $order->lines()->update(['line_type' => 'pallet']);
        $this->getJson($this->path.'/confirmation-context')->assertOk()->assertJsonPath('remainingUnits', 0)
            ->assertJsonPath('precondition', null);
        $this->postJson($this->path.'/confirm', ['precondition' => $valid], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_failed_audit_rolls_back_and_reopening_invalidates_the_precondition_but_not_the_receipt(): void
    {
        $this->freezeSecond();
        $this->authenticate($this->operator);
        $this->fillTheJob();
        $precondition = $this->precondition();
        $key = (string) Str::uuid();
        $failAudit = true;
        DB::listen(static function (QueryExecuted $query) use (&$failAudit): void {
            if ($failAudit && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array(MobilePackingConfirmation::EVENT, $query->bindings, true)) {
                throw new RuntimeException('Auditoría sintética interrumpida.');
            }
        });
        $this->postJson($this->path.'/confirm', ['precondition' => $precondition], ['Idempotency-Key' => $key])->assertServerError();
        $failAudit = false;
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertDatabaseMissing('audit_logs', ['event' => MobilePackingConfirmation::EVENT]);
        $this->assertDatabaseHas('packing_jobs', ['id' => $this->fixture['packingId'], 'state' => 'pending', 'packed_at' => null]);
        $this->assertSame($precondition, $this->precondition());
        $receipt = $this->postJson($this->path.'/confirm', ['precondition' => $precondition], ['Idempotency-Key' => $key])->assertOk()->json();

        app(PackingStation::class)->reopen($this->admin, (int) $this->fixture['packingId'], 'Revisión sintética', (string) Str::uuid());
        $this->getJson($this->path.'/confirmation-operations/'.$key)->assertOk()->assertExactJson($receipt);
        $this->assertNotSame($precondition, $this->precondition());
        $this->postJson($this->path.'/confirm', ['precondition' => $precondition], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($this->path.'/confirm', ['precondition' => $precondition], ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseHas('packing_jobs', ['id' => $this->fixture['packingId'], 'state' => 'pending', 'packed_at' => null]);
    }

    private function fillTheJob(): void
    {
        $context = $this->getJson($this->path.'/parcel-context')->assertOk();
        $this->postJson($this->path.'/parcels', [
            'lineId' => $context->json('lines.0.id'), 'quantityUnits' => 5, 'packaging' => 'box',
            'weightGrams' => 1200, 'lengthMm' => 300, 'widthMm' => 200, 'heightMm' => 150,
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    }

    private function precondition(): string
    {
        $value = $this->getJson($this->path.'/confirmation-context')->assertOk()->assertJsonPath('state', 'pending')
            ->assertJsonPath('remainingUnits', 0)->json('precondition');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $value);

        return $value;
    }

    public function test_supervisor_reopens_a_packed_job_once_without_invalidating_its_parcels(): void
    {
        $job = (int) $this->fixture['packingId'];
        $this->authenticate($this->operator);
        $this->fillTheJob();
        $station = app(PackingStation::class);
        $station->advance($this->operator, $job, 'confirm');
        $this->authenticate($this->admin);
        $path = $this->path;
        $this->getJson($path.'/reopen-context')->assertNotFound();

        config(['mobile.packing_reopen' => true]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'packing.reopen']);
        $context = $this->getJson($path.'/reopen-context')->assertOk()->assertJsonPath('state', 'packed')->json();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $context['precondition']);
        $parcels = DB::table('packing_parcels')->where('packing_job_id', $job)->orderBy('id')->get()->toJson();
        $key = (string) Str::uuid();
        $command = ['precondition' => $context['precondition'], 'reason' => 'Revisión de la colocación del contenido'];
        $headers = ['Idempotency-Key' => $key];
        $this->postJson($path.'/reopen', array_replace($command, ['reason' => ' ']), $headers)->assertUnprocessable();
        $this->authenticate($this->operator);
        $this->postJson($path.'/reopen', $command, $headers)->assertForbidden();
        $this->authenticate($this->admin);

        $receipt = $this->postJson($path.'/reopen', $command, $headers)->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('state', 'reopened')->json();
        $this->getJson($path.'/reopen-context')->assertOk()->assertJsonPath('state', 'pending')->assertJsonPath('precondition', null);
        $this->authenticate($this->admin);
        $this->getJson($path.'/reopen-operations/'.$key)->assertOk()->assertExactJson($receipt);
        $this->postJson($path.'/reopen', $command, $headers)->assertOk()->assertExactJson($receipt);
        $this->postJson($path.'/reopen', array_replace($command, ['reason' => 'Motivo diferente']), $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->assertDatabaseHas('audit_logs', ['event' => 'packing.reopened', 'correlation_id' => $key, 'source' => 'mobile']);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'packing.reopened')->count());

        $station->advance($this->operator, $job, 'confirm');
        $newContext = $this->getJson($path.'/reopen-context')->assertOk()->assertJsonPath('state', 'packed')->json();
        $this->assertNotSame($context['precondition'], $newContext['precondition']);
        $this->postJson($path.'/reopen', $command, ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($path.'/reopen-operations/'.$key)->assertOk()->assertExactJson($receipt);
        $this->assertSame($parcels, DB::table('packing_parcels')->where('packing_job_id', $job)->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);

        OperationalTaskScope::query()->where('user_id', $this->admin->id)->update(['enabled' => false]);
        $this->getJson($path.'/reopen-operations/'.$key)->assertForbidden();
    }

    private function actor(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'active' => true, 'client_id' => $client?->id, 'email' => $name.'@mobile-lab.test',
        ]);
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }
}
