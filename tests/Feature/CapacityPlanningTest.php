<?php

namespace Tests\Feature;

use App\Models\CapacityScenario;
use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\CapacityPlanning\ObservedOperations;
use App\Services\CapacityPlanning\WarehouseCapacity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CapacityPlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_prospect_compares_warehouses_and_preserves_every_operational_record(): void
    {
        $actor = $this->user(Role::SUPERADMIN);
        $tall = Warehouse::factory()->create(['active' => true, 'client_id' => null, 'name' => 'Alta ficticia']);
        $low = Warehouse::factory()->create(['active' => true, 'client_id' => null, 'name' => 'Baja ficticia']);
        $a = $this->location($tall, 240);
        $b = $this->location($tall, 30, ['use' => $this->fact('blocked')]);
        $this->location($low, 240, [
            'dimensions' => $this->fact(['length_mm' => 1300, 'width_mm' => 1000, 'height_mm' => 1000, 'orientation' => 'upright']),
        ]);
        $uncertain = $this->location($low, 50);
        StockPallet::factory()->for($uncertain)->create(['quantity_units' => 15]);
        $candidate = $this->payload([$tall->id, $low->id]);
        $before = [
            'stock' => StockPallet::query()->get()->toArray(),
            'locations' => Location::query()->get()->toArray(),
            'limits' => LocationCapacitySetting::query()->get()->toArray(),
        ];

        $this->withoutVite()->actingAs($actor)->get(route('capacity-planning.index'))
            ->assertOk()
            ->assertSee('Planificación logística')
            ->assertSee('data-navigation-section="management"', false)
            ->assertSee(route('capacity-planning.index'), false);
        $this->post(route('capacity-planning.store'), $candidate)->assertSessionHasNoErrors();
        $scenario = CapacityScenario::query()->sole();
        [$fits, $fails] = $scenario->projection;
        $this->assertSame(240, $fits['available']);
        $this->assertSame(250, $fits['peak_places']);
        $this->assertEquals(240, $fits['peak_footprint_m2']);
        $this->assertSame(10, $fits['peak_unplaced']);
        $this->assertSame('2026-12-22', $fits['first_saturation']);
        $this->assertSame('conditional', $fits['locations'][$a->id]['reason']);
        $this->assertSame('blocked', $fits['locations'][$b->id]['reason']);
        $this->assertSame(0, $fails['available']);
        $this->assertSame('unidentified', $fails['locations'][$uncertain->id]['reason']);
        $this->assertSame('handling_only', $fits['days'][0]['work']['basis']);
        $this->get(route('capacity-planning.show', $scenario))->assertOk()->assertSee('Comparar encaje por nave');

        $this->assertSame($before['stock'], StockPallet::query()->get()->toArray());
        $this->assertSame($before['locations'], Location::query()->get()->toArray());
        $this->assertSame($before['limits'], LocationCapacitySetting::query()->get()->toArray());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('warehouse_plan_revisions', 0);
    }

    public function test_layout_versions_are_isolated_and_unit_lots_each_round_up(): void
    {
        $actor = $this->user(Role::SUPERADMIN);
        $warehouse = Warehouse::factory()->create(['active' => true, 'client_id' => null]);
        $a = $this->location($warehouse, 2);
        $this->location($warehouse, 2);
        $plan = WarehousePlanRevision::query()->create([
            'warehouse_id' => $warehouse->id, 'scenario' => 'Cerrar un pasillo', 'version' => 1, 'created_by' => $actor->id,
            'geometry' => ['width' => 8000, 'depth' => 5000, 'height' => 4500, 'source' => 'Supuesto ficticio', 'features' => [
                ['type' => 'slot', 'label' => $a->code, 'location_id' => $a->id, 'x' => 1000, 'y' => 1000, 'z' => 0,
                    'width' => 2000, 'depth' => 1200, 'height' => 1600],
            ]],
        ]);
        $body = $this->payload([$warehouse->id]) + ['layouts' => [$warehouse->id => $plan->id]];
        $this->actingAs($actor)->post(route('capacity-planning.store'), array_replace($body, [
            'mode' => 'units', 'initial' => 201, 'lots' => 3, 'days' => 1, 'receipts' => 0, 'shipments' => 0,
        ]))->assertSessionHasNoErrors();
        $scenario = CapacityScenario::query()->sole();
        $site = $scenario->projection[0];

        $this->assertSame(3, $site['initial_places']);
        $this->assertSame(2, $site['available']);
        $this->assertSame(2, $site['peak_unplaced']);
        $this->assertSame('Cerrar un pasillo', $site['plan']['scenario']);
        $this->post(route('capacity-planning.store'), array_replace($body, [
            'mode' => 'units', 'initial' => 201, 'lots' => 3, 'days' => 1, 'receipts' => 0, 'shipments' => 0, 'mix_lots' => true,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, CapacityScenario::query()->latest('id')->firstOrFail()->projection[0]['peak_unplaced']);
        $this->assertDatabaseCount('warehouse_plan_revisions', 1);
    }

    public function test_route_time_requires_a_reference_and_applies_only_to_the_measured_site(): void
    {
        $a = Warehouse::factory()->create(['active' => true, 'client_id' => null]);
        $b = Warehouse::factory()->create(['active' => true, 'client_id' => null]);
        $this->actingAs($this->user(Role::SUPERADMIN));
        $body = $this->payload([$a->id, $b->id]);
        $this->postJson(route('capacity-planning.store'), $body + ['routes' => [$a->id => ['metres' => 120]]])
            ->assertUnprocessable()->assertJsonValidationErrors('routes.'.$a->id.'.reference');
        $this->post(route('capacity-planning.store'), $body + ['routes' => [$a->id => ['metres' => 120, 'reference' => 'Medición ficticia A']]])
            ->assertSessionHasNoErrors();
        [$measured, $unmeasured] = CapacityScenario::query()->sole()->projection;
        $this->assertSame('declared_route', $measured['days'][0]['work']['basis']);
        $this->assertSame('handling_only', $unmeasured['days'][0]['work']['basis']);
        $this->assertEquals(60, $measured['days'][0]['work']['minutes'] - $unmeasured['days'][0]['work']['minutes']);
    }

    public function test_operational_permissions_and_persisted_scenarios_are_scoped(): void
    {
        $customer = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->create(['active' => true, 'client_id' => null]);
        $dedicated = Warehouse::factory()->for($customer)->create(['active' => true]);
        $admin = $this->user(Role::ADMINISTRACION);
        $this->actingAs($admin)->postJson(route('capacity-planning.store'), $this->payload([$warehouse->id]))
            ->assertNotFound();
        $this->postJson(route('capacity-planning.store'), $this->payload([$dedicated->id]))
            ->assertNotFound();
        OperationalTaskScope::query()->create([
            'user_id' => $admin->id, 'client_id' => $customer->id, 'warehouse_id' => $dedicated->id, 'enabled' => true,
        ]);
        $this->post(route('capacity-planning.store'), $this->payload([$dedicated->id]))->assertSessionHasNoErrors();
        $scenario = CapacityScenario::query()->sole();
        $this->actingAs($this->user(Role::SUPERADMIN))->getJson(route('capacity-planning.show', $scenario))->assertNotFound();
        $this->actingAs($this->user(Role::CLIENTE, $customer))->getJson(route('capacity-planning.index'))->assertForbidden();
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->actingAs($admin)->getJson(route('capacity-planning.show', $scenario))->assertNotFound();
    }

    public function test_registered_item_supplies_mode_and_equivalence(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $item = Item::factory()->for($client)->create([
            'active' => true, 'merchandise_management_mode' => 'units', 'units_per_pallet' => 27,
            'catalog' => ['length_mm' => 250, 'height_mm' => 300],
        ]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $this->location($warehouse, 250);
        $actor = $this->user(Role::SUPERADMIN);
        $input = $this->payload([$warehouse->id]) + ['client_id' => $client->id, 'item_id' => $item->id];
        $this->actingAs($actor)->getJson(route('capacity-planning.items', [$client, 'sku' => $item->sku]))
            ->assertOk()->assertJsonPath('items.0.mode', 'units')->assertJsonPath('items.0.units_per_pallet', 27);
        $this->postJson(route('capacity-planning.store'), $input)
            ->assertUnprocessable()->assertJsonValidationErrors('mode');
        $this->post(route('capacity-planning.store'), array_replace($input, ['mode' => 'units']))
            ->assertSessionHasNoErrors();

        $profile = CapacityScenario::query()->sole()->assumptions;
        $this->assertSame(27, $profile['units_per_pallet']);
        $this->assertSame('wms_item', $profile['equivalence_source']);
        $this->assertSame($item->sku, $profile['item_sku']);
        $this->assertSame(1, $profile['logistics_profile']['schema_version']);
        $this->assertSame(250, $profile['logistics_profile']['article_measurements']['length_mm']);
        $this->assertSame(1200, $profile['length_mm']);
        $this->assertSame(64, strlen($profile['logistics_profile']['version']));
    }

    public function test_history_uses_exact_non_reversed_days(): void
    {
        $client = Client::factory()->create();
        $site = Warehouse::factory()->create();
        $madridStart = today('Europe/Madrid')->subDays(10);
        $start = $madridStart->copy()->utc();
        $create = function (string $type, int $quantity, int $offset, ?int $reversal = null) use ($client, $site, $start) {
            $id = Str::uuid();

            return InventoryMovement::query()->create([
                'uuid' => $id, 'correlation_id' => $id, 'idempotency_key' => $id,
                'client_id' => $client->id, 'warehouse_id' => $site->id, 'movement_type' => $type, 'source' => 'live',
                'full_pallets_delta' => $quantity, 'warehouse_pallets_delta' => $quantity, 'units_delta' => $quantity * 12,
                'effective_at' => $start->copy()->addDays($offset), 'recorded_at' => now(), 'reversal_of_id' => $reversal,
            ]);
        };
        for ($offset = 0; $offset < 6; $offset++) {
            $inbound = $create(InventoryMovement::RECEIPT, 8, $offset);
            $create(InventoryMovement::DISPATCH, -3, $offset);
            if ($offset === 5) {
                $create(InventoryMovement::REVERSAL, -8, $offset, $inbound->id);
            } elseif ($offset === 0) {
                $create(InventoryMovement::REVERSAL, -8, 15, $inbound->id);
            }
        }

        $actor = $this->user(Role::SUPERADMIN);
        $service = DispatchTransportService::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $site->id, 'mode' => 'own', 'service' => 'Ensayo',
            'zone' => 'Ficticia', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '10:00', 'working_days' => [1], 'holidays' => [],
        ]);
        $cutoff = $start->copy()->addHours(10);
        $manifest = DispatchManifest::query()->create([
            'transport_service_id' => $service->id, 'client_id' => $client->id, 'warehouse_id' => $site->id,
            'departure_date' => $madridStart, 'cutoff_at' => $cutoff, 'vehicle_type' => 'van',
            'vehicle_plate' => 'FIC', 'created_by' => $actor->id,
        ]);
        foreach ([-30, 30] as $minutes) {
            $dispatch = GoodsDispatch::factory()->for($client)->create(['sent_at' => $cutoff->copy()->addMinutes($minutes)]);
            $manifest->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'assigned_by' => $actor->id, 'previous_transport' => []]);
        }

        $observed = app(ObservedOperations::class)->compare($site, [
            'client_id' => $client->id, 'mode' => 'pallets', 'receipts' => 10, 'shipments' => 2,
        ]);
        $this->assertSame('observed', $observed['state']);
        $this->assertSame(5, $observed['days']);
        $this->assertSame(2, $observed['shipments_with_cutoff']);
        $this->assertSame(1, $observed['shipments_after_cutoff']);
        $this->assertSame($madridStart->toDateString(), $observed['samples'][0]['date']);
        $this->assertSame(2.0, $observed['mae_receipts']);
        $this->assertSame(1.0, $observed['mae_shipments']);
        $this->assertSame('prospect', app(ObservedOperations::class)->compare($site, [])['state']);
    }

    public function test_calibration_template_and_csv_compare_the_immutable_scenario_without_operational_writes(): void
    {
        $actor = $this->user(Role::SUPERADMIN);
        $site = Warehouse::factory()->create();
        $other = Warehouse::factory()->create();
        $this->withoutVite()->actingAs($actor);
        $starts = today('Europe/Madrid')->addDay()->toDateString();
        $this->post(route('capacity-planning.store'), ['days' => 5, 'starts_on' => $starts] + $this->payload([$site->id]))
            ->assertRedirect();
        $scenario = CapacityScenario::query()->sole();
        $before = $scenario->getAttributes();
        $siteId = $site->id;
        $template = $this->get(route('capacity-planning.calibration.template', [$scenario, $site]));
        $template->assertOk()->assertDownload("calibracion-$scenario->id-$siteId.csv");
        $header = explode("\n", $template->streamedContent())[0];
        $this->assertSame('escenario;nave;fecha;plazas_cierre;plazas_pendientes_al_corte;referencia', $header);
        $csvRows = array_map(fn (array $day): string => implode(';', [
            $scenario->id, $siteId, $day['date'], $day['closing_places'] + 2, $day['work']['late_at_cut'] + 1, 'Parte ficticio',
        ]), $scenario->projection[0]['days']);
        $path = route('capacity-planning.calibration.compare', [$scenario, $site]);
        $upload = fn (array $rows) => UploadedFile::fake()->createWithContent('jornadas.csv', implode("\n", [$header, ...$rows]));

        $this->post($path, ['sample' => $upload($csvRows), 'source' => 'synthetic'])
            ->assertOk()->assertSee('Muestra sintética')->assertSee('2,00')->assertSee('1,00')
            ->assertViewHas('report', fn ($report) => $report['prospective'] === ['days' => 5, 'mae_closing' => 2.0, 'mae_late' => 1.0]
                && $report['retrospective']['days'] === 0);
        $this->post($path, ['sample' => $upload([$csvRows[0]]), 'source' => 'synthetic'])
            ->assertOk()->assertViewHas('report', fn ($report) => $report['prospective']['mae_closing'] === null);
        $this->post($path, ['sample' => $upload([$csvRows[0], $csvRows[0]]), 'source' => 'synthetic'])
            ->assertSessionHasErrors('sample');
        $this->post($path, ['sample' => $upload(["$scenario->id;$other->id;$starts;0;0;Ficha"]), 'source' => 'synthetic'])
            ->assertSessionHasErrors('sample');
        $this->post($path, ['sample' => $upload($csvRows), 'source' => 'observed'])
            ->assertSessionHasErrors('sample');
        $this->post(route('capacity-planning.calibration.compare', [$scenario, $other]), ['sample' => $upload($csvRows), 'source' => 'synthetic'])
            ->assertNotFound();
        $this->actingAs($this->user(Role::SUPERADMIN))->get(route('capacity-planning.calibration.template', [$scenario, $site]))
            ->assertNotFound();
        $this->assertSame($before, $scenario->fresh()->getAttributes());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
    }

    public function test_calibration_keeps_prospective_and_retrospective_evidence_separate(): void
    {
        $site = Warehouse::factory()->create();
        $this->withoutVite()->actingAs($this->user(Role::SUPERADMIN));
        $this->post(route('capacity-planning.store'), [
            'days' => 6, 'starts_on' => today('Europe/Madrid')->subDays(2)->toDateString(),
        ] + $this->payload([$site->id]))->assertRedirect();
        $scenario = CapacityScenario::query()->sole();
        $rows = ['escenario;nave;fecha;plazas_cierre;plazas_pendientes_al_corte;referencia'];
        foreach ($scenario->projection[0]['days'] as $day) {
            $rows[] = implode(';', [$scenario->id, $site->id, $day['date'], 0, 0, 'Referencia ficticia']);
        }

        $this->post(route('capacity-planning.calibration.compare', [$scenario, $site]), [
            'sample' => UploadedFile::fake()->createWithContent('jornadas.csv', implode("\n", $rows)),
            'source' => 'synthetic',
        ])->assertOk()->assertViewHas('report', fn ($report) => $report['prospective'] === ['days' => 3, 'mae_closing' => null, 'mae_late' => null]
            && $report['retrospective'] === ['days' => 3, 'mae_closing' => null, 'mae_late' => null]);
    }

    public function test_snapshot_distinguishes_accreditation_from_unknown_occupation(): void
    {
        $warehouse = Warehouse::factory()->create();
        $known = $this->location($warehouse, 10);
        $unknown = $this->location($warehouse, 10);
        StockPallet::factory()->for($unknown)->create(['quantity_units' => 40]);
        $snapshot = app(WarehouseCapacity::class)->snapshot($warehouse);

        $this->assertSame($warehouse->id, $snapshot['warehouse_id']);
        $this->assertSame(2, $snapshot['coverage']['locations_with_accredited_places']);
        $this->assertSame(1, $snapshot['coverage']['locations_with_identified_occupation']);
        $this->assertSame(0, $snapshot['locations'][$known->id]['logistic_units']);
        $this->assertNull($snapshot['locations'][$unknown->id]['logistic_units']);
        $this->assertSame(40, $snapshot['locations'][$unknown->id]['product_units']);
    }

    private function user(string $slug, ?Client $client = null): User
    {
        $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $slug, 'level' => Role::defaultLevelFor($slug)]);

        return User::factory()->withRole($role)->create(['client_id' => $client?->id]);
    }

    private function fact(mixed $value): array
    {
        return ['status' => 'accredited', 'value' => $value];
    }

    private function location(Warehouse $site, int $places, array $overrides = []): Location
    {
        $where = Location::factory()->for($site)->create(['zone' => 'Reserva', 'active' => true]);
        LocationCapacitySetting::query()->create(['location_id' => $where->id, 'version' => 1, 'facts' => array_replace([
            'use' => $this->fact('available'), 'type' => $this->fact('rack'),
            'dimensions' => $this->fact(['length_mm' => 1300, 'width_mm' => 1000, 'height_mm' => 1600, 'orientation' => 'upright']),
            'families' => $this->fact(['*']), 'logistic_units' => $this->fact($places),
            'product_units' => ['status' => 'not_applicable'], 'weight_g' => ['status' => 'not_applicable'],
            'volume_cm3' => ['status' => 'not_applicable'],
        ], $overrides)]);

        return $where;
    }

    private function payload(array $warehouses): array
    {
        return [
            'name' => 'Prospecto ficticio', 'mode' => 'pallets', 'units_per_pallet' => 120, 'lots' => 1,
            'length_mm' => 1200, 'width_mm' => 800, 'height_mm' => 1400, 'orientation' => 'upright',
            'location_type' => 'rack', 'allow_future_scope' => true,
            'initial' => 200, 'receipts' => 20, 'shipments' => 10, 'starts_on' => '2026-12-19', 'days' => 4,
            'workers' => 2, 'equipment' => 1, 'shift_minutes' => 420, 'cutoff_minutes' => 360,
            'unload_minutes' => 6, 'pick_minutes' => 8, 'speed_m_min' => 60, 'warehouse_ids' => $warehouses,
        ];
    }
}
