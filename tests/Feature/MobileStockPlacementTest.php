<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LocationCodeAlias;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

final class MobileStockPlacementTest extends TestCase
{
    private const PASSWORD = 'Placement-fixture-account-900';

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
        // The separately tested perimeter requires MySQL; keep real session middleware in this suite.
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_it_reads_canonical_capacity_without_changing_stock_or_reserving_space(): void
    {
        $client = Client::factory()->create();
        $warehouse = $this->warehouse($client, 'PLACEMENT-A');
        $origin = Location::factory()->for($warehouse)->create(['code' => 'A-00']);
        $fit = Location::factory()->for($warehouse)->create(['code' => 'A-01']);
        $unknown = Location::factory()->for($warehouse)->create(['code' => 'A-02']);
        $full = Location::factory()->for($warehouse)->create(['code' => 'A-03']);
        $blocked = Location::factory()->for($warehouse)->create(['code' => 'A-04']);
        $this->recordCapacity($fit, 20);
        $this->recordCapacity($full, 2);
        $this->recordCapacity($blocked, 20, 'blocked');
        $batch = $this->batch($warehouse, $origin);
        $before = $batch->fresh()->getRawOriginal();
        $operator = $this->user(Role::ALMACEN, $client);
        $this->grantScope($operator, $warehouse);
        $token = $this->signIn($operator);

        $this->read($batch, 'a-01', $token)->assertOk()
            ->assertJsonPath('stockId', (string) $batch->id)
            ->assertJsonPath('clientId', (string) $client->id)
            ->assertJsonPath('origin.locationId', (string) $origin->id)
            ->assertJsonPath('origin.warehouseId', (string) $warehouse->id)
            ->assertJsonPath('origin.pendingPlacement', false)
            ->assertJsonPath('destination.locationId', (string) $fit->id)
            ->assertJsonPath('destination.code', 'A-01')
            ->assertJsonPath('capacity.status', 'eligible')
            ->assertJsonPath('capacity.reason', 'within_limits')
            ->assertJsonMissingPath('capacity.source')
            ->assertJsonMissingPath('capacity.warning')
            ->assertJsonStructure(['observedAt']);
        $this->read($batch, $unknown->code, $token)->assertOk()
            ->assertJsonPath('capacity.status', 'review')->assertJsonPath('capacity.reason', 'capacity_pending');
        $this->read($batch, $full->code, $token)->assertOk()
            ->assertJsonPath('capacity.status', 'rejected')->assertJsonPath('capacity.reason', 'insufficient_capacity');
        $this->read($batch, $blocked->code, $token)->assertOk()
            ->assertJsonPath('capacity.status', 'rejected')->assertJsonPath('capacity.reason', 'blocked');

        $this->assertSame($before, $batch->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_putaways', 0);
    }

    public function test_the_same_code_is_resolved_inside_the_requested_nave_and_pending_stock_cannot_change_nave(): void
    {
        $client = Client::factory()->create();
        $warehouse = $this->warehouse($client, 'PLACEMENT-A');
        $otherWarehouse = $this->warehouse($client, 'PLACEMENT-B');
        $origin = Location::factory()->for($warehouse)->create(['code' => 'WH-00']);
        $destination = Location::factory()->for($warehouse)->create(['code' => '2']);
        // Historical rows can retain a printed code from before catalog normalization.
        DB::table('locations')->where('id', $destination->id)->update(['code' => '02']);
        $otherDestination = Location::factory()->for($otherWarehouse)->create(['code' => '2']);
        $batch = $this->batch($warehouse, $origin);
        $pending = $this->batch($warehouse, null);
        $operator = $this->user(Role::ALMACEN, $client);
        $scope = $this->grantScope($operator, $warehouse);
        $token = $this->signIn($operator);

        $this->read($batch, '2', $token)->assertOk()->assertJsonPath('destination.locationId', (string) $destination->id);
        $this->read($batch, '02', $token)->assertOk()
            ->assertJsonPath('destination.locationId', (string) $destination->id)->assertJsonPath('destination.code', '02');
        $this->read($batch, '2', $token, $otherWarehouse)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->grantScope($operator, $otherWarehouse);
        $this->read($batch, '2', $token, $otherWarehouse)->assertOk()
            ->assertJsonPath('destination.locationId', (string) $otherDestination->id);
        $this->read($pending, '2', $token)->assertOk()
            ->assertJsonPath('origin.locationId', null)
            ->assertJsonPath('origin.code', null)
            ->assertJsonPath('origin.pendingPlacement', true)
            ->assertJsonPath('destination.locationId', (string) $destination->id);
        $this->read($pending, '2', $token, $otherWarehouse)->assertNotFound()->assertJsonPath('code', 'not_found');
        $scope->update(['enabled' => false]);
        $this->read($batch, '2', $token, $otherWarehouse)->assertNotFound()->assertJsonPath('code', 'not_found');

        $this->assertSame($warehouse->id, $pending->fresh()->unlocated_warehouse_id);
    }

    public function test_invalid_inactive_retired_and_foreign_locations_do_not_produce_capacity_decisions(): void
    {
        $client = Client::factory()->create();
        $foreign = Client::factory()->create();
        $warehouse = $this->warehouse($client, 'PLACEMENT-A');
        $foreignWarehouse = $this->warehouse($foreign, 'PLACEMENT-B');
        $origin = Location::factory()->for($warehouse)->create(['code' => 'A-00']);
        $inactive = Location::factory()->for($warehouse)->create(['code' => 'A-01', 'active' => false]);
        $retired = Location::factory()->for($warehouse)->create(['code' => 'A-02', 'active' => false]);
        $retired->forceFill(['catalog_version' => 1])->save();
        $restricted = Location::factory()->for($warehouse)->create(['code' => 'A-03']);
        $this->recordCapacity($restricted, 20, accreditedClient: $foreign->id);
        Location::factory()->for($foreignWarehouse)->create(['code' => 'A-04']);
        $batch = $this->batch($warehouse, $origin);
        $operator = $this->user(Role::ALMACEN, $client);
        $this->grantScope($operator, $warehouse);
        $token = $this->signIn($operator);

        foreach ([$origin, $inactive, $retired, $restricted] as $location) {
            $this->read($batch, $location->code, $token)->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        $this->read($batch, 'A-04', $token, $foreignWarehouse)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->read($batch, 'NAVE 38 - CALLE 2', $token)->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')->assertJsonPath('invalidFields.0', 'code');
        $this->read($batch, str_repeat('A', 49), $token)->assertUnprocessable()
            ->assertJsonPath('invalidFields.0', 'code');
    }

    public function test_location_aliases_resolve_only_in_the_authorized_nave_and_current_catalog(): void
    {
        $client = Client::factory()->create();
        $warehouse = $this->warehouse($client, 'ALIAS-A');
        $otherWarehouse = $this->warehouse($client, 'ALIAS-B');
        $origin = Location::factory()->for($warehouse)->create(['code' => 'A-00']);
        $target = Location::factory()->for($warehouse)->create(['code' => 'SUR-C1']);
        $other = Location::factory()->for($otherWarehouse)->create(['code' => 'NORTE-C1']);
        LocationCodeAlias::remember($target, 'ANTERIOR-1');
        LocationCodeAlias::remember($other, 'ANTERIOR-1');
        $batch = $this->batch($warehouse, $origin);
        $operator = $this->user(Role::ALMACEN, $client);
        $this->grantScope($operator, $warehouse);
        $token = $this->signIn($operator);

        $this->read($batch, 'anterior-1', $token)->assertOk()
            ->assertJsonPath('destination.locationId', (string) $target->id)
            ->assertJsonPath('destination.code', 'ANTERIOR-1');
        $this->read($batch, 'ANTERIOR-1', $token, $otherWarehouse)->assertNotFound();
        $this->grantScope($operator, $otherWarehouse);
        $this->read($batch, 'ANTERIOR-1', $token, $otherWarehouse)->assertOk()
            ->assertJsonPath('destination.locationId', (string) $other->id);
        $target->forceFill(['active' => false, 'catalog_version' => $target->id])->save();
        $this->read($batch, 'ANTERIOR-1', $token)->assertNotFound();
    }

    public function test_only_authorized_staff_can_check_capacity_and_live_session_and_scope_are_required(): void
    {
        $client = Client::factory()->create();
        $foreign = Client::factory()->create();
        $warehouse = $this->warehouse($client, 'PLACEMENT-A');
        $foreignWarehouse = $this->warehouse($foreign, 'PLACEMENT-B');
        Location::factory()->for($warehouse)->create(['code' => 'A-01']);
        $batch = $this->batch($warehouse, null);
        $foreignBatch = $this->batch($foreignWarehouse, null);
        $actor = $this->user(Role::ALMACEN, $client);
        $administrator = $this->user(Role::ADMINISTRACION, $client);
        $otherActor = $this->user(Role::ALMACEN, $foreign);
        $owner = $this->user(Role::CLIENTE, $client);
        $delegate = $this->user(Role::CLIENTE, $client, ['portal_permissions' => []]);
        $scope = $this->grantScope($actor, $warehouse);
        $this->grantScope($administrator, $warehouse);
        $this->grantScope($otherActor, $foreignWarehouse);
        $token = $this->signIn($actor);

        $this->read($batch, 'A-01')->assertUnauthorized();
        $this->read($batch, 'A-01', $this->signIn($owner))->assertForbidden();
        $this->read($batch, 'A-01', $this->signIn($delegate))->assertForbidden();
        $this->read($batch, 'A-01', $this->signIn($otherActor))->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->read($foreignBatch, 'A-01', $token)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->read($batch, 'A-01', $this->signIn($administrator))->assertOk();
        $this->read($batch, 'A-01', $token)->assertOk();
        $scope->update(['enabled' => false]);
        $this->read($batch, 'A-01', $token)->assertForbidden();
        $actor->update(['active' => false]);
        $this->read($batch, 'A-01', $token)->assertUnauthorized()->assertJsonPath('code', 'session_revoked');
    }

    private function warehouse(Client $client, string $code): Warehouse
    {
        return Warehouse::factory()->for($client)->create(['code' => $code, 'name' => $code]);
    }

    private function batch(Warehouse $warehouse, ?Location $location): StockPallet
    {
        $item = Item::factory()->for($warehouse->client)->create(['units_per_pallet' => 0]);

        return StockPallet::factory()->for($item)->create([
            'location_id' => $location?->id,
            'location_text' => null,
            'unlocated_warehouse_id' => $location === null ? $warehouse->id : null,
            'quantity_units' => 5,
            'units_per_pallet' => 0,
            'full_pallets' => 0,
            'peaks_count' => 0,
            'peak_1' => 0,
        ]);
    }

    private function recordCapacity(Location $location, int $units, string $use = 'available', ?int $accreditedClient = null): void
    {
        $notApplicable = ['status' => 'not_applicable'];
        LocationCapacitySetting::query()->create([
            'location_id' => $location->id,
            'version' => 1,
            'facts' => [
                'use' => $this->fact($use),
                'type' => $this->fact('estanteria'),
                'families' => $this->fact(['*']),
                'clients' => $this->fact([$accreditedClient ?? $location->warehouse->client_id]),
                'product_units' => $this->fact($units),
                'logistic_units' => $notApplicable,
                'volume_cm3' => $notApplicable,
                'weight_g' => $notApplicable,
                'dimensions' => $notApplicable,
            ],
        ]);
    }

    private function fact(mixed $value): array
    {
        return ['status' => 'accredited', 'value' => $value, 'source' => 'Medición sintética', 'date' => now()->toDateString()];
    }

    private function user(string $roleSlug, Client $client, array $attributes = []): User
    {
        $role = Role::query()->where('slug', $roleSlug)->sole();

        return User::factory()->for($role)->for($client)->create($attributes + ['active' => true, 'password' => self::PASSWORD]);
    }

    private function grantScope(User $user, Warehouse $warehouse): OperationalTaskScope
    {
        return OperationalTaskScope::query()->create([
            'user_id' => $user->id, 'client_id' => $warehouse->client_id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
    }

    private function signIn(User $user): string
    {
        $request = Request::create('https://localhost:18191/api/mobile/v1/me');

        return app(MobileSessionService::class)->signIn(
            $request, $user->email, self::PASSWORD, ['id' => 'placement-terminal', 'platform' => 'web'],
        )['accessToken'];
    }

    private function read(StockPallet $batch, string $code, ?string $token = null, ?Warehouse $warehouse = null): TestResponse
    {
        $query = ['code' => $code];
        if ($warehouse !== null) {
            $query['warehouseId'] = $warehouse->id;
        }

        return $this->getJson(
            '/api/mobile/v1/stock/'.$batch->id.'/placement?'.http_build_query($query),
            ['X-Mobile-Revision' => '1'] + ($token === null ? [] : ['Authorization' => 'Bearer '.$token]),
        );
    }
}
