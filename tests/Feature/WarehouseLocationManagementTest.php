<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LocationCodeAlias;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Locations\LocationCatalogService;
use App\Services\WarehouseVisual\WarehouseDesigner;
use App\Support\WmsNavigation;
use Database\Seeders\ClientSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WarehouseLocationManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_previous_label_is_searchable_and_reserved_for_its_existing_location(): void
    {
        $this->seedBaseData();
        $site = Warehouse::factory()->create();
        $elsewhere = Warehouse::factory()->create();
        $location = Location::factory()->for($site)->create(['code' => 'PRU-CALLE-101']);
        $oldCode = 'N23-CALLE-1';
        LocationCodeAlias::remember($location, $oldCode);
        Location::factory()->for($elsewhere)->create(['code' => $oldCode]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('locations.index', ['warehouse_id' => $site->id, 'search' => 'n23-calle-1']))
            ->assertOk()->assertViewHas('locations', fn ($results) => $results->getCollection()->modelKeys() === [$location->id]);
        $this->getJson(route('ajax.locations', ['q' => 'n23-calle-1']))
            ->assertOk()->assertJsonFragment(['id' => $location->id, 'value' => 'PRU-CALLE-101']);

        $location->update(['code' => $oldCode]);
        $location->update(['code' => 'PRU-CALLE-101']);
        $location->forceFill(['active' => false, 'catalog_version' => 1])->save();
        $this->get(route('locations.index', ['warehouse_id' => $site->id, 'search' => $oldCode]))
            ->assertOk()->assertViewHas('locations', fn ($results) => $results->isEmpty());

        $this->expectException(ValidationException::class);
        Location::factory()->for($site)->create(['code' => $oldCode]);
    }

    public function test_matrix_cannot_claim_a_previous_label(): void
    {
        $site = Warehouse::factory()->create();
        $location = Location::factory()->for($site)->create(['code' => 'PRU-CALLE-101']);
        LocationCodeAlias::remember($location, 'ANTIGUO-1-A');

        $this->expectException(ValidationException::class);
        app(LocationCatalogService::class)->createMatrix($site->id, 'ANTIGUO', 1, 2, ['A']);
    }

    public function test_only_superadmin_can_list_warehouses(): void
    {
        $this->seedBaseData();
        Warehouse::factory()->create([
            'code' => 'MAX-01',
            'name' => 'MAXIMO PRINCIPAL',
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('warehouses.index'))->assertOk()->assertSee('Almacenes')->assertSee('MAX-01');
        $this->actingAs($this->makeUserWithRole(Role::ADMINISTRACION))
            ->get(route('warehouses.index'))->assertForbidden();
    }

    public function test_superadmin_can_create_warehouse(): void
    {
        $this->seedBaseData();
        $user = $this->makeUserWithRole(Role::SUPERADMIN);
        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();

        $this->actingAs($user)
            ->post(route('warehouses.store'), [
                'client_id' => $client->id,
                'code' => ' fr-wh-01 ',
                'name' => ' Friesland principal ',
                'active' => '1',
            ])
            ->assertRedirect(route('warehouses.index'));

        $this->assertDatabaseHas('warehouses', [
            'client_id' => $client->id,
            'code' => 'FR-WH-01',
            'name' => 'Friesland principal',
            'active' => true,
        ]);
    }

    public function test_almacen_cannot_view_or_create_warehouses(): void
    {
        $this->seedBaseData();
        Warehouse::factory()->create([
            'code' => 'MAX-01',
        ]);

        $user = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($user)
            ->get(route('warehouses.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('warehouses.create'))
            ->assertForbidden();
    }

    public function test_locations_index_is_forbidden_for_almacen(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create([
            'code' => 'MAX-01',
        ]);
        Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'A1-01',
        ]);

        $user = $this->makeUserWithRole(Role::ALMACEN);

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertForbidden();
    }

    public function test_compact_location_codes_sort_by_element_number_before_pagination(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => 'N23']);
        $codes = ['N23-ZONA-11', 'N23-ZONA-2', 'N23-E100-01-01', 'N23-E99-01-01', 'N23-CALLE-15', 'N23-CALLE-2'];
        foreach ($codes as $code) {
            Location::factory()->for($warehouse)->create(['code' => $code]);
        }

        $response = $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('locations.index', ['warehouse_id' => $warehouse->id]))->assertOk();
        $this->assertSame(array_reverse($codes), $response->viewData('locations')->pluck('code')->all());
    }

    public function test_activation_controls_explain_pilot_protection_and_keep_the_selection_intact(): void
    {
        $this->seedBaseData();
        $client = Client::query()->where('code', 'FRIESLAND')->firstOrFail();
        $warehouse = Warehouse::factory()->for($client)->create();
        $protected = Location::factory()->for($warehouse)->create();
        $ordinary = Location::factory()->for($warehouse)->create();
        DB::table('pilot_protected_locations')->insert([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'location_id' => $protected->id,
        ]);
        $selection = ['action' => 'deactivate', 'all' => false, 'ids' => [$ordinary->id, $protected->id]];
        $preview = $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->postJson(route('locations.selection.preview'), $selection)
            ->assertOk()->assertJsonPath('blockers.Ubicaciones protegidas por un piloto', 1)->json();
        $this->postJson(route('locations.selection.apply'), $selection + ['token' => $preview['token']])
            ->assertUnprocessable();
        $this->assertTrue($ordinary->fresh()->active);
        $this->assertTrue($protected->fresh()->active);
    }

    public function test_superadmin_can_use_legacy_creation_in_a_warehouse_without_a_plan(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create([
            'code' => 'MAX-01',
        ]);

        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->post(route('locations.store'), [
                'warehouse_id' => $warehouse->id,
                'code' => ' a1-01 ',
                'name' => ' Hueco frontal ',
                'zone' => ' BULK ',
                'aisle' => ' A1 ',
                'rack' => ' 01 ',
                'level' => ' 01 ',
                'position' => ' 01 ',
                'active' => '1',
            ])
            ->assertRedirect(route('locations.index'));

        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'code' => 'A1-01',
            'name' => 'Hueco frontal',
            'zone' => 'BULK',
            'aisle' => 'A1',
        ]);
    }

    public function test_catalog_links_to_the_designer_instead_of_legacy_creation(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create([
            'code' => 'MAX-01',
        ]);
        $location = Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'A1-01',
        ]);

        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertOk()
            ->assertSee('Abrir Diseñador de nave')
            ->assertDontSee(route('locations.create'), false)
            ->assertDontSee(route('locations.edit', $location), false)
            ->assertDontSee(route('locations.toggle-active', $location), false);
    }

    public function test_duplicate_location_code_is_not_allowed_within_same_warehouse(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create();
        Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'A1-01',
        ]);

        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->from(route('locations.create'))
            ->post(route('locations.store'), [
                'warehouse_id' => $warehouse->id,
                'code' => 'a1-01',
                'name' => 'Duplicada',
                'active' => '1',
            ])
            ->assertRedirect(route('locations.create'))
            ->assertSessionHasErrors('code');
    }

    public function test_same_location_code_is_allowed_in_different_warehouses(): void
    {
        $this->seedBaseData();
        $firstWarehouse = Warehouse::factory()->create(['code' => 'MAX-01']);
        $secondWarehouse = Warehouse::factory()->create(['code' => 'MAX-02']);

        Location::factory()->create([
            'warehouse_id' => $firstWarehouse->id,
            'code' => 'A1-01',
        ]);

        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->post(route('locations.store'), [
                'warehouse_id' => $secondWarehouse->id,
                'code' => 'A1-01',
                'name' => 'Repetida en otro almacen',
                'active' => '1',
            ])
            ->assertRedirect(route('locations.index'));

        $this->assertDatabaseCount('locations', 2);
    }

    public function test_numeric_location_codes_are_normalized_before_duplicate_validation(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => 'MAX-38']);
        Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '6']);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->from(route('locations.create'))
            ->post(route('locations.store'), [
                'warehouse_id' => $warehouse->id,
                'code' => ' 06 ',
                'active' => '1',
            ])
            ->assertRedirect(route('locations.create'))
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Location::query()->where('warehouse_id', $warehouse->id)->count());
    }

    public function test_prefixed_calle_location_code_is_normalized_before_duplicate_validation(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '38', 'name' => 'NAVE 38']);
        Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '11']);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->from(route('locations.create'))
            ->post(route('locations.store'), [
                'warehouse_id' => $warehouse->id,
                'code' => ' Calle 11 ',
                'active' => '1',
            ])
            ->assertRedirect(route('locations.create'))
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Location::query()->where('warehouse_id', $warehouse->id)->count());
    }

    public function test_editing_location_cannot_duplicate_physical_location_with_prefixed_code(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '38', 'name' => 'NAVE 38']);
        Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '11']);
        $editable = Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '12']);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->from(route('locations.edit', $editable))
            ->put(route('locations.update', $editable), [
                'warehouse_id' => $warehouse->id,
                'code' => 'NAVE 38 - Calle 11',
                'active' => '1',
            ])
            ->assertRedirect(route('locations.edit', $editable))
            ->assertSessionHasErrors('code');

        $this->assertSame('12', $editable->fresh()->code);
    }

    public function test_nave_38_locations_index_uses_natural_order_and_keeps_distinct_warehouse_ids(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '38',
            'name' => 'NAVE 38',
        ]);

        foreach (['10', '0', 'F', '2', 'A', '11', '1'] as $code) {
            Location::factory()->create([
                'warehouse_id' => $warehouse->id,
                'code' => $code,
                'active' => true,
            ]);
        }

        $duplicateWarehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '038',
            'name' => 'NAVE 38',
            'active' => true,
        ]);
        DB::table('locations')->insert([
            'warehouse_id' => $duplicateWarehouse->id,
            'code' => '02',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $content = $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('locations.index', ['warehouse_id' => $warehouse->id]))
            ->assertOk()
            ->assertSee('NAVE 38')
            ->assertSee('value="'.$duplicateWarehouse->id.'"', false)
            ->assertSee('ID '.$duplicateWarehouse->id)
            ->getContent();

        $positions = collect(['0', '1', '2', '10', '11', 'A', 'F'])
            ->mapWithKeys(fn (string $code): array => [$code => strpos($content, 'title="'.$code.'">'.$code.'</strong>')]);

        $positions->each(fn ($position) => $this->assertNotFalse($position));

        $this->assertTrue(
            $positions['0'] < $positions['1']
            && $positions['1'] < $positions['2']
            && $positions['2'] < $positions['10']
            && $positions['10'] < $positions['11']
            && $positions['11'] < $positions['A']
            && $positions['A'] < $positions['F']
        );
    }

    public function test_catalog_summary_reports_the_whole_nave_and_labels_unknown_pallet_counts(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '23', 'name' => 'Nave 23']);
        $elsewhere = Warehouse::factory()->create(['code' => '38', 'name' => 'Nave 38']);
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 10]);
        $locations = collect(['full', 'space', 'empty', 'unknown', 'unmeasured', 'blocked'])->mapWithKeys(fn (string $key) => [
            $key => Location::factory()->for($warehouse)->create(['code' => 'N23-CALLE-'.strtoupper($key), 'active' => true]),
        ]);

        foreach ($locations->except('unmeasured') as $key => $location) {
            $facts = ['logistic_units' => ['status' => 'accredited', 'value' => 24, 'source' => 'designer']];
            if ($key === 'blocked') {
                $facts['use'] = ['status' => 'accredited', 'value' => 'blocked'];
            }
            LocationCapacitySetting::query()->create(['location_id' => $location->id, 'version' => 1, 'facts' => $facts]);
        }

        foreach (['full' => 24, 'space' => 18, 'unknown' => 3, 'unmeasured' => 12] as $key => $pallets) {
            $batch = StockPallet::factory()->for($item)->for($locations[$key], 'location')->create([
                'quantity_units' => $pallets * 10, 'units_per_pallet' => 10, 'full_pallets' => $pallets, 'peaks_count' => 0, 'peak_1' => 0,
            ]);
            $batch->setPalletCountEvidence($key !== 'unknown');
            $batch->save();
        }

        Location::factory()->for($elsewhere)->create(['code' => 'N38-CALLE-EXT']);
        StockPallet::factory()->for($item)->create(['location_id' => null, 'unlocated_warehouse_id' => $warehouse->id]);
        StockPallet::factory()->count(2)->for($item)->create(['location_id' => null, 'unlocated_warehouse_id' => $elsewhere->id]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('locations.index', ['warehouse_id' => $warehouse->id]))
            ->assertOk()
            ->assertViewHas('summary', ['physical' => 6, 'occupied' => 4, 'available' => 2, 'full' => 1, 'unlocated' => 1])
            ->assertSee('18/24 palés')->assertSee('75 %')->assertSee('6 plazas libres')
            ->assertSee('24/24 palés')->assertSee('Completa')
            ->assertSee('0/24 palés')->assertSee('Vacía')
            ->assertSee('12 palés')->assertSee('Capacidad sin definir')
            ->assertSee('Ocupación sin determinar')
            ->assertSee('data-row-menu', false)->assertSee('popover="manual"', false)
            ->assertSee(route('stock.index', ['warehouse_id' => $warehouse->id, 'location_state' => 'unlocated']))
            ->assertDontSee('N38-CALLE-EXT');

        $this->get(route('locations.index', ['warehouse_id' => $warehouse->id, 'search' => 'N23-CALLE-EMPTY']))
            ->assertOk()->assertViewHas('summary', ['physical' => 6, 'occupied' => 4, 'available' => 2, 'full' => 1, 'unlocated' => 1])
            ->assertSee('0/24 palés')->assertDontSee('N23-CALLE-FULL');
    }

    public function test_warehouse_filter_hides_inactive_homonyms_without_pending_stock(): void
    {
        $this->seedBaseData();
        $active = Warehouse::factory()->create(['code' => '38', 'name' => 'Nave 38']);
        $historic = Warehouse::factory()->inactive()->create(['code' => '38', 'name' => 'Nave 38']);
        $location = Location::factory()->for($active)->create(['code' => 'PRINCIPAL-38']);
        $old = Location::factory()->for($historic)->create(['code' => 'HISTORICA-38']);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('locations.index'))
            ->assertOk()
            ->assertViewHas('warehouses', fn ($options) => $options->modelKeys() === [$active->id])
            ->assertSee($location->code)->assertDontSee($old->code);
        $this->get(route('locations.index', ['warehouse_id' => $historic->id, 'status' => 'virtual']))
            ->assertOk()->assertSee('Histórica')->assertDontSee($old->code);
        $this->assertSame($historic->id, $old->fresh()->warehouse_id);
    }

    public function test_locations_index_supports_all_warehouse_filter(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create();
        Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'A1',
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('locations.index'))
            ->assertOk()
            ->assertSee('Todas las naves');
    }

    public function test_locations_index_hides_locations_from_inactive_warehouses(): void
    {
        $this->seedBaseData();
        $activeWarehouse = Warehouse::factory()->create(['code' => 'ACTIVA', 'active' => true]);
        $inactiveWarehouse = Warehouse::factory()->inactive()->create(['code' => 'INACTIVA']);
        Location::factory()->create(['warehouse_id' => $activeWarehouse->id, 'code' => 'VISIBLE-01']);
        Location::factory()->create(['warehouse_id' => $inactiveWarehouse->id, 'code' => 'OCULTA-01']);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('locations.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('VISIBLE-01')
            ->assertDontSee('OCULTA-01');
    }

    public function test_catalog_hides_legacy_purge_and_other_internal_roles_cannot_open_it(): void
    {
        $this->seedBaseData();

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->get(route('locations.index'))
            ->assertOk()
            ->assertDontSee(route('locations.purge'), false);

        foreach ([Role::ADMINISTRACION, Role::ALMACEN] as $roleSlug) {
            $this->actingAs($this->makeUserWithRole($roleSlug))
                ->get(route('locations.index'))
                ->assertForbidden();
        }
    }

    public function test_location_range_creation_creates_missing_numeric_locations_without_duplicates(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '38', 'name' => 'NAVE 38']);
        Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '5']);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('locations.range.store'), [
                'warehouse_id' => $warehouse->id,
                'type' => 'calle',
                'from' => 0,
                'to' => 10,
            ])
            ->assertRedirect(route('locations.index', ['warehouse_id' => $warehouse->id]));

        $this->assertSame(11, Location::query()->where('warehouse_id', $warehouse->id)->count());
        $this->assertSame(1, Location::query()->where('warehouse_id', $warehouse->id)->where('code', '5')->count());
        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'code' => '0',
            'name' => 'Calle 0',
        ]);
        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'code' => '10',
            'name' => 'Calle 10',
        ]);
    }

    public function test_location_range_creation_validates_order_and_large_confirmation(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create();
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->from(route('locations.index'))
            ->post(route('locations.range.store'), [
                'warehouse_id' => $warehouse->id,
                'type' => 'calle',
                'from' => 20,
                'to' => 10,
            ])
            ->assertRedirect(route('locations.index'))
            ->assertSessionHasErrors('to');

        $this->actingAs($user)
            ->from(route('locations.index'))
            ->post(route('locations.range.store'), [
                'warehouse_id' => $warehouse->id,
                'type' => 'calle',
                'from' => 0,
                'to' => 1001,
            ])
            ->assertRedirect(route('locations.index'))
            ->assertSessionHasErrors('range_confirmation');
    }

    public function test_location_matrix_creation_is_idempotent_and_preserves_existing_locations(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '23',
            'name' => 'NAVE 23',
        ]);
        $existing = Location::factory()->inactive()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'CHI-4-C',
            'name' => 'Registro existente',
            'aisle' => 'ANTIGUO',
            'rack' => 'X',
            'level' => 'Z',
        ]);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);
        $payload = [
            'warehouse_id' => $warehouse->id,
            'prefix' => ' chi ',
            'module_from' => 1,
            'module_to' => 8,
            'levels' => 'a, b, c, d, e',
        ];

        $this->actingAs($user)
            ->post(route('locations.matrix.store'), $payload)
            ->assertRedirect(route('locations.index', ['warehouse_id' => $warehouse->id]))
            ->assertSessionHas('status', 'Matriz procesada: 39 creadas, 1 ya existentes.');

        $expectedCodes = collect(range(1, 8))
            ->flatMap(fn (int $module) => collect(range('A', 'E'))
                ->map(fn (string $level): string => "CHI-{$module}-{$level}"))
            ->all();
        $actualCodes = Location::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('code', 'like', 'CHI-%')
            ->pluck('code')
            ->all();

        $this->assertCount(40, $actualCodes);
        $this->assertEqualsCanonicalizing($expectedCodes, $actualCodes);
        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'code' => 'CHI-1-A',
            'name' => 'CHI-1-A',
            'zone' => null,
            'aisle' => 'CHI',
            'rack' => '1',
            'level' => 'A',
            'position' => null,
            'active' => true,
        ]);
        $this->assertSame('Registro existente', $existing->fresh()->name);
        $this->assertSame('ANTIGUO', $existing->fresh()->aisle);
        $this->assertFalse($existing->fresh()->active);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->actingAs($user)
            ->post(route('locations.matrix.store'), $payload)
            ->assertRedirect(route('locations.index', ['warehouse_id' => $warehouse->id]))
            ->assertSessionHas('status', 'Matriz procesada: 0 creadas, 40 ya existentes.');

        $this->assertSame(40, Location::query()->where('warehouse_id', $warehouse->id)->count());
        $this->assertSame('Registro existente', $existing->fresh()->name);
        $this->assertSame('ANTIGUO', $existing->fresh()->aisle);
        $this->assertFalse($existing->fresh()->active);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_location_matrix_creation_rejects_invalid_values(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '23', 'name' => 'NAVE 23']);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->from(route('locations.index'))
            ->post(route('locations.matrix.store'), [
                'warehouse_id' => $warehouse->id,
                'prefix' => 'CHI / NORTE',
                'module_from' => 1,
                'module_to' => 8,
                'levels' => '',
            ])
            ->assertRedirect(route('locations.index'))
            ->assertSessionHasErrors(['prefix', 'levels']);

        $this->actingAs($user)
            ->from(route('locations.index'))
            ->post(route('locations.matrix.store'), [
                'warehouse_id' => $warehouse->id,
                'prefix' => 'CHI',
                'module_from' => 8,
                'module_to' => 1,
                'levels' => 'A, B',
            ])
            ->assertRedirect(route('locations.index'))
            ->assertSessionHasErrors('module_to');

        $this->actingAs($user)
            ->from(route('locations.index'))
            ->post(route('locations.matrix.store'), [
                'warehouse_id' => $warehouse->id,
                'prefix' => 'CHI',
                'module_from' => 1,
                'module_to' => 8,
                'levels' => 'A, a',
            ])
            ->assertRedirect(route('locations.index'))
            ->assertSessionHasErrors(['levels.0', 'levels.1']);

        $this->assertSame(0, Location::query()->where('warehouse_id', $warehouse->id)->count());
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_location_matrix_creation_stops_before_semantic_duplicate(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '23', 'name' => 'NAVE 23']);
        $user = $this->makeUserWithRole(Role::SUPERADMIN);
        Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'CHI - 1 - A',
        ]);

        $this->actingAs($user)
            ->from(route('locations.index'))
            ->post(route('locations.matrix.store'), [
                'warehouse_id' => $warehouse->id,
                'prefix' => 'CHI',
                'module_from' => 1,
                'module_to' => 8,
                'levels' => 'A, B, C, D, E',
            ])
            ->assertRedirect(route('locations.index'))
            ->assertSessionHasErrors('prefix');

        $this->assertSame(1, Location::query()->where('warehouse_id', $warehouse->id)->count());
        $this->assertDatabaseMissing('locations', [
            'warehouse_id' => $warehouse->id,
            'code' => 'CHI-1-A',
        ]);
    }

    public function test_client_cannot_create_location_matrix(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '23', 'name' => 'NAVE 23']);

        $this->actingAs($this->makeUserWithRole(Role::CLIENTE))
            ->post(route('locations.matrix.store'), [
                'warehouse_id' => $warehouse->id,
                'prefix' => 'CHI',
                'module_from' => 1,
                'module_to' => 8,
                'levels' => 'A, B, C, D, E',
            ])
            ->assertForbidden();

        $this->assertSame(0, Location::query()->where('warehouse_id', $warehouse->id)->count());
    }

    public function test_nave_23_chi_deployment_migration_creates_exact_matrix_idempotently(): void
    {
        $warehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '23',
            'name' => 'NAVE 23',
            'active' => true,
        ]);
        $receiptCount = GoodsReceipt::query()->count();
        $receiptLineCount = GoodsReceiptLine::query()->count();
        $stockCount = StockPallet::query()->count();
        $movementCount = DB::table('inventory_movements')->count();
        $migration = require database_path('migrations/2026_12_01_000002_create_chi_locations_in_warehouse_23.php');

        $migration->up();
        $migration->up();

        $locations = Location::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('code', 'like', 'CHI-%')
            ->get();

        $this->assertCount(40, $locations);
        $this->assertSame(40, $locations->pluck('code')->unique()->count());
        $this->assertTrue($locations->every(fn (Location $location): bool => $location->active));

        foreach (range(1, 8) as $rack) {
            foreach (range('A', 'E') as $level) {
                $this->assertDatabaseHas('locations', [
                    'warehouse_id' => $warehouse->id,
                    'code' => "CHI-{$rack}-{$level}",
                    'name' => "CHI-{$rack}-{$level}",
                    'aisle' => 'CHI',
                    'rack' => (string) $rack,
                    'level' => $level,
                    'active' => true,
                ]);
            }
        }

        $this->assertSame($receiptCount, GoodsReceipt::query()->count());
        $this->assertSame($receiptLineCount, GoodsReceiptLine::query()->count());
        $this->assertSame($stockCount, StockPallet::query()->count());
        $this->assertSame($movementCount, DB::table('inventory_movements')->count());
    }

    public function test_nave_23_chi_deployment_migration_stops_on_semantic_duplicate(): void
    {
        $warehouse = Warehouse::factory()->create([
            'client_id' => null,
            'code' => '23',
            'name' => 'NAVE 23',
            'active' => true,
        ]);
        Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'CHI - 1 - A',
        ]);
        $migration = require database_path('migrations/2026_12_01_000002_create_chi_locations_in_warehouse_23.php');

        try {
            $migration->up();
            $this->fail('La migracion debia detenerse ante una variante semantica de CHI-1-A.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('variante no canonica de CHI-1-A', $exception->getMessage());
        }

        $this->assertSame(1, Location::query()->where('warehouse_id', $warehouse->id)->count());
        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'code' => 'CHI - 1 - A',
        ]);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_locations_accept_free_and_prefixed_operational_codes(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create();
        $user = $this->makeUserWithRole(Role::SUPERADMIN);

        $this->actingAs($user)
            ->post(route('locations.store'), [
                'warehouse_id' => $warehouse->id,
                'type' => 'libre',
                'code' => ' fondo ',
                'active' => '1',
            ])
            ->assertRedirect(route('locations.index'));

        $this->actingAs($user)
            ->post(route('locations.store'), [
                'warehouse_id' => $warehouse->id,
                'type' => 'pasillo',
                'code' => ' A ',
                'active' => '1',
            ])
            ->assertRedirect(route('locations.index'));

        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'code' => 'FONDO',
            'name' => 'FONDO',
        ]);
        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'code' => 'PASILLO A',
            'name' => 'Pasillo A',
        ]);
    }

    public function test_only_superadmin_can_purge_locations(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '38']);

        foreach ([Role::ADMINISTRACION, Role::ALMACEN, Role::CLIENTE] as $roleSlug) {
            $this->actingAs($this->makeUserWithRole($roleSlug))
                ->post(route('locations.purge'), [
                    'scope' => 'warehouse',
                    'warehouse_id' => $warehouse->id,
                    'confirmation' => 'ELIMINAR UBICACIONES 38',
                ])
                ->assertForbidden();
        }
    }

    public function test_purge_requires_exact_confirmation(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['code' => '38']);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->from(route('locations.index'))
            ->post(route('locations.purge'), [
                'scope' => 'warehouse',
                'warehouse_id' => $warehouse->id,
                'confirmation' => 'ELIMINAR',
            ])
            ->assertRedirect(route('locations.index'))
            ->assertSessionHasErrors('confirmation');
    }

    public function test_legacy_purge_reopens_catalog_without_mutating_stock_or_history(): void
    {
        $this->seedBaseData();
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id, 'code' => '38']);
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => '11']);
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'default_location_id' => $location->id,
            'units_per_pallet' => 7500,
        ]);
        $stock = StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $location->id,
            'lot' => 'LOT-KEEP',
            'quantity_units' => 22500,
            'units_per_pallet' => 7500,
            'full_pallets' => 3,
            'peaks_count' => 0,
            'peak_1' => 0,
        ]);
        $receipt = GoodsReceipt::factory()->create(['client_id' => $client->id]);
        $receiptLine = GoodsReceiptLine::factory()->create([
            'goods_receipt_id' => $receipt->id,
            'item_id' => $item->id,
            'location_id' => $location->id,
        ]);
        DB::table('inventory_movements')->insert([
            'uuid' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'idempotency_key' => 'test-location-purge-'.$location->id,
            'client_id' => $client->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $stock->id,
            'movement_type' => 'test',
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'from_location_id' => $location->id,
            'to_location_id' => $location->id,
            'units_delta' => 0,
            'effective_at' => now(),
            'recorded_at' => now(),
            'created_at' => now(),
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->post(route('locations.purge'), [
                'scope' => 'warehouse',
                'warehouse_id' => $warehouse->id,
                'confirmation' => 'ELIMINAR UBICACIONES 38',
            ])
            ->assertRedirect(route('locations.index', ['warehouse_id' => $warehouse->id, 'status' => 'all']));

        $this->assertDatabaseHas('locations', ['id' => $location->id, 'catalog_version' => 0]);
        $this->assertDatabaseHas('stock_pallets', [
            'id' => $stock->id,
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $location->id,
            'lot' => 'LOT-KEEP',
            'quantity_units' => 22500,
            'units_per_pallet' => 7500,
            'full_pallets' => 3,
            'peaks_count' => 0,
        ]);
        $this->assertSame($location->id, $item->fresh()->default_location_id);
        $this->assertSame($location->id, $receiptLine->fresh()->location_id);
        $this->assertDatabaseHas('inventory_movements', [
            'stock_pallet_id' => $stock->id,
            'location_id' => $location->id,
            'from_location_id' => $location->id,
            'to_location_id' => $location->id,
        ]);
    }

    public function test_legacy_single_delete_requires_review_before_removing_empty_location(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'DEL-01',
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->delete(route('locations.destroy', $location))
            ->assertRedirect(route('locations.index', ['warehouse_id' => $warehouse->id, 'search' => $location->code, 'status' => 'all']));

        $this->assertDatabaseHas('locations', [
            'id' => $location->id,
            'catalog_version' => 0,
        ]);
    }

    public function test_legacy_single_delete_requires_review_before_moving_stock(): void
    {
        $this->seedBaseData();
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->create([
            'client_id' => $client->id,
        ]);
        $location = Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'KEEP-01',
        ]);
        $item = Item::factory()->create([
            'client_id' => $client->id,
        ]);
        StockPallet::factory()->create([
            'client_id' => $client->id,
            'item_id' => $item->id,
            'location_id' => $location->id,
        ]);

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN))
            ->delete(route('locations.destroy', $location))
            ->assertRedirect(route('locations.index', ['warehouse_id' => $warehouse->id, 'search' => $location->code, 'status' => 'all']));

        $this->assertDatabaseHas('locations', [
            'id' => $location->id,
        ]);
    }

    public function test_non_superadmin_cannot_delete_locations(): void
    {
        $this->seedBaseData();
        $location = Location::factory()->create();

        $this->actingAs($this->makeUserWithRole(Role::ADMINISTRACION))
            ->delete(route('locations.destroy', $location))
            ->assertForbidden();

        $this->assertDatabaseHas('locations', [
            'id' => $location->id,
        ]);
    }

    public function test_root_can_toggle_filtered_locations_across_pages_without_touching_exclusions_or_another_nave(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['active' => true]);
        $excluded = Location::factory()->for($warehouse)->create(['code' => 'FILTRO-00', 'aisle' => '10', 'rack' => 'R1', 'zone' => 'Z1', 'active' => true]);
        $matching = collect(range(1, 23))->map(fn (int $number) => Location::factory()->for($warehouse)->create([
            'code' => 'FILTRO-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
            'aisle' => '10', 'rack' => 'R1', 'zone' => 'Z1', 'active' => true,
        ]));
        $otherRack = Location::factory()->for($warehouse)->create(['code' => 'FILTRO-R2', 'aisle' => '10', 'rack' => 'R2', 'zone' => 'Z1']);
        $foreign = Location::factory()->create(['code' => 'FILTRO-01', 'aisle' => '10', 'rack' => 'R1', 'zone' => 'Z1']);
        $filters = ['warehouse_id' => $warehouse->id, 'search' => 'FILTRO', 'aisle' => '10', 'rack' => 'R1', 'zone' => 'Z1', 'status' => 'all'];

        $this->withoutVite()->actingAs($this->makeUserWithRole(Role::SUPERADMIN));
        $this->get(route('locations.index', [...$filters, 'page' => 2]))->assertOk()
            ->assertSee($matching->last()->code)->assertDontSee($otherRack->code)->assertSee('Seleccionar todo el filtro');
        $selection = ['action' => 'deactivate', 'all' => true, 'excluded' => [$excluded->id], 'filters' => $filters];
        $preview = $this->postJson(route('locations.selection.preview'), $selection)->assertOk()
            ->assertJsonPath('locations', 23)->assertJsonPath('warehouses.0.id', $warehouse->id);

        $this->assertSame(23, Location::query()->whereKey($matching->pluck('id'))->where('active', true)->count());
        $this->postJson(route('locations.selection.apply'), $selection)->assertUnprocessable();
        $this->postJson(route('locations.selection.apply'), $selection + ['token' => $preview->json('token')])->assertOk();
        $this->assertSame(23, Location::query()->whereKey($matching->pluck('id'))->where('active', false)->count());
        $this->assertTrue($excluded->fresh()->active);
        $this->assertTrue($otherRack->fresh()->active);
        $this->assertTrue($foreign->fresh()->active);

        $activation = ['action' => 'activate', 'all' => true, 'excluded' => [$excluded->id], 'filters' => $filters];
        $token = $this->postJson(route('locations.selection.preview'), $activation)->assertOk()->json('token');
        $this->postJson(route('locations.selection.apply'), $activation + ['token' => $token])->assertOk();
        $this->assertSame(23, Location::query()->whereKey($matching->pluck('id'))->where('active', true)->count());
    }

    public function test_catalog_rejects_mixed_naves_foreign_exclusions_and_unscoped_filtered_writes(): void
    {
        $this->seedBaseData();
        [$site, $other, $third] = Warehouse::factory()->count(3)->create(['active' => true])->all();
        $locations = collect([$site, $other, $third])->map(fn (Warehouse $warehouse) => Location::factory()->for($warehouse)
            ->create(['code' => 'N23-CALLE-1', 'active' => true]));
        [$local, $foreign, $thirdLocation] = $locations->all();
        $before = $locations->map(fn (Location $location): array => $location->fresh()->getRawOriginal())->all();

        $this->withoutVite()->actingAs($this->makeUserWithRole(Role::SUPERADMIN));
        $preview = route('locations.selection.preview');
        $apply = route('locations.selection.apply');
        $filters = ['warehouse_id' => $site->id, 'search' => 'N23-CALLE-1'];
        $this->postJson($preview, ['action' => 'deactivate', 'all' => true, 'filters' => ['search' => 'N23-CALLE-1']])
            ->assertUnprocessable();
        $this->postJson($preview, ['action' => 'retire', 'all' => false, 'ids' => [$local->id, $foreign->id]])
            ->assertUnprocessable();
        $this->postJson($preview, ['action' => 'deactivate', 'all' => false, 'ids' => [$local->id, $foreign->id], 'filters' => $filters])
            ->assertUnprocessable()->assertJsonValidationErrors('links');
        $this->postJson($preview, ['action' => 'deactivate', 'all' => true, 'excluded' => [$thirdLocation->id], 'filters' => $filters])
            ->assertUnprocessable()->assertJsonValidationErrors('links');

        $selection = ['action' => 'deactivate', 'all' => false, 'ids' => [$local->id], 'filters' => $filters];
        $token = $this->postJson($preview, $selection)->assertOk()->assertJsonPath('warehouses.0.id', $site->id)->json('token');
        $this->postJson($apply, array_replace($selection, ['ids' => [$foreign->id], 'token' => $token]))
            ->assertUnprocessable()->assertJsonValidationErrors('links');
        $this->postJson($apply, array_replace($selection, [
            'ids' => [$foreign->id], 'filters' => ['warehouse_id' => $other->id], 'token' => $token,
        ]))->assertConflict();
        $this->assertSame($before, $locations->map(fn (Location $location): array => $location->fresh()->getRawOriginal())->all());

        $this->postJson($apply, $selection + ['token' => $token])->assertOk();
        $this->assertFalse($local->fresh()->active);
        $this->assertSame($before[1], $foreign->fresh()->getRawOriginal());
        $this->assertSame($before[2], $thirdLocation->fresh()->getRawOriginal());
    }

    public function test_bulk_retirement_requires_fresh_stock_confirmation_and_preserves_rows_and_nave(): void
    {
        $this->seedBaseData();
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        [$occupied, $empty] = Location::factory()->count(2)->for($warehouse)->create(['active' => true])->all();
        $item = Item::factory()->for($client)->create(['sku' => 'RETIRADA-004']);
        $stock = StockPallet::factory()->for($client)->for($item)->for($occupied, 'location')->create([
            'quantity_units' => 25, 'units_per_pallet' => 25, 'full_pallets' => 1, 'peaks_count' => 0, 'lot' => 'LOTE-004',
        ]);
        $request = ['action' => 'retire', 'all' => false, 'ids' => [$occupied->id, $empty->id], 'filters' => ['warehouse_id' => $warehouse->id, 'status' => 'all']];

        $this->actingAs($this->makeUserWithRole(Role::SUPERADMIN));
        $token = $this->postJson(route('locations.selection.preview'), $request)->assertOk()
            ->assertJsonPath('locations', 2)->assertJsonPath('occupied', 1)->assertJsonPath('batches', 1)
            ->assertJsonPath('merchandise.0.sku', $item->sku)->json('token');
        $this->postJson(route('locations.selection.apply'), $request + ['token' => $token])->assertUnprocessable();
        $this->assertSame($occupied->id, $stock->fresh()->location_id);
        $this->assertFalse($empty->fresh()->retired());

        $stock->update(['lot' => 'LOTE-CORREGIDO']);
        $this->postJson(route('locations.selection.apply'), $request + ['token' => $token, 'confirm_stock' => true])->assertConflict();
        $this->assertSame($occupied->id, $stock->fresh()->location_id);
        $token = $this->postJson(route('locations.selection.preview'), $request)->assertOk()->json('token');
        $this->postJson(route('locations.selection.apply'), $request + ['token' => $token, 'confirm_stock' => true])->assertOk();
        $this->assertTrue($occupied->fresh()->retired());
        $this->assertTrue($empty->fresh()->retired());
        $this->assertNull($stock->fresh()->location_id);
        $this->assertSame($warehouse->id, $stock->fresh()->unlocated_warehouse_id);
        $this->assertSame('LOTE-CORREGIDO', $stock->fresh()->lot);

        $this->postJson(route('locations.selection.apply'), $request + ['token' => $token, 'confirm_stock' => true])->assertConflict();
        $this->assertSame(25, $stock->fresh()->quantity_units);
    }

    public function test_plan_revision_invalidates_catalog_confirmation_and_prevents_legacy_creation(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['active' => true]);
        $physical = Location::factory()->for($warehouse)->create(['active' => true]);
        $root = $this->makeUserWithRole(Role::SUPERADMIN);
        $selection = ['action' => 'retire', 'all' => false, 'ids' => [$physical->id]];

        $this->actingAs($root);
        $preview = $this->postJson(route('locations.selection.preview'), $selection)->assertOk()->json('token');
        WarehousePlanRevision::query()->create([
            'warehouse_id' => $warehouse->id, 'scenario' => WarehouseDesigner::DRAFT, 'version' => 1,
            'created_by' => $root->id, 'geometry' => ['document' => []],
        ]);
        $this->postJson(route('locations.selection.apply'), $selection + ['token' => $preview])->assertConflict();
        $this->post(route('locations.store'), ['warehouse_id' => $warehouse->id, 'code' => 'VIA-ANTIGUA'])
            ->assertSessionHasErrors('warehouse_id');
        $this->post(route('locations.range.store'), ['warehouse_id' => $warehouse->id, 'type' => 'calle', 'from' => 1, 'to' => 2])
            ->assertSessionHasErrors('warehouse_id');
        $this->assertFalse($physical->fresh()->retired());
        $this->assertDatabaseCount('locations', 1);
    }

    public function test_virtual_warehouse_entries_are_generated_for_each_site_and_never_actionable(): void
    {
        $this->seedBaseData();
        $one = Warehouse::factory()->create(['name' => 'Nave 004 A']);
        $two = Warehouse::factory()->create(['name' => 'Nave 004 B']);
        $location = Location::factory()->for($one)->create(['active' => true]);

        $this->withoutVite()->actingAs($this->makeUserWithRole(Role::SUPERADMIN));
        $this->get(route('locations.index', ['status' => 'virtual']))->assertOk()
            ->assertViewHas('virtualWarehouses', fn ($warehouses) => $warehouses->modelKeys() === [$one->id, $two->id])
            ->assertDontSee('data-select-location', false)->assertDontSee($location->code);
        $this->postJson(route('locations.selection.preview'), ['action' => 'retire', 'all' => true, 'filters' => ['status' => 'virtual']])
            ->assertUnprocessable();
        $this->postJson(route('locations.selection.preview'), ['action' => 'deactivate', 'all' => false, 'ids' => [-$one->id]])
            ->assertUnprocessable();
        $this->assertTrue($location->fresh()->active);
    }

    public function test_management_uses_exact_unscoped_superadmin_and_preserves_operational_lookup(): void
    {
        $this->seedBaseData();
        $warehouse = Warehouse::factory()->create(['active' => true]);
        $location = Location::factory()->for($warehouse)->create(['active' => true]);
        $elevated = $this->makeUserWithRole(Role::ADMINISTRACION);
        $elevated->role->update(['level' => 99]);

        $this->withoutVite();
        foreach ([$elevated, $this->makeUserWithRole(Role::ALMACEN), $this->makeUserWithRole(Role::CLIENTE)] as $actor) {
            $this->actingAs($actor)->get(route('locations.index'))->assertForbidden();
            $this->get(route('warehouses.index'))->assertForbidden();
            $this->get(route('warehouse-designer.show', $warehouse))->assertForbidden();
            $this->postJson(route('locations.selection.preview'), ['action' => 'retire', 'all' => false, 'ids' => [$location->id]])->assertForbidden();
            $this->assertNotContains('locations', array_column(WmsNavigation::allVisibleModulesForUser($actor), 'key'));
        }

        $this->actingAs($elevated)->get(route('stock.index', ['location_id' => $location->id]))->assertOk();
    }

    private function seedBaseData(): void
    {
        $this->seed([
            RoleSeeder::class,
            ClientSeeder::class,
        ]);
    }

    private function makeUserWithRole(string $roleSlug): User
    {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'role_id' => $role->id,
        ]);
    }
}
