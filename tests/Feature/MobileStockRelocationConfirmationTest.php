<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class MobileStockRelocationConfirmationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_the_candidate_is_hidden_when_disabled_and_has_no_precondition(): void
    {
        [$batch, $origin, $destination, $actor] = $this->fixtures();
        $token = $this->signIn($actor);
        $this->getJson('/api/mobile/v1/me', $this->headers($token))->assertOk()->assertJsonMissing(['key' => 'stock.relocate']);
        $this->preflight($batch, $destination, $token)->assertOk()->assertJsonMissingPath('relocationPrecondition');
        $this->confirm($batch, [], (string) Str::uuid(), $token)->assertNotFound();
        $this->getJson('/api/mobile/v1/stock/relocations/history', $this->headers($token))->assertNotFound();
        $this->assertSame($origin->id, $batch->fresh()->location_id);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_replay_survives_a_new_session_with_one_movement_audit_and_receipt(): void
    {
        config(['mobile.relocations_enabled' => true]);
        [$batch, $origin, $destination, $actor] = $this->fixtures();
        $token = $this->signIn($actor);
        $this->getJson('/api/mobile/v1/me', $this->headers($token))->assertJsonFragment(['key' => 'stock.relocate']);
        $body = $this->confirmationBody($batch, $origin, $destination, $token);
        $key = (string) Str::uuid();
        $receipt = $this->confirm($batch, $body, $key, $token)->assertOk()
            ->assertJsonPath('operation', 'stock.relocate')->assertJsonPath('key', $key)
            ->assertJsonPath('originLocationId', (string) $origin->id)
            ->assertJsonPath('destinationLocationId', (string) $destination->id)->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', headers: $this->headers($token))->assertNoContent();
        $this->receipt($key, $token)->assertUnauthorized();
        $newToken = $this->signIn($actor);
        $this->receipt($key, $newToken)->assertOk()->assertExactJson($receipt);
        $this->confirm($batch, $body, $key, $newToken)->assertOk()->assertExactJson($receipt);
        $this->confirm($batch, array_replace($body, ['precondition' => str_repeat('a', 64)]), $key, $newToken)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->confirm($batch, $body, (string) Str::uuid(), $newToken)->assertConflict()->assertJsonPath('code', 'stock_changed');

        $movement = InventoryMovement::query()->sole();
        $this->assertSame((int) $destination->id, $batch->fresh()->location_id);
        $this->assertSame(5, $batch->fresh()->quantity_units);
        $this->assertSame(0, $movement->units_delta);
        $this->assertSame(0, $movement->full_pallets_delta);
        $this->assertSame('0.00', $movement->warehouse_pallets_delta);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseHas('mobile_operation_receipts', ['operation_key' => $key, 'inventory_movement_id' => $movement->id]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'stock_batch_relocated')->count());
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'stock_batch_relocated', 'correlation_id' => $receipt['correlationId'], 'source' => 'mobile',
        ]);
    }

    public function test_recovery_requires_owner_and_current_permission_for_both_historical_warehouses(): void
    {
        config(['mobile.relocations_enabled' => true]);
        [$batch, $origin, $destination, $actor, $other] = $this->fixtures();
        $token = $this->signIn($actor);
        $otherToken = $this->signIn($other);
        $body = $this->confirmationBody($batch, $origin, $destination, $token);
        $key = (string) Str::uuid();
        $scope = OperationalTaskScope::query()->where('user_id', $actor->id)->where('warehouse_id', $destination->warehouse_id)->sole();
        $scope->update(['enabled' => false]);
        $this->confirm($batch, $body, $key, $token)->assertNotFound();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $scope->update(['enabled' => true]);
        $this->confirm($batch, $body, $key, $token)->assertOk();
        $this->receipt($key, $otherToken)->assertNotFound();
        $this->confirm($batch, $body, $key, $otherToken)->assertNotFound();

        $scope->update(['enabled' => false]);
        $this->receipt($key, $token)->assertNotFound();
        $scope->update(['enabled' => true]);
        OperationalTaskScope::query()->where('user_id', $actor->id)->where('warehouse_id', $origin->warehouse_id)
            ->update(['enabled' => false]);
        $this->receipt($key, $token)->assertNotFound();
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_recent_history_recovers_without_the_key_after_restart_and_rechecks_both_warehouses(): void
    {
        config(['mobile.relocations_enabled' => true]);
        [$batch, $origin, $destination, $actor, $other] = $this->fixtures();
        $capacity = LocationCapacitySetting::query()->where('location_id', $destination->id)->sole();
        LocationCapacitySetting::query()->create(['location_id' => $origin->id, 'version' => 1, 'facts' => $capacity->facts]);
        $token = $this->signIn($actor);
        $first = $this->confirm($batch, $this->confirmationBody($batch, $origin, $destination, $token),
            (string) Str::uuid(), $token)->assertOk()->json();
        $second = $this->confirm($batch->fresh(), $this->confirmationBody($batch->fresh(), $destination, $origin, $token),
            (string) Str::uuid(), $token)->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', headers: $this->headers($token))->assertNoContent();
        $path = '/api/mobile/v1/stock/relocations/history';
        $this->getJson($path, $this->headers($token))->assertUnauthorized();

        $headers = $this->headers($this->signIn($actor));
        unset($first['key'], $second['key']);
        $this->getJson($path, $headers)->assertOk()->assertExactJson(['items' => [$second, $first]]);
        $this->getJson($path.'?stockId='.$batch->id.'&limit=1', $headers)->assertOk()->assertExactJson(['items' => [$second]]);
        $this->getJson($path.'?stockId='.($batch->id + 1), $headers)->assertOk()->assertExactJson(['items' => []]);
        $this->getJson($path.'?limit=21', $headers)->assertUnprocessable();
        $this->getJson($path, $this->headers($this->signIn($other)))->assertOk()->assertExactJson(['items' => []]);

        OperationalTaskScope::query()->where('user_id', $actor->id)->where('warehouse_id', $destination->warehouse_id)
            ->update(['enabled' => false]);
        $this->getJson($path, $headers)->assertOk()->assertExactJson(['items' => []]);
        $this->assertDatabaseCount('mobile_operation_receipts', 2);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertSame(5, $batch->fresh()->quantity_units);
    }

    public function test_changed_stock_and_capacity_leave_no_claim_and_cannot_reuse_stale_review(): void
    {
        config(['mobile.relocations_enabled' => true]);
        [$batch, $origin, $destination, $actor] = $this->fixtures();
        $token = $this->signIn($actor);
        $key = (string) Str::uuid();
        $body = $this->confirmationBody($batch, $origin, $destination, $token);
        $batch->update(['quantity_units' => 6]);
        $this->confirm($batch, $body, $key, $token)->assertConflict()->assertJsonPath('code', 'stock_changed');
        $fresh = $this->confirmationBody($batch, $origin, $destination, $token);
        $capacity = LocationCapacitySetting::query()->where('location_id', $destination->id)->sole();
        $capacity->update(['facts' => []]);
        $this->confirm($batch, $fresh, $key, $token)->assertUnprocessable();
        $this->preflight($batch, $destination, $token)->assertOk()->assertJsonMissingPath('relocationPrecondition');
        $this->receipt($key, $token)->assertNotFound();
        $this->assertSame($origin->id, $batch->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_failed_audit_rolls_back_stock_movement_and_receipt(): void
    {
        config(['mobile.relocations_enabled' => true]);
        [$batch, $origin, $destination, $actor] = $this->fixtures();
        $token = $this->signIn($actor);
        $body = $this->confirmationBody($batch, $origin, $destination, $token);
        $audit = Mockery::mock(AuditLogService::class)->makePartial();
        $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Fallo sintético de auditoría.'));
        $this->app->instance(AuditLogService::class, $audit);
        $key = (string) Str::uuid();

        $this->confirm($batch, $body, $key, $token)->assertInternalServerError();
        $this->assertSame($origin->id, $batch->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->receipt($key, $token)->assertNotFound();
    }

    public function test_stock_pending_placement_can_only_be_relocated_within_its_own_warehouse(): void
    {
        config(['mobile.relocations_enabled' => true]);
        [$batch, $origin, $outside, $actor] = $this->fixtures();
        $token = $this->signIn($actor);
        $facts = LocationCapacitySetting::query()->where('location_id', $outside->id)->sole()->facts;
        LocationCapacitySetting::query()->create(['location_id' => $origin->id, 'version' => 1, 'facts' => $facts]);
        $batch->update([
            'location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $origin->warehouse_id,
        ]);
        $this->preflight($batch, $outside, $token)->assertNotFound();
        $approved = $this->preflight($batch, $origin, $token)->assertOk()
            ->assertJsonPath('origin.pendingPlacement', true)->assertJsonPath('origin.locationId', null)->json();
        $body = [
            'clientId' => $batch->client_id, 'originWarehouseId' => $origin->warehouse_id, 'originLocationId' => null,
            'destinationWarehouseId' => $origin->warehouse_id, 'destinationLocationId' => $origin->id,
            'precondition' => $approved['relocationPrecondition'],
        ];
        $this->confirm($batch, array_replace($body, [
            'destinationWarehouseId' => $outside->warehouse_id, 'destinationLocationId' => $outside->id,
        ]), (string) Str::uuid(), $token)->assertConflict()->assertJsonPath('code', 'stock_changed');

        $this->confirm($batch, $body, (string) Str::uuid(), $token)->assertOk()->assertJsonPath('originLocationId', null);
        $this->assertSame($origin->id, $batch->fresh()->location_id);
        $this->assertNull($batch->fresh()->unlocated_warehouse_id);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_movements', [
            'from_warehouse_id' => $origin->warehouse_id, 'to_warehouse_id' => $origin->warehouse_id, 'units_delta' => 0,
        ]);
    }

    private function fixtures(): array
    {
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 0]);
        $from = Warehouse::factory()->for($client)->create(['code' => 'MOB-RLC-ORIGIN']);
        $to = Warehouse::factory()->for($client)->create(['code' => 'MOB-RLC-DEST']);
        $origin = Location::factory()->for($from)->create(['code' => 'R-01']);
        $destination = Location::factory()->for($to)->create(['code' => 'R-02']);
        $facts = ['type' => 'estanteria', 'use' => 'available', 'product_units' => 30, 'families' => ['*']];
        $facts = array_map(fn ($value): array => ['status' => 'accredited', 'value' => $value], $facts);
        foreach (['dimensions', 'logistic_units', 'volume_cm3', 'weight_g'] as $axis) {
            $facts[$axis] = ['status' => 'not_applicable'];
        }
        LocationCapacitySetting::query()->create(['location_id' => $destination->id, 'version' => 1, 'facts' => $facts]);
        $batch = StockPallet::factory()->for($item)->for($origin)->create([
            'quantity_units' => 5, 'units_per_pallet' => 0, 'full_pallets' => 0, 'peaks_count' => 0, 'peak_1' => 0,
        ]);
        $role = Role::query()->where('slug', Role::ALMACEN)->sole();
        $actors = User::factory()->for($role)->for($client)->count(2)->create();
        foreach ($actors as $actor) {
            foreach ([$from, $to] as $warehouse) {
                OperationalTaskScope::query()->create([
                    'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                ]);
            }
        }

        return [$batch, $origin, $destination, ...$actors];
    }

    private function preflight(StockPallet $batch, Location $destination, string $token): TestResponse
    {
        $query = http_build_query(['code' => $destination->code, 'warehouseId' => $destination->warehouse_id]);

        return $this->getJson('/api/mobile/v1/stock/'.$batch->id.'/placement?'.$query, $this->headers($token));
    }

    private function confirmationBody(StockPallet $batch, Location $origin, Location $destination, string $token): array
    {
        $precondition = $this->preflight($batch, $destination, $token)->assertOk()
            ->assertJsonPath('capacity.status', 'eligible')->json('relocationPrecondition');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', (string) $precondition);

        return [
            'clientId' => $batch->client_id, 'originWarehouseId' => $origin->warehouse_id, 'originLocationId' => $origin->id,
            'destinationWarehouseId' => $destination->warehouse_id, 'destinationLocationId' => $destination->id, 'precondition' => $precondition,
        ];
    }

    private function signIn(User $user): string
    {
        return app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $user->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        )['accessToken'];
    }

    private function confirm(StockPallet $batch, array $body, string $key, string $token): TestResponse
    {
        return $this->postJson('/api/mobile/v1/stock/'.$batch->id.'/relocations', $body, $this->headers($token) + ['Idempotency-Key' => $key]);
    }

    private function receipt(string $key, string $token): TestResponse
    {
        return $this->getJson('/api/mobile/v1/stock/relocations/'.$key, $this->headers($token));
    }

    private function headers(string $token): array
    {
        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$token];
    }
}
