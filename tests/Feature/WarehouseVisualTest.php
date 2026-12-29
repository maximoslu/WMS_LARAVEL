<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WarehouseVisualTest extends TestCase
{
    use RefreshDatabase;

    public function test_geometry_rejects_foreign_slots_overlaps_and_out_of_bounds_measurements(): void
    {
        $warehouse = Warehouse::factory()->create();
        $a = Location::factory()->for($warehouse)->create();
        $b = Location::factory()->for($warehouse)->create();
        $foreign = Location::factory()->create();
        $this->actingAs($this->user(Role::SUPERADMIN));
        $route = route('warehouse-visual.store', $warehouse);

        $this->postJson($route, ['version' => 0, 'geometry' => $this->geometry([$this->slot($foreign)])])
            ->assertUnprocessable()->assertJsonValidationErrors('geometry.features.0');
        $this->postJson($route, ['version' => 0, 'geometry' => $this->geometry([$this->slot($a), $this->slot($b)])])
            ->assertUnprocessable()->assertJsonValidationErrors('geometry.features.1');
        $this->postJson($route, ['version' => 0, 'geometry' => $this->geometry([$this->slot($a), $this->slot($a, x: 2000)])])
            ->assertUnprocessable()->assertJsonValidationErrors('geometry.features.1');
        $this->postJson($route, ['version' => 0, 'geometry' => $this->geometry([$this->slot($a, x: 9500)])])
            ->assertUnprocessable()->assertJsonValidationErrors('geometry.features.0');

        $this->postJson($route, ['version' => 0, 'geometry' => $this->geometry([$this->slot($a), $this->slot($b, z: 1200)])])
            ->assertCreated()->assertJsonPath('version', 1);
    }

    public function test_selector_starts_with_a_mapped_warehouse_and_keeps_unmapped_sites_available(): void
    {
        $unmapped = Warehouse::factory()->create(['name' => 'Anexa']);
        $mapped = Warehouse::factory()->create(['name' => 'Central']);
        $this->withoutVite()->actingAs($this->user(Role::SUPERADMIN));
        $this->postJson(route('warehouse-visual.store', $mapped), ['version' => 0, 'geometry' => $this->geometry([])])->assertCreated();

        $this->get(route('warehouse-visual.index'))->assertOk()->assertSee('Plano de almacén')
            ->assertViewHas('warehouses', fn ($warehouses) => $warehouses->modelKeys() === [$mapped->id, $unmapped->id]);
    }

    public function test_import_preview_validates_the_plan_by_warehouse_and_does_not_save_it(): void
    {
        $warehouse = Warehouse::factory()->create(['code' => 'NAVE-DEMO', 'client_id' => null]);
        $foreign = Location::factory()->create(['code' => 'OTRA-NAVE']);
        $location = Location::factory()->for($warehouse)->create(['code' => 'DEMO-A-01']);
        $this->actingAs($this->user(Role::SUPERADMIN));
        $route = route('warehouse-visual.preview-import', $warehouse);
        $feature = $this->slot($location);
        unset($feature['location_id']);
        $feature['location_code'] = $location->code;
        $payload = ['warehouse_code' => $warehouse->code, 'unit' => 'mm', 'geometry' => $this->geometry([$feature])];

        $this->postJson($route, ['warehouse_code' => 'OTRA'] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('warehouse_code');
        $this->postJson($route, ['unit' => 'm'] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('unit');
        $this->postJson($route, ['geometry' => $this->geometry([['location_code' => $foreign->code] + $feature])] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('geometry.features.0.location_code');
        $this->postJson($route, ['geometry' => $this->geometry([['location_id' => $location->id] + $feature])] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('geometry.features.0');
        $this->postJson($route, ['geometry' => $this->geometry([['x' => 9500] + $feature])] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('geometry.features.0');

        $validated = $this->postJson($route, $payload)->assertOk()
            ->assertJsonPath('geometry.features.0.location_id', $location->id)->json('geometry');
        $this->assertDatabaseCount('warehouse_plan_revisions', 0);
        $this->postJson(route('warehouse-visual.store', $warehouse), ['version' => 0, 'scenario' => 'Ensayo OM-005', 'geometry' => $validated])
            ->assertCreated()->assertJsonPath('scenario', 'Ensayo OM-005');
        $this->getJson(route('warehouse-visual.map', $warehouse))->assertOk()->assertJsonPath('geometry', null);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);

        $user = $this->user(Role::ALMACEN);
        $this->actingAs($user)->postJson($route, $payload)->assertForbidden();
        $client = Client::factory()->create(['active' => true]);
        OperationalTaskScope::query()->create(['user_id' => $user->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);
        $this->actingAs($user)->postJson($route, $payload)->assertForbidden();
    }

    public function test_revision_conflict_and_scenarios_preserve_live_geometry(): void
    {
        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->for($warehouse)->create(['code' => 'A-01']);
        $this->actingAs($this->user(Role::SUPERADMIN));
        $map = route('warehouse-visual.map', $warehouse);
        $route = route('warehouse-visual.store', $warehouse);
        $first = $this->geometry([$this->slot($location)]);
        $next = $this->geometry([$this->slot($location, x: 3500)]);

        $this->getJson($map)->assertOk()->assertJsonPath('geometry', null);
        $this->postJson($route, ['version' => 0, 'geometry' => $first])->assertCreated();
        $this->postJson($route, ['version' => 0, 'geometry' => $next])->assertConflict();
        $this->postJson($route, ['version' => 1, 'geometry' => $next])->assertCreated();
        $this->postJson($route, ['version' => 0, 'geometry' => $first, 'scenario' => 'Estudio A'])->assertCreated();
        $this->getJson($map)->assertOk()->assertJsonPath('geometry.features.0.x', 3500)
            ->assertJsonPath('versions', [2, 1])->assertJsonPath('scenarios', ['Estudio A']);
        $this->getJson($map.'?version=1')->assertOk()->assertJsonPath('geometry.features.0.x', 0);
        $this->getJson($map.'?scenario=Estudio%20A')->assertOk()->assertJsonPath('geometry.features.0.x', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
    }

    public function test_visual_occupancy_uses_live_stock_reservations_labels_and_accredited_capacity(): void
    {
        $warehouse = Warehouse::factory()->create(['client_id' => null]);
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['sku' => 'FIC-42']);
        $item->forceFill(['inventory_abc' => 'A'])->save();
        $locations = collect(['free', 'occupied', 'reserved', 'blocked', 'quarantine'])->mapWithKeys(fn ($state) => [
            $state => Location::factory()->for($warehouse)->create(['code' => 'FIC-'.strtoupper($state)]),
        ]);
        $batch = $this->stock($item, $locations['occupied'], ['quantity_units' => 120, 'lot' => 'FIC-LOTE', 'units_per_pallet' => 120]);
        $reserved = $this->stock($item, $locations['reserved'], ['quantity_units' => 80]);
        $this->stock($item, $locations['quarantine'], ['status' => StockPallet::STATUS_BLOCKED, 'blocked_reason' => ReceiptQuarantineCase::BATCH_MARKER.'1']);
        $this->stock($item, $locations['free'], ['quantity_units' => -5, 'units_per_pallet' => 0]);
        LocationCapacitySetting::query()->create(['location_id' => $batch->location_id, 'version' => 1, 'facts' => [
            'product_units' => ['status' => 'accredited', 'value' => 200],
            'use' => ['status' => 'accredited', 'value' => 'available'],
            'dimensions' => ['status' => 'accredited', 'value' => ['length_mm' => 1000, 'width_mm' => 900, 'height_mm' => 1300]],
        ]]);
        LocationCapacitySetting::query()->create(['location_id' => $locations['blocked']->id, 'version' => 1, 'facts' => [
            'use' => ['status' => 'accredited', 'value' => 'blocked'],
        ]]);
        $this->reserve($reserved, 20);
        $label = 'WMS-'.str_repeat('A', 20);
        LogisticUnit::query()->create(['client_id' => $client->id, 'stock_pallet_id' => $batch->id, 'code' => $label,
            'status' => LogisticUnit::ACTIVE, 'kind' => 'pallet', 'contents' => [
                'batch_id' => $batch->id, 'item_id' => $batch->item_id, 'sku' => $item->sku,
                'lot' => $batch->lot, 'shelf_life' => null, 'pieces' => [['slot' => 0, 'quantity' => 120, 'serials' => []]],
            ],
            'operation_key' => Str::uuid(), 'operation_fingerprint' => str_repeat('a', 64)]);

        $this->actingAs($this->user(Role::SUPERADMIN));
        $url = route('warehouse-visual.map', $warehouse);
        $response = $this->getJson($url.'?sku=fic-42&lot=fic-lote&label='.strtolower($label).'&abc=A')->assertOk();
        foreach ($locations as $state => $location) {
            $response->assertJsonPath('occupancy.'.$location->id.'.state', $state);
        }
        $response->assertJsonPath('occupancy.'.$locations['occupied']->id.'.occupation', 60)
            ->assertJsonPath('occupancy.'.$locations['occupied']->id.'.matches', true)
            ->assertJsonPath('occupancy.'.$locations['reserved']->id.'.matches', false)
            ->assertJsonPath('occupancy.'.$locations['reserved']->id.'.reserved', 20)
            ->assertJsonPath('occupancy.'.$locations['free']->id.'.units', 0);

        $this->getJson(route('warehouse-visual.detail', [$warehouse, $locations['occupied']]))
            ->assertOk()->assertJsonPath('batches.0.units', 120)->assertJsonPath('batches.0.labels.0', $label)
            ->assertJsonPath('batches.0.lot', 'FIC-LOTE')
            ->assertJsonPath('occupancy.units', 120)->assertJsonPath('occupancy.reserved', 0)
            ->assertJsonPath('stock_url', route('stock.index', ['location_id' => $locations['occupied']->id], false));
        $this->stock($item, $locations['occupied'], ['quantity_units' => 30, 'lot' => 'NUEVO-LOTE']);
        $this->getJson($url)->assertOk()->assertJsonPath('occupancy.'.$locations['occupied']->id.'.occupation', 75);
    }

    public function test_shared_warehouse_scope_hides_foreign_stock_and_configuration(): void
    {
        $allowed = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->create(['client_id' => null, 'active' => true]);
        $dedicated = Warehouse::factory()->for($other)->create(['active' => true]);
        $visible = Location::factory()->for($warehouse)->create();
        $hidden = Location::factory()->for($warehouse)->create();
        $foreign = Location::factory()->for($dedicated)->create();
        $this->stock(Item::factory()->for($allowed)->create(['sku' => 'VISIBLE-A']), $visible, ['pallet_code' => 'ETIQUETA-VISIBLE']);
        $this->stock(Item::factory()->for($other)->create(['sku' => 'PRIVADO-B']), $hidden, ['pallet_code' => 'ETIQUETA-AJENA']);
        $worker = $this->user(Role::ALMACEN);
        OperationalTaskScope::query()->create(['user_id' => $worker->id, 'client_id' => $allowed->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);

        $this->actingAs($worker)->getJson(route('warehouse-visual.map', $warehouse))
            ->assertOk()->assertJsonPath('can_configure', false)->assertJsonCount(1, 'clients')
            ->assertJsonPath('can_view_capacity', false)
            ->assertJsonPath('occupancy.'.$visible->id.'.state', 'occupied')
            ->assertJsonPath('occupancy.'.$hidden->id.'.state', 'unknown')->assertJsonMissing(['sku' => 'PRIVADO-B']);
        $this->getJson(route('warehouse-visual.map', ['warehouse' => $warehouse, 'label' => 'etiqueta-visible']))
            ->assertOk()->assertJsonPath('geometry', null)
            ->assertJsonPath('occupancy.'.$visible->id.'.matches', true)->assertJsonPath('occupancy.'.$hidden->id.'.matches', false);
        $this->getJson(route('warehouse-visual.map', ['warehouse' => $warehouse, 'label' => 'etiqueta-ajena']))
            ->assertOk()->assertJsonPath('occupancy.'.$visible->id.'.matches', false)->assertJsonPath('occupancy.'.$hidden->id.'.matches', false);
        $this->getJson(route('warehouse-visual.detail', [$warehouse, $hidden]))->assertOk()->assertJsonCount(0, 'batches')
            ->assertJsonPath('stock_url', null);
        $this->getJson(route('warehouse-visual.detail', [$warehouse, $foreign]))->assertNotFound();
        $this->getJson(route('warehouse-visual.map', $dedicated))->assertNotFound();
        $this->getJson(route('warehouse-visual.capacity', $warehouse))->assertForbidden();
        $this->getJson(route('warehouse-visual.capacity', $dedicated))->assertNotFound();
        $this->postJson(route('warehouse-visual.store', $warehouse), ['version' => 0, 'geometry' => $this->geometry([])])->assertForbidden();

        $this->actingAs($this->user(Role::CLIENTE, $other))->getJson(route('warehouse-visual.map', $warehouse))->assertForbidden();
    }

    public function test_live_capacity_for_dedicated_warehouse_respects_positive_stock_and_permissions(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create();
        $location = Location::factory()->for($warehouse)->create(['zone' => 'Norte', 'aisle' => '03']);
        $item = Item::factory()->for($client)->create();
        $worker = $this->user(Role::ALMACEN);
        OperationalTaskScope::query()->create(['user_id' => $worker->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);
        LocationCapacitySetting::query()->create(['location_id' => $location->id, 'version' => 3, 'facts' => [
            'product_units' => ['status' => 'accredited', 'value' => 50, 'source' => 'Medición ficticia'],
            'use' => ['status' => 'accredited', 'value' => 'available'],
            'logistic_units' => ['status' => 'not_applicable'],
            'weight_g' => ['status' => 'not_applicable'],
            'volume_cm3' => ['status' => 'not_applicable'],
            'dimensions' => ['status' => 'not_applicable'],
        ]]);
        $batch = $this->stock($item, $location, ['quantity_units' => 30]);
        $this->reserve($batch, 20);

        $route = route('warehouse-visual.capacity', $warehouse);
        $this->actingAs($worker)->getJson(route('warehouse-visual.map', $warehouse))->assertOk()->assertJsonPath('can_view_capacity', true);
        $this->getJson($route)->assertOk()
            ->assertJsonPath("locations.{$location->id}.metrics.product_units.total", 50)
            ->assertJsonPath("locations.{$location->id}.metrics.product_units.occupied", 30)
            ->assertJsonPath("locations.{$location->id}.metrics.product_units.available", 20)
            ->assertJsonPath("locations.{$location->id}.revision", 3);

        $foreignItem = Item::factory()->create();
        $this->stock($foreignItem, $location, ['quantity_units' => 7]);
        $this->getJson($route)->assertForbidden();
        $this->actingAs($this->user(Role::CLIENTE, $client))->getJson($route)->assertForbidden();
        $this->actingAs($this->user(Role::SUPERADMIN))->getJson($route)->assertOk()
            ->assertJsonPath("locations.{$location->id}.metrics.product_units.occupied", 37);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_replay_and_heat_use_ledger_events_and_only_confirmed_task_evidence(): void
    {
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $a = Location::factory()->for($warehouse)->create();
        $b = Location::factory()->for($warehouse)->create();
        $actor = $this->user(Role::SUPERADMIN);
        $this->actingAs($actor);
        $item = Item::factory()->for($client)->create(['sku' => 'FIC-42']);
        $item->forceFill(['inventory_abc' => 'A'])->save();
        $post = fn (array $fields) => InventoryMovement::query()->create(array_merge([
            'client_id' => $client->id, 'item_id' => $item->id, 'sku' => $item->sku,
            'uuid' => Str::uuid(), 'correlation_id' => Str::uuid(), 'idempotency_key' => Str::uuid(),
            'warehouse_id' => $warehouse->id, 'location_id' => $a->id, 'units_delta' => 120,
            'movement_type' => InventoryMovement::RECEIPT, 'effective_at' => '2026-12-18 07:00:00', 'recorded_at' => now(),
        ], $fields));
        $post([]);
        $transfer = $post(['movement_type' => InventoryMovement::TRANSFER, 'location_id' => $b->id,
            'from_location_id' => $a->id, 'to_location_id' => $b->id, 'units_delta' => 0, 'effective_at' => '2026-12-18 08:00:00']);
        $post(['source' => 'backfill']);
        $post(['effective_at' => '2026-12-17 07:00:00']);
        $task = OperationalTask::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'assignee_id' => $actor->id, 'created_by' => $actor->id,
            'kind' => 'putaway', 'source_type' => 'putaway', 'source_id' => 9, 'occurrence' => 'ficticio',
            'creation_key' => Str::uuid(), 'priority' => 1, 'status' => OperationalTask::CLOSED, 'version' => 3,
        ]);
        OperationalTaskStep::query()->create([
            'operational_task_id' => $task->id, 'position' => 1, 'kind' => 'physical', 'instruction' => 'Traslado de prueba',
            'required' => true, 'status' => OperationalTaskStep::CONFIRMED, 'confirmed_at' => '2026-12-18 08:01:00',
            'confirmed_by' => $actor->id, 'evidence_type' => 'inventory_movement', 'evidence_id' => $transfer->id,
        ]);

        $url = route('warehouse-visual.activity', [$warehouse, 'from' => '2026-12-18', 'until' => '2026-12-18']);
        $this->getJson($url.'&metric=events&abc=A')->assertOk()->assertJsonCount(2, 'events')
            ->assertJsonPath('heat.'.$a->id, 2)->assertJsonPath('heat.'.$b->id, 1)
            ->assertJsonPath('events.1.from', $a->id)->assertJsonPath('events.1.to', $b->id)
            ->assertJsonPath('tasks.0.location', $b->id);
        $this->getJson($url.'&metric=units')->assertOk()->assertJsonPath('heat.'.$a->id, 120)->assertJsonPath('heat.'.$b->id, 0);
        $this->getJson($url.'&abc=B')->assertOk()->assertJsonCount(0, 'events');
        $this->getJson(route('warehouse-visual.activity', [$warehouse, 'from' => '2026-07-18', 'until' => '2026-12-18']))
            ->assertUnprocessable();
    }

    private function user(string $slug, ?Client $client = null): User
    {
        $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $slug, 'level' => Role::defaultLevelFor($slug)]);

        return User::factory()->withRole($role)->create(['client_id' => $client?->id]);
    }

    private function slot(Location $location, int $x = 0, int $z = 0): array
    {
        return ['type' => 'slot', 'label' => $location->code, 'location_id' => $location->id,
            'x' => $x, 'y' => 0, 'z' => $z, 'width' => 1000, 'depth' => 1200, 'height' => 1200];
    }

    private function geometry(array $features): array
    {
        return ['width' => 10000, 'depth' => 10000, 'height' => 6000, 'source' => 'Plano ficticio de ensayo', 'features' => $features];
    }

    private function stock(Item $item, Location $location, array $data = []): StockPallet
    {
        return StockPallet::factory()->for($item)->for($location)->create(array_merge([
            'quantity_units' => 30, 'units_per_pallet' => 0, 'peak_1' => 0,
        ], $data));
    }

    private function reserve(StockPallet $batch, int $units): void
    {
        $order = MerchandiseRequest::factory()->create(['client_id' => $batch->client_id]);
        $line = $order->lines()->create([
            'item_id' => $batch->item_id, 'stock_pallet_id' => $batch->id, 'line_type' => 'unit',
            'lot' => $batch->lot, 'units_per_pallet' => 0, 'requested_units' => $units, 'requested_pallets' => 0,
        ]);
        $batch->reservations()->create(['client_id' => $batch->client_id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $line->id, 'remaining_units' => $units]);
    }
}
