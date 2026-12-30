<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\DesignerPalletFixture;
use Tests\TestCase;

final class MobileLocationCapacityTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/mobile/v1/executive/location-capacity';

    private Item $item;

    private Location $lane;

    private Warehouse $site;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        Queue::fake();
        config(['mobile.variant' => 'grouped', 'mobile.location_capacity' => true]);
        [$this->lane, $this->item] = DesignerPalletFixture::lane();
        $this->site = $this->lane->warehouse;
        $this->site->update(['active' => true]);
        $this->item->client->update(['active' => true]);
        $this->admin = $this->actor(Role::ADMINISTRACION);
        $this->grant($this->admin, $this->site);
    }

    public function test_pages_current_locations_and_computes_only_the_page_with_unknown_measures_explicit(): void
    {
        app(GoodsReceiptConfirmationService::class)->confirm(DesignerPalletFixture::receipt($this->lane, $this->item, 18), $this->admin);
        $pending = Location::factory()->for($this->site)->create(['code' => 'N23-CALLE-2', 'active' => true]);
        $facts = LocationCapacitySetting::query()->findOrFail($this->lane->id)->facts;
        LocationCapacitySetting::query()->create(['location_id' => $pending->id, 'version' => 3, 'facts' => $facts]);
        StockPallet::factory()->for($this->item)->for($pending)->create([
            'quantity_units' => 30, 'units_per_pallet' => 10, 'peak_1' => 0, 'active' => true,
        ]);
        $inactive = Location::factory()->for($this->site)->create(['code' => 'N23-CALLE-3', 'active' => false]);
        Location::factory()->for($this->site)->create(['code' => 'N23-BAJA', 'active' => false])->forceFill(['catalog_version' => 1])->save();
        $this->getJson(self::PATH.$this->pair())->assertUnauthorized();
        $this->authenticate($this->admin);
        $capability = collect($this->getJson('/api/mobile/v1/me')->assertOk()->json('capabilities'))->firstWhere('key', 'location-capacity.read');
        $this->assertSame([['clientId' => (string) $this->site->client_id, 'clientName' => $this->item->client->name,
            'warehouseId' => (string) $this->site->id, 'warehouseName' => $this->site->name]], $capability['scopes']);

        $physicalReads = [];
        DB::listen(static function (QueryExecuted $query) use (&$physicalReads): void {
            if (str_starts_with($query->sql, 'select "id", "location_id", "item_id", "quantity_units"')) {
                $physicalReads[] = $query->sql;
            }
        });
        $view = $this->getJson(self::PATH.$this->pair(['limit' => 1]))->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('clientId', (string) $this->site->client_id)->assertJsonPath('warehouseId', (string) $this->site->id)
            ->assertJsonPath('items.0.id', (string) $this->lane->id)->assertJsonPath('items.0.status', 'attention')
            ->assertJsonPath('items.0.occupiedPercent', '75')->assertJsonPath('items.0.revision', 1)->assertJsonPath('nextPage', 2)
            ->assertJsonPath('items.0.metrics.logisticUnits', [
                'applicable' => true, 'total' => '24', 'occupied' => '18', 'available' => '6', 'committed' => '0',
            ])->assertJsonPath('items.0.metrics.weightGrams.applicable', false)->assertJsonPath('items.0.dimensions', null)
            ->assertJsonMissingPath('items.0.reason')->assertJsonMissingPath('items.0.source');
        $this->assertMatchesRegularExpression('/T\d{2}:\d{2}:\d{2}Z$/', $view->json('observedAt'));
        $this->assertCount(1, $physicalReads);
        $this->assertStringContainsString('"location_id" in ('.$this->lane->id.')', $physicalReads[0]);

        $this->getJson(self::PATH.$this->pair(['query' => 'n23-calle-2']))->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', (string) $pending->id)->assertJsonPath('items.0.status', 'pending')
            ->assertJsonPath('items.0.occupiedPercent', null)->assertJsonPath('items.0.metrics.logisticUnits', [
                'applicable' => true, 'total' => '24', 'occupied' => null, 'available' => null, 'committed' => '0',
            ])->assertJsonPath('nextPage', null);
        $this->getJson(self::PATH.$this->pair(['limit' => 1, 'page' => 3]))->assertOk()->assertJsonPath('items.0.id', (string) $inactive->id)
            ->assertJsonPath('items.0.active', false)->assertJsonPath('items.0.status', 'blocked')->assertJsonPath('nextPage', null);
        $this->getJson(self::PATH.$this->pair(['query' => 'N23-%']))->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::PATH.$this->pair(['limit' => 51]))->assertUnprocessable();
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_keeps_the_visual_acl_and_requires_an_exact_live_dedicated_pair(): void
    {
        $shared = Warehouse::factory()->create(['client_id' => null, 'active' => true]);
        $this->grant($this->admin, $shared);
        $operator = $this->actor(Role::ALMACEN);
        $boundAdmin = $this->actor(Role::ADMINISTRACION, $this->site->client_id);
        foreach ([$operator, $boundAdmin] as $actor) {
            $this->grant($actor, $this->site);
            $this->authenticate($actor);
            $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'location-capacity.read']);
            $this->getJson(self::PATH.$this->pair())->assertForbidden();
        }
        $this->authenticate($this->admin);
        $this->getJson(self::PATH.$this->pair(['warehouseId' => $shared->id]))->assertNotFound();
        $this->getJson(self::PATH.$this->pair(['clientId' => $this->site->client_id + 1]))->assertNotFound();
        OperationalTaskScope::query()->where('user_id', $this->admin->id)->where('warehouse_id', $this->site->id)->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'location-capacity.read']);
        $this->getJson(self::PATH.$this->pair())->assertNotFound();

        $director = $this->actor(Role::SUPERADMIN);
        $this->authenticate($director);
        $this->getJson(self::PATH.$this->pair())->assertOk()->assertJsonPath('items.0.id', (string) $this->lane->id);
        $this->getJson(self::PATH.$this->pair(['warehouseId' => $shared->id]))->assertNotFound();
        $this->site->update(['active' => false]);
        $this->getJson(self::PATH.$this->pair())->assertNotFound();
        $this->site->update(['active' => true]);
        config(['mobile.location_capacity' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'location-capacity.read']);
        $this->getJson(self::PATH.$this->pair())->assertNotFound();
    }

    public function test_threads_canonical_dimensions_and_incoming_commitment_without_conflating_it_with_occupancy(): void
    {
        $setting = LocationCapacitySetting::query()->findOrFail($this->lane->id);
        $facts = $setting->facts;
        $facts['dimensions'] = ['status' => 'accredited', 'value' => [
            'length_mm' => 2500, 'width_mm' => 1000, 'height_mm' => 2200, 'orientation' => 'upright',
        ]];
        $receipts = app(GoodsReceiptConfirmationService::class);
        $receipts->confirm(DesignerPalletFixture::receipt($this->lane, $this->item, 18), $this->admin);
        $source = Location::factory()->for($this->site)->create(['code' => 'N23-ORIGEN']);
        $this->hold($source, $this->item);
        $setting->update(['facts' => $facts]);

        $this->authenticate($this->admin);
        $this->getJson(self::PATH.$this->pair(['query' => 'N23-CALLE']))->assertOk()->assertJsonPath('items.0.status', 'blocked')
            ->assertJsonPath('items.0.dimensions', ['lengthMm' => '2500', 'widthMm' => '1000', 'heightMm' => '2200', 'orientation' => 'upright'])
            ->assertJsonPath('items.0.metrics.logisticUnits', [
                'applicable' => true, 'total' => '24', 'occupied' => '18', 'available' => '0', 'committed' => '2',
            ])->assertJsonPath('items.0.occupiedPercent', '75');
        $this->assertDatabaseCount('stock_putaways', 1);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_never_returns_third_party_stock_or_commitments_even_to_global_direction_for_a_client_pair(): void
    {
        [$foreignLane, $foreignItem] = DesignerPalletFixture::lane();
        $hidden = Location::factory()->for($this->site)->create(['code' => 'N23-AJENA']);
        $foreign = StockPallet::factory()->for($foreignItem)->for($hidden)->create([
            'quantity_units' => 20, 'units_per_pallet' => 10, 'peak_1' => 0, 'active' => true,
        ]);
        $director = $this->actor(Role::SUPERADMIN);
        foreach ([$this->admin, $director] as $actor) {
            $this->authenticate($actor);
            $this->getJson(self::PATH.$this->pair(['query' => 'N23-CALLE']))->assertForbidden()
                ->assertJsonMissingPath('items')->assertDontSee('N23-AJENA');
        }
        $foreign->update(['active' => false]);
        $this->getJson(self::PATH.$this->pair(['query' => 'N23-CALLE']))->assertOk();
        $this->hold($foreignLane, $foreignItem);
        foreach ([$this->admin, $director] as $actor) {
            $this->authenticate($actor);
            $this->getJson(self::PATH.$this->pair())->assertForbidden()->assertJsonMissingPath('items');
        }
    }

    private function hold(Location $source, Item $item): void
    {
        $incoming = DesignerPalletFixture::receipt($source, $item, 2);
        app(GoodsReceiptConfirmationService::class)->confirm($incoming, $this->admin);
        $batch = $source->stockPallets()->sole();
        $task = OperationalTask::query()->create([
            'client_id' => $item->client_id, 'warehouse_id' => $source->warehouse_id, 'created_by' => $this->admin->id,
            'kind' => 'ubicacion', 'source_type' => 'putaway', 'source_id' => $incoming->id, 'occurrence' => 'receipt',
            'creation_key' => (string) Str::uuid(), 'priority' => 3, 'status' => OperationalTask::IN_PROGRESS, 'version' => 1,
        ]);
        $unit = LogisticUnit::query()->create([
            'code' => 'WMS-'.strtoupper(bin2hex(random_bytes(10))), 'client_id' => $item->client_id, 'stock_pallet_id' => $batch->id,
            'status' => LogisticUnit::ACTIVE, 'kind' => 'grouped', 'contents' => ['pieces' => array_fill(0, 2, ['quantity' => 10, 'slot' => 0])],
            'operation_key' => (string) Str::uuid(), 'operation_index' => 0, 'operation_fingerprint' => hash('sha256', 'hold'),
        ]);
        DB::table('stock_putaways')->insert([
            'operational_task_id' => $task->id, 'held_location_id' => $this->lane->id, 'origin_location_id' => $source->id,
            'logistic_unit_id' => $unit->id, 'receipt_movement_id' => InventoryMovement::query()->where('stock_pallet_id', $batch->id)->sole()->id,
        ]);
    }

    private function actor(string $role, ?int $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client]);
    }

    private function grant(User $actor, Warehouse $warehouse): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $this->site->client_id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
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

    private function pair(array $input = []): string
    {
        return '?'.http_build_query($input + ['clientId' => $this->site->client_id, 'warehouseId' => $this->site->id]);
    }
}
