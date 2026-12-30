<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LocationCodeAlias;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\LocationPurgeService;
use App\Services\Locations\LocationRetirement;
use App\Services\WarehouseVisual\DesignerCodes;
use App\Services\WarehouseVisual\DesignerGeometry;
use App\Services\WarehouseVisual\WarehouseDesigner;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WarehouseDesignerTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_racks_publish_45_slots_and_preserve_an_occupied_location_and_the_stock_tables(): void
    {
        [$admin, $site] = $this->fixture();
        $existing = Location::factory()->for($site)->create(['code' => 'N23-01-I-R01-01-01', 'name' => null]);
        $item = Item::factory()->create(['client_id' => $site->client_id]);
        StockPallet::factory()->for($item)->create(['location_id' => $existing->id, 'quantity_units' => 80]);
        $before = $this->stockState();
        $document = $this->sample();
        $this->actingAs($admin)->get(route('warehouse-designer.show', $site->id))->assertOk()->assertSee('Diseñador de nave');
        $this->postJson($this->route('save', $site), ['version' => 0, 'document' => $document])->assertCreated();
        $this->assertDatabaseCount('locations', 1);
        $this->postJson($this->route('save', $site), ['version' => 0, 'document' => $document])->assertConflict();
        $this->getJson($this->route('state', $site))->assertOk()->assertJsonPath('version', 1)
            ->assertJsonPath('document.height', 7000)->assertJsonCount(18, 'document.objects');
        $conflict = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonCount(44, 'new')->assertJsonCount(1, 'conflicts')
            ->assertJsonPath('conflicts.0.location_id', $existing->id)->json();
        $this->postJson($this->route('publish', $site), ['version' => 1, 'token' => $conflict['token'], 'confirmed' => true])->assertUnprocessable();
        $document['links'][] = ['key' => 'r1:1:1:1', 'location_id' => $existing->id];
        $this->postJson($this->route('save', $site), ['version' => 1, 'document' => $document])->assertCreated();
        $review = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonCount(44, 'new')->assertJsonCount(1, 'linked')->assertJsonCount(1, 'occupied')
            ->assertJsonCount(0, 'conflicts')->assertJsonCount(63, 'geometry.features')->json();
        $this->postJson($this->route('publish', $site), ['version' => 2, 'token' => $review['token']])->assertUnprocessable();
        $this->postJson($this->route('publish', $site), ['version' => 2, 'token' => str_repeat('0', 64), 'confirmed' => true])->assertConflict();
        $published = $this->postJson($this->route('publish', $site), ['version' => 2, 'token' => $review['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('created', 44)->assertJsonPath('published_version', 1)->json();
        $this->assertSame(45, $site->locations()->count());
        $this->assertSame($existing->id, $site->locations()->where('code', $existing->code)->value('id'));
        $this->assertNull($existing->fresh()->name);
        $this->assertSame($before, $this->stockState());
        $this->getJson(route('warehouse-visual.map', $site->id))->assertOk()->assertJsonCount(63, 'geometry.features')
            ->assertJsonPath('occupancy.'.$existing->id.'.state', 'occupied')
            ->assertJsonPath('occupancy.'.$existing->id.'.units', 80)->assertJsonCount(0, 'scenarios');
        $this->get(route('warehouse-designer.label', [$site->id, $existing->id]))->assertOk()->assertSee('Code 39: '.$existing->code);

        $this->postJson($this->route('preview', $site), ['document' => $published['document']])->assertOk()
            ->assertJsonCount(0, 'new')->assertJsonPath('already_published', true);
        $moved = $published['document'];
        $moved['objects'][15]['y'] += 1000;
        $this->postJson($this->route('preview', $site), ['document' => $moved])->assertOk()
            ->assertJsonCount(15, 'modified')->assertJsonCount(1, 'occupied');

        $document = $published['document'];
        $document['objects'] = array_values(array_filter($document['objects'], fn ($obj) => $obj['id'] !== 'r1'));
        $document['links'] = array_values(array_filter($document['links'], fn ($link) => ! str_starts_with($link['key'], 'r1:')));
        $this->postJson($this->route('save', $site), ['version' => 3, 'document' => $document])->assertCreated();
        $remove = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonCount(15, 'detached')->assertJsonPath('conflicts.0.kind', 'separate_retirement')->assertJsonPath('retirement.occupied', 1)->json();
        $this->postJson($this->route('publish', $site), ['version' => 4, 'token' => $remove['token'], 'confirmed' => true])->assertUnprocessable();
        $this->assertDatabaseCount('locations', 45);
        $this->assertSame($before, $this->stockState());
        $target = ['version' => 4, 'object_ids' => ['r1'], 'location_ids' => array_column($remove['detached'], 'location_id')];
        $review = $this->postJson($this->route('retire-preview', $site), $target)->assertOk()
            ->assertJsonPath('impact.occupied', 1)->assertJsonPath('pending_draft', true)->json();
        $this->postJson($this->route('retire', $site), $target + ['token' => $review['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('retired', 15);
        $this->assertSame(30, $site->locations()->count());
        $this->assertTrue($existing->fresh()->retired());
        $batch = StockPallet::query()->sole();
        $this->assertSame($site->id, $batch->unlocated_warehouse_id);
        $this->assertSame(80, $batch->quantity_units);
        $this->assertNull($batch->location_id);
        $this->getJson(route('warehouse-visual.map', $site->id))->assertOk()->assertJsonCount(47, 'geometry.features');
    }

    public function test_confirmation_creates_a_floor_aisle_atomically_and_an_identical_retry_is_idempotent(): void
    {
        [$manager, $site] = $this->fixture();
        $legacy = Location::factory()->for($site)->create(['code' => 'CALLE-HISTORICA']);
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['objects'] = [$this->object('c10', 'floor-aisle', 'Calle 10', 1000, 1000, 1800, 12000, 0) + ['number' => 10]];
        $this->actingAs($manager);
        $preview = $this->postJson($this->route('preview', $site), ['version' => 0, 'document' => $document])
            ->assertOk()->assertJsonCount(1, 'new')->assertJsonPath('new.0.code', 'N23-CALLE-10')->json();
        $payload = ['version' => 0, 'document' => $document, 'token' => $preview['token']];
        $this->postJson($this->route('publish', $site), $payload + ['confirmed' => false])->assertUnprocessable();
        $this->assertDatabaseCount('warehouse_plan_revisions', 0);
        $this->assertSame($legacy->id, $site->locations()->sole()->id);

        $published = $this->postJson($this->route('publish', $site), $payload + ['confirmed' => true])
            ->assertOk()->assertJsonPath('created', 1)->assertJsonPath('version', 1)->json();
        $this->postJson($this->route('publish', $site), $payload + ['confirmed' => true])->assertOk()->assertExactJson($published);
        $created = $site->locations()->where('code', 'N23-CALLE-10')->sole();
        $this->assertSame($created->id, $published['document']['links'][0]['location_id']);
        $this->assertDatabaseCount('warehouse_plan_revisions', 2);
        $this->assertDatabaseCount('locations', 2);

        $moved = $published['document'];
        $moved['objects'][0]['y'] = 3000;
        $moved['objects'][0]['label'] = 'Calle 11';
        $moved['links'] = [];
        $preview = $this->postJson($this->route('preview', $site), ['version' => 1, 'document' => $moved])
            ->assertOk()->assertJsonCount(1, 'modified')->assertJsonPath('catalog_changes.0.after.code', 'N23-CALLE-11')
            ->assertJsonCount(0, 'new')->assertJsonCount(0, 'detached')->json();
        $this->postJson($this->route('publish', $site), ['version' => 1, 'document' => $moved, 'token' => $preview['token'],
            'confirmed' => true, 'catalog_confirmed' => true])->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame($created->id, $site->locations()->where('code', 'N23-CALLE-11')->sole()->id);
        $this->assertSame('CALLE-HISTORICA', $legacy->fresh()->code);
    }

    public function test_floor_capacity_is_published_on_one_location_and_reduction_requires_explicit_confirmation(): void
    {
        [$manager, $site] = $this->fixture();
        $this->actingAs($manager);
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['objects'] = [
            $this->object('floor1', 'floor-aisle', 'Calle 1', 1000, 1000, 2000, 9000, 2400) + [
                'number' => 1, 'pallet_capacity' => 24,
            ],
            $this->object('floor2', 'floor-aisle', 'Calle especial', 3800, 1000, 2000, 9000, 0) + [
                'number' => 2, 'code' => 'N23-ESPECIAL',
            ],
            $this->object('traffic1', 'traffic', 'Paso', 6800, 1000, 1000, 9000, 0),
        ];
        $preview = $this->postJson($this->route('preview', $site), ['version' => 0, 'document' => $document])
            ->assertOk()->assertJsonCount(2, 'new')->assertJsonPath('new.0.code', 'N23-CALLE-1')
            ->assertJsonPath('new.1.code', 'N23-ESPECIAL')->assertJsonPath('capacity_changes.0.after', 24)->json();
        $this->assertDatabaseCount('location_capacity_settings', 0);
        $publication = $this->postJson($this->route('publish', $site), [
            'version' => 0, 'document' => $document, 'token' => $preview['token'], 'confirmed' => true,
        ])->assertOk()->assertJsonPath('created', 2)->json();
        $siteLocation = $site->locations()->where('code', 'N23-CALLE-1')->sole();
        $this->assertNull($siteLocation->level);
        $this->assertNull($siteLocation->position);
        $facts = LocationCapacitySetting::findOrFail($siteLocation->id)->facts;
        $this->assertSame(24, $facts['logistic_units']['value']);
        $this->assertSame('calle', $facts['type']['value']);
        $this->assertSame(2400, $facts['designer_geometry']['value']['height_mm']);
        $special = $site->locations()->where('code', 'N23-ESPECIAL')->sole();
        $this->assertSame('pending', LocationCapacitySetting::findOrFail($special->id)->facts['logistic_units']['status']);

        $item = Item::factory()->for($site->client)->create(['units_per_pallet' => 10]);
        $batch = StockPallet::factory()->for($item)->for($siteLocation)->create(['quantity_units' => 20, 'units_per_pallet' => 10, 'peak_1' => 0]);
        LogisticUnit::query()->create([
            'client_id' => $site->client_id, 'stock_pallet_id' => $batch->id, 'code' => 'WMS-'.str_repeat('C', 20),
            'status' => LogisticUnit::ACTIVE, 'kind' => 'bundle', 'operation_key' => 'test-capacity-label',
            'operation_index' => 0, 'operation_fingerprint' => str_repeat('c', 64),
            'contents' => ['pieces' => [['slot' => 0, 'quantity' => 10], ['slot' => 0, 'quantity' => 10]]],
        ]);
        $before = $this->stockState();
        $this->getJson($this->route('state', $site))->assertOk()
            ->assertJsonPath('pallet_capacity.'.$siteLocation->id.'.occupied', 2)
            ->assertJsonPath('pallet_capacity.'.$siteLocation->id.'.available', 22);
        $document = $publication['document'];
        $document['objects'][0]['pallet_capacity'] = 1;
        $review = $this->postJson($this->route('preview', $site), ['version' => 1, 'document' => $document])
            ->assertOk()->assertJsonPath('capacity_changes.0.requires_confirmation', true)->json();
        $payload = ['version' => 1, 'document' => $document, 'token' => $review['token'], 'confirmed' => true];
        $this->postJson($this->route('publish', $site), $payload)->assertUnprocessable()->assertJsonValidationErrors('confirm_capacity');
        $this->assertSame(24, LocationCapacitySetting::findOrFail($siteLocation->id)->facts['logistic_units']['value']);
        $this->postJson($this->route('publish', $site), $payload + ['confirm_capacity' => true])
            ->assertOk()->assertJsonPath('created', 0)->assertJsonPath('retired', 0);
        $this->assertSame(1, LocationCapacitySetting::findOrFail($siteLocation->id)->facts['logistic_units']['value']);
        $this->assertSame($before, $this->stockState());
        $this->assertSame($siteLocation->id, $site->locations()->where('code', 'N23-CALLE-1')->sole()->id);
    }

    public function test_removing_a_non_logistic_aisle_preserves_the_racks_and_their_locations(): void
    {
        [$manager, $site] = $this->fixture();
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $first = $document['objects'][0];
        $document['objects'] = [array_replace($first, ['type' => 'rack-aisle', 'aisle' => '01']),
            $document['objects'][15], array_replace($document['objects'][16], ['aisle' => '02'])];
        $this->actingAs($manager);
        $request = ['version' => 0, 'document' => $document];
        $preview = $this->postJson($this->route('preview', $site), $request)->assertOk()->assertJsonCount(30, 'new')->json();
        $result = $this->postJson($this->route('publish', $site), $request + ['token' => $preview['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('created', 30)->json();
        $keep = $site->locations()->pluck('id')->sort()->values()->all();

        $request = ['version' => 1, 'document' => $result['document']];
        array_shift($request['document']['objects']);
        $preview = $this->postJson($this->route('preview', $site), $request)->assertOk()
            ->assertJsonCount(0, 'detached')->assertJsonCount(0, 'new')->assertJsonCount(2, 'document.objects')->json();
        $this->postJson($this->route('publish', $site), $request + ['token' => $preview['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('retired', 0);
        $this->assertSame($keep, $site->locations()->pluck('id')->sort()->values()->all());
    }

    public function test_catalog_retirement_preserves_sparse_racks_and_rebuilding_a_slot_assigns_a_new_identity(): void
    {
        [$manager, $site] = $this->fixture();
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['objects'] = [$document['objects'][15]];
        $this->actingAs($manager);
        $preview = $this->postJson($this->route('preview', $site), ['version' => 0, 'document' => $document])->assertOk()->json();
        $this->postJson($this->route('publish', $site), ['version' => 0, 'document' => $document, 'token' => $preview['token'],
            'confirmed' => true])->assertOk()->assertJsonPath('created', 15);
        $old = $site->locations()->where('code', 'N23-E01-01-01')->sole();

        DB::transaction(function () use ($manager, $site, $old): void {
            $locked = Warehouse::query()->lockForUpdate()->findOrFail($site->id);
            $removed = $locked->locations()->whereKey($old->id)->lockForUpdate()->get();
            app(LocationRetirement::class)->retire($manager, $removed, false);
            app(WarehouseDesigner::class)->removeCatalogLocations($manager, $locked, [$old->id]);
        });
        $this->assertTrue($old->fresh()->retired());
        $this->getJson(route('warehouse-visual.map', $site->id))->assertOk()->assertJsonCount(15, 'geometry.features');
        $state = $this->getJson($this->route('state', $site))->assertOk()
            ->assertJsonPath('document.excluded_slots.0', 'r1:1:1:1')->assertJsonCount(14, 'document.links')->json();
        $data = ['document' => $state['document'], 'version' => $state['version']];
        $this->postJson($this->route('preview', $site), $data)->assertOk()
            ->assertJsonPath('already_published', true)->assertJsonCount(0, 'new')->assertJsonCount(0, 'conflicts');
        $data['document']['excluded_slots'] = [];
        $preview = $this->postJson($this->route('preview', $site), $data)->assertOk()->assertJsonCount(1, 'new')
            ->assertJsonPath('new.0.code', $old->code)->json();
        $this->postJson($this->route('publish', $site), $data + ['token' => $preview['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('created', 1);
        $this->assertNotSame($old->id, $site->locations()->where('code', $old->code)->sole()->id);
    }

    public function test_roles_draft_visibility_and_private_asset_scope_are_enforced(): void
    {
        [$admin, $site] = $this->fixture();
        Storage::fake('local');
        $document = $this->sample();
        $this->actingAs($admin);
        $content = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0bgAAAAASUVORK5CYII=');
        $asset = $this->postJson($this->route('upload', $site), [
            'plan' => UploadedFile::fake()->createWithContent('plano.png', $content),
        ])->assertCreated()->assertJsonPath('kind', 'png')->json('asset');
        $document['background'] = ['asset' => $asset, 'x' => 500, 'y' => 1000, 'width' => 8000, 'depth' => 16000,
            'opacity' => 63, 'visible' => true, 'locked' => true];
        $this->postJson($this->route('save', $site), ['version' => 0, 'document' => $document])->assertCreated();
        $loaded = $this->getJson($this->route('state', $site))->assertOk();
        foreach ($document['background'] as $field => $value) {
            $loaded->assertJsonPath('document.background.'.$field, $value);
        }
        $this->get(route('warehouse-designer.asset', [$site->id, $asset]))->assertOk()->assertHeader('content-type', 'image/png');
        $this->getJson(route('warehouse-visual.map', $site->id).'?scenario=__DISENADOR')->assertNotFound();
        $this->postJson(route('warehouse-visual.store', $site->id), [
            'version' => 0, 'scenario' => '__DISENADOR', 'geometry' => [],
        ])->assertUnprocessable();

        $other = Warehouse::factory()->create();
        $this->get(route('warehouse-designer.asset', [$other->id, $asset]))->assertNotFound();
        $office = $this->user(Role::ADMINISTRACION);
        $this->grant($office, $site);
        $this->actingAs($office)->getJson($this->route('state', $site))->assertForbidden();
        $this->postJson($this->route('preview', $site), ['document' => $document])->assertForbidden();
        $lead = $this->user(Role::ALMACEN);
        $this->grant($lead, $site);
        $this->actingAs($lead)->getJson(route('warehouse-visual.map', $site->id))->assertOk()->assertJsonPath('geometry', null);
        $this->getJson($this->route('state', $site))->assertForbidden();
        $this->getJson(route('warehouse-designer.asset', [$site->id, $asset]))->assertForbidden();
        $this->actingAs($this->user(Role::CLIENTE, $site->client_id))->getJson(route('warehouse-visual.map', $site->id))->assertForbidden();
        $sa = $this->user(Role::SUPERADMIN);
        $this->actingAs($sa)->getJson($this->route('state', $site))->assertOk();
        $this->postJson($this->route('save', $other), ['version' => 0, 'document' => $document])->assertUnprocessable();
    }

    public function test_validation_bounds_geometry_and_reuses_the_existing_3d_contract_at_scale(): void
    {
        [$admin, $site] = $this->fixture();
        $this->actingAs($admin);
        $doc = $this->sample();
        $invalid = $doc;
        $invalid['objects'][15]['x'] = 15000;
        $this->postJson($this->route('preview', $site), ['document' => $invalid])->assertUnprocessable();
        $invalid = $doc;
        $invalid['objects'][16]['x'] = $invalid['objects'][15]['x'];
        $this->postJson($this->route('preview', $site), ['document' => $invalid])->assertUnprocessable();
        $invalid = $doc;
        $invalid['pattern'] = 'UBI';
        $this->postJson($this->route('preview', $site), ['document' => $invalid])->assertOk()
            ->assertJsonCount(44, 'conflicts');
        $big = $doc;
        $big['models'][0]['bays'] = 20;
        $big['objects'] = [];
        for ($i = 0; $i < 10; $i++) {
            $big['objects'][] = $this->object('L'.$i, 'rack', 'R'.$i, 1000, 1000 + 5000 * $i, 3000, 1000, 4000) + ['model' => 'abc'];
        }
        $this->postJson($this->route('preview', $site), ['document' => $big])->assertOk()
            ->assertJsonCount(1000, 'new')->assertJsonCount(1010, 'geometry.features')->assertJsonCount(0, 'conflicts');
        $this->assertDatabaseCount('locations', 0);
        $this->assertDatabaseCount('warehouse_plan_revisions', 0);
    }

    public function test_maximo_review_and_publication_keep_occupied_location_and_require_explicit_equivalences(): void
    {
        [$admin, $site] = $this->fixture();
        $existing = Location::factory()->for($site)->create(['code' => 'LEGADO-01', 'name' => 'Anterior']);
        $item = Item::factory()->create(['client_id' => $site->client_id]);
        StockPallet::factory()->for($item)->create(['location_id' => $existing->id, 'quantity_units' => 80]);
        $before = $this->stockState();
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['objects'][0]['type'] = 'floor-aisle';
        $document['objects'][1]['type'] = 'rack-aisle';
        $document['objects'][2]['type'] = 'traffic';
        $document['objects'][] = $this->object('wall', 'wall', 'Pared norte', 0, 0, 1000, 100, 3000);
        $document['links'] = [['key' => 'r1:1:1:1', 'location_id' => $existing->id]];
        $document['overrides'] = [['key' => 'r1:1:1:1', 'code' => 'N23E1R1H1', 'name' => 'Estantería 1 · Nivel bajo']];
        $this->actingAs($admin)->postJson($this->route('save', $site), ['version' => 0, 'document' => $document])->assertCreated();
        $review = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonPath('geometry.features.0.element_code', 'N23-CALLE-1')
            ->assertJsonPath('geometry.features.63.element_code', 'N23P1')
            ->assertJsonPath('catalog_changes.0.before.code', 'LEGADO-01')
            ->assertJsonPath('catalog_changes.0.after.code', 'N23E1R1H1')
            ->assertJsonPath('catalog_changes.0.occupied', true)
            ->assertJsonCount(45, 'new')->assertJsonCount(0, 'conflicts')->json();
        $this->assertSame('LEGADO-01', $existing->fresh()->code);
        $publish = ['version' => 1, 'token' => $review['token'], 'confirmed' => true];
        $this->postJson($this->route('publish', $site), $publish)->assertUnprocessable();
        $existing->update(['name' => 'Cambio concurrente']);
        $this->postJson($this->route('publish', $site), $publish + ['catalog_confirmed' => true])->assertConflict();
        $review = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()->json();
        $this->postJson($this->route('publish', $site), array_replace($publish, ['token' => $review['token'], 'catalog_confirmed' => true]))
            ->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('created', 45);
        $this->assertSame('N23E1R1H1', $existing->fresh()->code);
        $this->assertSame('Estantería 1 · Nivel bajo', $existing->fresh()->name);
        $this->assertSame($before, $this->stockState());
        $plan = WarehousePlanRevision::currentPublished($site->id);
        $this->assertSame('LEGADO-01', $plan->geometry['catalog_changes'][0]['before']['code']);
        $this->assertContains($existing->id, $plan->catalogLocationIds());
        $this->postJson(route('warehouse-visual.store', $site->id), ['version' => 1, 'geometry' => ['width' => 15000]])->assertConflict();
        try {
            app(LocationPurgeService::class)->apply($site);
            $this->fail('Una purga no puede afectar a las ubicaciones del plano operativo.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('locations', 46);
        }
    }

    public function test_orphaned_link_can_be_moved_and_same_warehouse_collisions_remain_blocked(): void
    {
        [$admin, $site] = $this->fixture();
        $existing = Location::factory()->for($site)->create(['code' => 'LEGADO-01']);
        Location::factory()->for($site)->create(['code' => 'YA-OCUPADO']);
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['prefix'] = 'N19';
        $document['models'][0]['positions'] = 2;
        $document['links'] = [['key' => 'r2:4:5:1', 'location_id' => $existing->id]];
        $this->actingAs($admin)->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonPath('conflicts.0.kind', 'missing_slot')->assertJsonPath('conflicts.0.object', 'r2')
            ->assertJsonPath('conflicts.0.code', 'LEGADO-01');
        $document['links'][0]['key'] = 'r2:3:5:1';
        $document['overrides'] = [['key' => 'r2:3:5:1', 'code' => 'YA-OCUPADO']];
        $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonPath('conflicts.0.code', 'YA-OCUPADO');
        $document['overrides'] = [];
        $repaired = $this->postJson($this->route('preview', $site), ['document' => $document])->assertOk()
            ->assertJsonPath('linked.0.location_id', $existing->id)->assertJsonPath('linked.0.code', 'LEGADO-01')
            ->assertJsonCount(0, 'conflicts')->json();
        $this->assertContains('N19-E02-05-03-02', array_column($repaired['new'], 'code'));
        $this->assertSame('LEGADO-01', $existing->fresh()->code);
    }

    public function test_prefixes_are_explicit_per_warehouse_and_calle_numbers_come_from_the_label(): void
    {
        [$manager, $testWarehouse] = $this->fixture();
        $testWarehouse->update(['code' => 'ALMACEN-PRUEBA']);
        $nave23 = Warehouse::factory()->for($testWarehouse->client)->create(['code' => '23']);
        $nave38 = Warehouse::factory()->for($testWarehouse->client)->create(['code' => '38']);
        $this->actingAs($manager)->getJson($this->route('state', $testWarehouse))->assertJsonPath('published_prefix', null);

        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['objects'] = [
            $this->object('calle', 'floor-aisle', 'Calle 101', 1000, 1000, 1600, 9000, 2400) + ['number' => 1, 'aisle' => '01'],
            $this->object('zona', 'floor', 'Zona norte', 3300, 1000, 1000, 1200, 1000),
            $document['objects'][15],
        ];
        $document['models'][0]['bays'] = 1;
        $document['models'][0]['levels'] = [700];

        foreach ([[$testWarehouse, '  pru  ', 'PRU'], [$nave23, 'N23', 'N23'], [$nave38, 'n38', 'N38']] as [$site, $raw, $prefix]) {
            $input = ['version' => 0, 'document' => $document + ['prefix' => $raw]];
            $saved = $this->postJson($this->route('save', $site), $input)->assertCreated()
                ->assertJsonPath('document.prefix', $prefix)->json();
            $this->getJson($this->route('state', $site))->assertJsonPath('document.prefix', $prefix);
            $review = $this->postJson($this->route('preview', $site), $saved)->assertOk()
                ->assertJsonCount(0, 'conflicts')->assertJsonPath('new.0.code', $prefix.'-CALLE-101')
                ->assertJsonPath('new.0.after.aisle', '101')->assertJsonPath('new.1.code', $prefix.'-ZONA-1')
                ->assertJsonPath('new.2.code', $prefix.'-E01-01-01')->json();
            $result = $this->postJson($this->route('publish', $site), [
                'version' => 1, 'token' => $review['token'], 'confirmed' => true, 'confirm_prefix' => true,
            ])->assertOk()->assertJsonPath('created', 3)->json();
            $this->getJson($this->route('state', $site))->assertJsonPath('published_prefix', $prefix);
            $this->assertSame($prefix, $site->fresh()->location_prefix);

            $retry = $this->postJson($this->route('preview', $site), ['version' => 2, 'document' => $result['document']])
                ->assertOk()->assertJsonPath('already_published', true)->assertJsonCount(0, 'new')->json();
            $this->postJson($this->route('publish', $site), ['version' => 2, 'token' => $retry['token'], 'confirmed' => true])
                ->assertOk()->assertJsonPath('created', 0);
            $this->assertSame(3, $site->locations()->count());
        }

        $invalid = ['version' => 2, 'document' => $document + ['prefix' => 'PR U']];
        $this->postJson($this->route('preview', $nave38), $invalid)->assertUnprocessable()->assertJsonValidationErrors('prefix');
        $taken = ['version' => 2, 'prefix' => 'PRU'];
        $this->postJson($this->route('prefix-preview', $nave38), $taken)->assertOk()->assertJsonPath('conflicts.0.code', 'PRU');
    }

    public function test_prefix_changes_preserve_stock_and_protect_legacy_labels_and_custom_codes(): void
    {
        [$manager, $site] = $this->fixture();
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['objects'] = [
            $this->object('calle', 'floor-aisle', 'Calle 101', 1000, 1000, 2000, 9000, 2400) + ['pallet_capacity' => 24],
            $this->object('especial', 'floor-aisle', 'Calle especial', 3800, 1000, 2000, 9000, 0),
        ];
        $document['overrides'] = [['key' => 'especial', 'code' => 'N23-ESPECIAL']];
        $this->actingAs($manager);
        $preview = $this->postJson($this->route('preview', $site), ['version' => 0, 'document' => $document])->assertOk()->json();
        $published = $this->postJson($this->route('publish', $site), [
            'version' => 0, 'document' => $document, 'token' => $preview['token'], 'confirmed' => true,
        ])->assertOk()->json();
        $street = $site->locations()->where('code', 'N23-CALLE-101')->sole();
        $custom = $site->locations()->where('code', 'N23-ESPECIAL')->sole();
        $street->update(['code' => 'N23-CALLE-1', 'aisle' => '1']);
        $legacy = WarehousePlanRevision::query()->where('warehouse_id', $site->id)->where('scenario', '')->sole();
        $legacyGeometry = $legacy->geometry;
        foreach ($legacyGeometry['features'] as &$feature) {
            unset($feature['automatic_code']);
            if ($feature['location_id'] === $street->id) {
                $feature['label'] = $feature['generated_code'] = $feature['element_code'] = 'N23-CALLE-1';
            }
        }
        unset($feature);
        $legacy->update(['geometry' => $legacyGeometry]);
        $capacity = LocationCapacitySetting::findOrFail($street->id)->getRawOriginal();
        $item = Item::factory()->for($site->client)->create();
        $batch = StockPallet::factory()->for($item)->for($street)->create(['quantity_units' => 80, 'lot' => 'LOTE-LAB-PREFIJO']);
        $unlocated = StockPallet::factory()->for($item)->create(['location_id' => null, 'unlocated_warehouse_id' => $site->id]);
        $this->assertSame($unlocated->id, $site->unlocatedStockPallets()->sole()->id);
        $unit = LogisticUnit::query()->create(['client_id' => $site->client_id, 'stock_pallet_id' => $batch->id,
            'code' => 'LAB-001', 'status' => LogisticUnit::ACTIVE, 'kind' => 'pallet', 'contents' => [],
            'operation_key' => 'lab-prefix-unit', 'operation_fingerprint' => str_repeat('a', 64)]);
        $order = MerchandiseRequest::factory()->for($site->client)->create();
        $line = MerchandiseRequestLine::factory()->for($item)->create(['merchandise_request_id' => $order->id]);
        StockReservation::query()->create(['client_id' => $site->client_id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $line->id, 'stock_pallet_id' => $batch->id, 'logistic_unit_id' => $unit->id, 'remaining_units' => 1]);
        $receipt = GoodsReceipt::factory()->for($site->client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED]);
        $receiptLine = GoodsReceiptLine::factory()->for($receipt)->for($street)->create();
        DB::table('stock_serials')->insert(['item_id' => $item->id, 'stock_pallet_id' => $batch->id,
            'goods_receipt_line_id' => $receiptLine->id, 'number' => 'SERIE-LAB', 'number_key' => hash('sha256', 'SERIE-LAB')]);
        $movement = app(InventoryMovementService::class);
        $movement->record($movement->snapshot(null), $movement->snapshot($batch), InventoryMovement::OPENING_BALANCE, 'lab-prefix-opening', 'lab-prefix');
        $before = $this->stockState();

        $changed = $published['document'];
        $changed['prefix'] = 'PRU';
        $collision = Location::factory()->for($site)->create(['code' => 'PRU-CALLE-101']);
        $general = $this->postJson($this->route('preview', $site), ['version' => 1, 'document' => $changed])->assertOk()
            ->assertJsonPath('conflicts.0.kind', 'separate_prefix')->json();
        $this->postJson($this->route('publish', $site), [
            'version' => 1, 'document' => $changed, 'token' => $general['token'],
            'confirmed' => true, 'confirm_prefix' => true, 'catalog_confirmed' => true,
        ])->assertUnprocessable();

        $input = ['version' => 1, 'prefix' => 'PRU'];
        $blocked = $this->postJson($this->route('prefix-preview', $site), $input)->assertOk()
            ->assertJsonPath('conflicts.0.code', 'PRU-CALLE-101')->json();
        $this->postJson($this->route('prefix-apply', $site), $input + [
            'token' => $blocked['token'], 'confirmed' => true,
        ])->assertUnprocessable();
        $collision->update(['code' => 'FUERA-DEL-PLANO']);

        $review = $this->postJson($this->route('prefix-preview', $site), $input)->assertOk()
            ->assertJsonCount(0, 'conflicts')->assertJsonCount(1, 'catalog_changes')
            ->assertJsonPath('before', 'N23')->assertJsonPath('after', 'PRU')
            ->assertJsonPath('catalog_changes.0.before.code', 'N23-CALLE-1')
            ->assertJsonPath('catalog_changes.0.after.code', 'PRU-CALLE-101')->json();
        $payload = $input + ['token' => $review['token']];
        $this->postJson($this->route('prefix-apply', $site), $payload)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->postJson($this->route('prefix-apply', $site), $payload + ['confirmed' => true])
            ->assertOk()->assertJsonPath('updated', 1);
        $this->getJson($this->route('state', $site))->assertJsonPath('document.links.0.location_id', $street->id);

        $this->assertSame('PRU-CALLE-101', $street->fresh()->code);
        $this->assertSame('N23-ESPECIAL', $custom->fresh()->code);
        $this->assertSame($street->id, LocationCodeAlias::owner($site->id, 'N23-CALLE-1'));
        $this->assertSame($before, $this->stockState());
        $this->assertSame($capacity, LocationCapacitySetting::findOrFail($street->id)->getRawOriginal());
        $this->get(route('locations.index', ['warehouse_id' => $site->id, 'search' => 'N23-CALLE-1']))->assertOk()->assertSee('PRU-CALLE-101');
        $this->get(route('warehouse-designer.label', [$site->id, $street->id]))->assertOk()->assertSee('Code 39: PRU-CALLE-101');
        $this->getJson(route('warehouse-visual.map', $site->id))->assertOk()
            ->assertJsonPath('geometry.features.0.label', 'PRU-CALLE-101')->assertJsonPath('geometry.features.0.location_id', $street->id);
        $this->actingAs($this->user(Role::ADMINISTRACION))->postJson($this->route('prefix-apply', $site), $payload + ['confirmed' => true])->assertForbidden();
    }

    public function test_legacy_prefix_repair_and_retirement_leave_both_other_warehouses_and_pending_edits_intact(): void
    {
        [$manager, $test] = $this->fixture();
        $test->update(['code' => 'PRUEBA', 'name' => 'Almacén de pruebas']);
        $this->actingAs($manager);
        $document = $this->sample();
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['prefix'] = 'N23';
        $document['objects'] = [
            $this->object('c101', 'floor-aisle', 'Calle 1', 1000, 1000, 2000, 9000, 2000) + ['number' => 1, 'pallet_capacity' => 24],
            $this->object('c102', 'floor-aisle', 'Calle 2', 4000, 1000, 2000, 9000, 2000) + ['number' => 2],
        ];
        $initial = ['version' => 0, 'document' => $document];
        $preview = $this->postJson($this->route('preview', $test), $initial)->assertOk()->json();
        $started = $this->postJson($this->route('publish', $test), $initial + [
            'confirmed' => true, 'confirm_prefix' => true, 'token' => $preview['token'],
        ])->assertOk()->json();
        [$street, $neighbor] = $test->locations()->orderBy('id')->get()->all();

        // Restore the shape of the revisions and catalogue generated before independent prefixes.
        $test->forceFill(['location_prefix' => null])->save();
        $basis = $started['document'];
        $basis['objects'][0]['label'] = 'Calle 101';
        $basis['objects'][1]['label'] = 'Calle 102';
        foreach ([$street, $neighbor] as $i => $location) {
            $location->update(['name' => $basis['objects'][$i]['label']]);
        }
        foreach (WarehousePlanRevision::query()->where('warehouse_id', $test->id)->get() as $revision) {
            $geometry = $revision->geometry;
            if ($revision->scenario === '') {
                unset($geometry['location_prefix'], $geometry['prefix_change']);
                foreach ($geometry['features'] as $i => &$feature) {
                    unset($feature['automatic_code']);
                    $feature['display_name'] = $feature['generated_name'] = $basis['objects'][$i]['label'];
                }
                unset($feature);
            } else {
                $geometry['document'] = $basis;
            }
            $revision->update(['geometry' => $geometry]);
        }

        $nave23 = Warehouse::factory()->for($test->client)->create(['code' => '23', 'name' => 'Nave 23']);
        $nave38 = Warehouse::factory()->for($test->client)->create(['code' => '38', 'name' => 'Nave 38']);
        $other23 = Location::factory()->for($nave23)->create(['code' => 'N23-CALLE-1']);
        $other38 = Location::factory()->for($nave38)->create(['code' => 'N38-CALLE-1']);
        $item = Item::factory()->for($test->client)->create();
        foreach ([$other23, $other38] as $location) {
            StockPallet::factory()->for($item)->for($location)->create(['quantity_units' => 15]);
        }
        $batch = StockPallet::factory()->for($item)->for($street)->create(['quantity_units' => 80, 'lot' => 'LAB-INC0043', 'units_per_pallet' => 80]);
        $unit = LogisticUnit::query()->create(['client_id' => $test->client_id, 'stock_pallet_id' => $batch->id,
            'code' => 'LAB-0043', 'status' => LogisticUnit::ACTIVE, 'kind' => 'pallet', 'contents' => [],
            'operation_key' => 'lab-inc0043-unit', 'operation_fingerprint' => str_repeat('b', 64)]);
        $order = MerchandiseRequest::factory()->for($test->client)->create();
        $line = MerchandiseRequestLine::factory()->for($item)->create(['merchandise_request_id' => $order->id]);
        $reservation = StockReservation::query()->create(['client_id' => $test->client_id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $line->id, 'stock_pallet_id' => $batch->id, 'logistic_unit_id' => $unit->id, 'remaining_units' => 10]);
        $receipt = GoodsReceipt::factory()->for($test->client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED]);
        $receiptLine = GoodsReceiptLine::factory()->for($receipt)->for($street)->create();
        $serial = DB::table('stock_serials')->insertGetId(['item_id' => $item->id, 'stock_pallet_id' => $batch->id,
            'goods_receipt_line_id' => $receiptLine->id, 'number' => 'SERIE-LAB-0043', 'number_key' => hash('sha256', 'SERIE-LAB-0043')]);
        $before = $this->stockState();
        $otherBefore = [$this->warehouseState($nave23), $this->warehouseState($nave38)];
        $original = $this->warehouseState($test);

        $target = ['version' => 1, 'object_ids' => ['c101'], 'location_ids' => [$street->id]];
        $this->postJson($this->route('retire-preview', $test), $target)->assertOk()
            ->assertJsonPath('warehouse.id', $test->id)->assertJsonPath('locations.0.id', $street->id)
            ->assertJsonPath('locations.0.code', 'N23-CALLE-1')->assertJsonPath('impact.units', 80);
        $this->assertSame($original, $this->warehouseState($test));
        $this->postJson($this->route('retire-preview', $test), array_replace($target, ['location_ids' => [$street->id, $other23->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('links');
        $this->postJson($this->route('retire-preview', $test), array_replace($target, ['location_ids' => [$neighbor->id]]))
            ->assertUnprocessable();
        $manipulated = $basis;
        $manipulated['links'][0]['location_id'] = $other38->id;
        $this->postJson($this->route('save', $test), ['version' => 1, 'document' => $manipulated])->assertUnprocessable()->assertJsonValidationErrors('links');

        $pending = $basis;
        $pending['access'] = 'Revisión de muelle pendiente';
        $pending['objects'][1]['x'] += 500;
        $pending['objects'][] = $this->object('dock', 'dock', 'Muelle pendiente', 6000, 15000, 2000, 1000, 0);
        $this->postJson($this->route('save', $test), ['version' => 1, 'document' => $pending])->assertCreated();
        $prefix = ['version' => 2, 'prefix' => 'PRU'];
        $review = $this->postJson($this->route('prefix-preview', $test), $prefix)->assertOk()
            ->assertJsonPath('pending_draft', true)->assertJsonCount(0, 'conflicts')->assertJsonCount(2, 'catalog_changes')
            ->assertJsonPath('catalog_changes.0.before.code', 'N23-CALLE-1')->assertJsonPath('catalog_changes.0.after.code', 'PRU-CALLE-101')
            ->assertJsonPath('catalog_changes.1.before.code', 'N23-CALLE-2')->assertJsonPath('catalog_changes.1.after.code', 'PRU-CALLE-102')->json();
        $this->postJson($this->route('prefix-apply', $test), $prefix + ['token' => $review['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('updated', 2)->assertJsonPath('published_version', 2);
        $this->assertSame($before, $this->stockState());
        $this->assertSame($street->id, LocationCodeAlias::owner($test->id, 'N23-CALLE-1'));
        $this->assertNull(LocationCodeAlias::owner($nave23->id, 'N23-CALLE-1'));
        $neighborAfterPrefix = $neighbor->fresh()->getRawOriginal();

        $state = $this->getJson($this->route('state', $test))->assertJsonPath('document.prefix', 'PRU')
            ->assertJsonPath('document.access', 'Revisión de muelle pendiente')->assertJsonCount(3, 'document.objects')->json();
        $target['version'] = $state['version'];
        $remove = $this->postJson($this->route('retire-preview', $test), $target)->assertOk()
            ->assertJsonPath('locations.0.code', 'PRU-CALLE-101')->assertJsonPath('pending_draft', true)
            ->assertJsonCount(1, 'locations')->assertJsonPath('impact.reserved_units', 10)->json();
        $payload = $target + ['token' => $remove['token']];
        $this->postJson($this->route('retire', $test), $payload)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->postJson($this->route('retire', $test), $payload + ['confirmed' => true, 'document' => $manipulated])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->assertSame($before, $this->stockState());

        $this->postJson($this->route('retire', $test), $payload + ['confirmed' => true])->assertOk()->assertJsonPath('retired', 1);
        $this->assertTrue($street->fresh()->retired());
        $this->assertSame($neighborAfterPrefix, $neighbor->fresh()->getRawOriginal());
        $this->assertSame(80, $batch->fresh()->quantity_units);
        $this->assertNull($batch->fresh()->location_id);
        $this->assertSame($test->id, $batch->fresh()->unlocated_warehouse_id);
        $this->assertSame($batch->id, $unit->fresh()->stock_pallet_id);
        $this->assertSame(10, $reservation->fresh()->remaining_units);
        $this->assertSame($batch->id, DB::table('stock_serials')->find($serial)->stock_pallet_id);
        $this->assertDatabaseHas('inventory_movements', ['from_location_id' => $street->id, 'to_location_id' => null,
            'from_warehouse_id' => $test->id, 'to_warehouse_id' => $test->id, 'units_delta' => 0]);
        $this->assertSame($otherBefore, [$this->warehouseState($nave23), $this->warehouseState($nave38)]);
        $this->getJson($this->route('state', $test))->assertJsonCount(2, 'document.objects')
            ->assertJsonPath('document.objects.0.x', 4500)->assertJsonPath('document.objects.1.id', 'dock')
            ->assertJsonPath('document.links.0.location_id', $neighbor->id);
        $this->getJson(route('warehouse-visual.map', $test->id))->assertJsonCount(1, 'geometry.features')
            ->assertJsonPath('geometry.features.0.location_id', $neighbor->id)->assertJsonPath('geometry.features.0.x', 4000);
    }

    private function warehouseState(Warehouse $site): array
    {
        $locations = Location::query()->where('warehouse_id', $site->id)->orderBy('id')->get();

        return [$site->fresh()->getRawOriginal(), $locations->map->getRawOriginal()->all(),
            $this->stockStateForLocations($locations->modelKeys(), $site),
            DB::table('warehouse_plan_revisions')->where('warehouse_id', $site->id)->orderBy('id')->get()->toJson(),
            DB::table('location_code_aliases')->where('warehouse_id', $site->id)->orderBy('id')->get()->toJson()];
    }

    private function stockStateForLocations(array $ids, Warehouse $site): string
    {
        return DB::table('stock_pallets')->whereIn('location_id', $ids)->orWhere('unlocated_warehouse_id', $site->id)->orderBy('id')->get()->toJson();
    }

    private function fixture(): array
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $site = Warehouse::factory()->for($client)->create(['code' => 'N23', 'name' => 'Nave 23 ficticia']);
        $admin = $this->user(Role::SUPERADMIN);

        return [$admin, $site];
    }

    private function grant(User $actor, Warehouse $site): void
    {
        OperationalTaskScope::create(['user_id' => $actor->id, 'client_id' => $site->client_id, 'warehouse_id' => $site->id, 'enabled' => true]);
    }

    private function user(string $role, ?int $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client]);
    }

    private function route(string $name, Warehouse $site): string
    {
        return route('warehouse-designer.'.$name, $site->id);
    }

    private function stockState(): array
    {
        return collect(['stock_pallets', 'stock_reservations', 'inventory_movements', 'logistic_units', 'stock_serials'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    private function sample(): array
    {
        $objects = [];
        for ($i = 1; $i <= 15; $i++) {
            $objects[] = $this->object('c'.$i, 'aisle', 'Calle '.$i, 250 + ($i - 1) * 950, 1000, 500, 14000, 0);
        }
        for ($i = 1; $i <= 3; $i++) {
            $objects[] = $this->object('r'.$i, 'rack', 'R0'.$i, $i * 3500 - 3000, 17000, 3000, 1000, 4000)
                + ['model' => 'abc', 'aisle' => '01', 'side' => 'I'];
        }

        return ['width' => 15000, 'depth' => 60000, 'height' => 7000, 'orientation' => 'N', 'access' => 'Muelle norte',
            'pattern' => DesignerGeometry::PATTERN, 'links' => [], 'objects' => $objects, 'background' => null,
            'models' => [['id' => 'abc', 'name' => 'Rack de ensayo', 'width' => 3000, 'depth' => 1000, 'height' => 4000,
                'bays' => 3, 'levels' => [700, 700, 700, 700, 700], 'positions' => 1, 'storage' => 'pallet', 'face' => 'front',
                'capacity' => 1, 'max_kg' => null]],
        ];
    }

    private function object(string $id, string $type, string $label, int $x, int $y, int $width, int $depth, int $height): array
    {
        return compact('id', 'type', 'label', 'x', 'y', 'width', 'depth', 'height') + ['z' => 0, 'turn' => 0];
    }
}
