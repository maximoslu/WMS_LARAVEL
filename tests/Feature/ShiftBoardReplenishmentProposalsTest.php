<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\OperationalTask;
use App\Models\PickingReplenishment;
use App\Models\PickingReplenishmentRule;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PickingWaveFixture;
use Tests\Support\PutawayFixture;
use Tests\TestCase;

final class ShiftBoardReplenishmentProposalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
    }

    public function test_proposal_matches_planner_and_disappears_when_an_open_instruction_exists(): void
    {
        ['admin' => $admin, 'scope' => $scope, 'first' => $origin, 'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        PutawayFixture::capacity($destination, 30);
        $rule = $this->rule($scope, $stock[0], $origin, $destination);
        $other = StockPallet::factory()->for($stock[0]->item)->for($origin)->create([
            'lot' => 'FEFO-PRIMERO', 'quantity_units' => 6, 'units_per_pallet' => 0, 'full_pallets' => 0,
            'peaks_count' => 0, 'peak_1' => 0, 'warehouse_pallets' => null, 'received_at' => today()->subDay(),
            'shelf_life' => ['expiry' => today()->addDays(2)->toDateString()],
        ]);
        $url = route('shift-board.proposals', ['type' => 'reposicion']);
        $link = route('picking.index', ['scope' => implode(':', $scope), 'stage' => 'replenishment', 'replenishment_rule' => $rule->id]);
        $tables = ['picking_replenishments', 'operational_tasks', 'stock_pallets', 'stock_reservations', 'inventory_movements', 'audit_logs'];
        $snapshot = fn () => collect($tables)->mapWithKeys(fn (string $table) => [$table => DB::table($table)->orderBy('id')->get()->toArray()])->toJson();
        $before = $snapshot();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee($stock[0]->item->sku.' · Regla #'.$rule->id)
            ->assertSee($origin->code)->assertSee($destination->code)->assertSee('6 unidades propuestas')
            ->assertSee('FEFO-PRIMERO')->assertSee($link);
        $this->get($link)->assertOk()->assertSee('Calcular reposición');
        $this->assertSame($before, $snapshot());

        $this->post(route('picking.replenishment.plan', $rule), ['operation_key' => (string) Str::uuid()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $instruction = PickingReplenishment::query()->sole();
        $this->assertSame($other->id, $instruction->stock_pallet_id);
        $this->assertSame(6, $instruction->quantity_units);
        $this->get($url)->assertOk()->assertSee('No hay propuestas pendientes en este ámbito.');
        $this->get($link)->assertOk()->assertSee('Reposición '.$instruction->id);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('operational_tasks', 0);
    }

    public function test_capacity_route_and_batches_must_remain_eligible(): void
    {
        ['admin' => $admin, 'scope' => $scope, 'first' => $origin, 'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        $source = $stock[0];
        $rule = $this->rule($scope, $source, $origin, $destination);
        $url = route('shift-board.proposals', ['type' => 'reposicion']);
        $label = $source->item->sku.' · Regla #'.$rule->id;

        $this->actingAs($admin)->get($url)->assertOk()->assertDontSee($label);
        PutawayFixture::capacity($destination, 10);
        $this->get($url)->assertOk()->assertDontSee($label);
        PutawayFixture::capacity($destination, 30);
        $this->get($url)->assertOk()->assertSee('13 unidades propuestas');

        PutawayFixture::capacity($origin, 40, 'quarantine');
        $this->get($url)->assertOk()->assertDontSee($label);
        LocationCapacitySetting::query()->whereKey($origin->id)->delete();
        $source->update(['status' => StockPallet::STATUS_BLOCKED]);
        $this->get($url)->assertOk()->assertDontSee($label);
        $source->update(['status' => StockPallet::STATUS_AVAILABLE, 'quantity_units' => 13]);
        $this->get($url)->assertOk()->assertDontSee($label);
        $source->update(['quantity_units' => 14]);
        $this->get($url)->assertOk()->assertSee('1 unidad propuesta');
        $origin->update(['active' => false]);
        $this->get($url)->assertOk()->assertDontSee($label);
        $this->assertDatabaseCount('picking_replenishments', 0);
    }

    public function test_an_existing_pilot_task_for_the_same_item_and_destination_suppresses_the_proposal(): void
    {
        ['admin' => $admin, 'scope' => $scope, 'first' => $origin, 'next' => $waiting,
            'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        PutawayFixture::capacity($destination, 30);
        $rule = $this->rule($scope, $stock[0], $origin, $destination);
        $url = route('shift-board.proposals', ['type' => 'reposicion']);
        $label = $stock[0]->item->sku.' · Regla #'.$rule->id;
        $this->actingAs($admin)->get($url)->assertOk()->assertSee($label);

        $ledger = app(InventoryMovementService::class);
        $receipt = $ledger->record($ledger->snapshot(null), $ledger->snapshot($stock[1]), InventoryMovement::RECEIPT,
            'fixture-pilot-replenishment', (string) Str::uuid(), user: $admin);
        $unit = LogisticUnit::query()->create([
            'client_id' => $stock[1]->client_id, 'stock_pallet_id' => $stock[1]->id,
            'code' => 'WMS-00000000000000000001', 'status' => LogisticUnit::ACTIVE, 'kind' => 'full',
            'contents' => ['pieces' => [['quantity' => 1]]],
            'operation_key' => (string) Str::uuid(), 'operation_fingerprint' => hash('sha256', 'fixture-pilot-replenishment'),
        ]);
        $task = OperationalTask::query()->create($scope + [
            'created_by' => $admin->id, 'kind' => 'reposicion', 'source_type' => 'putaway', 'source_id' => $receipt->id,
            'occurrence' => 'reponer-fixture', 'creation_key' => (string) Str::uuid(), 'priority' => 3,
            'status' => OperationalTask::PAUSED, 'version' => 1,
        ]);
        DB::table('stock_putaways')->insert([
            'operational_task_id' => $task->id, 'receipt_movement_id' => $receipt->id,
            'logistic_unit_id' => $unit->id, 'pending_replenishment_unit_id' => $unit->id,
            'origin_location_id' => $waiting->id, 'replenishment_destination_id' => $destination->id,
        ]);

        $this->get($url)->assertOk()->assertDontSee($label);
        $task->update(['status' => OperationalTask::CLOSED]);
        $this->get($url)->assertOk()->assertSee($label);
        $this->assertDatabaseCount('picking_replenishments', 0);
    }

    public function test_scopes_apply_before_assessing_or_linking_a_rule(): void
    {
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'first' => $origin, 'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        PutawayFixture::capacity($destination, 30);
        $first = $this->rule($scope, $stock[0], $origin, $destination);
        $external = Client::factory()->create(['stock_reservations_enabled_at' => now()]);
        $externalWarehouse = Warehouse::factory()->for($external)->create(['code' => 'RPN-B', 'name' => 'Nave B reservada']);
        $externalOrigin = Location::factory()->for($externalWarehouse)->create(['code' => 'RPN-B1']);
        $externalDestination = Location::factory()->for($externalWarehouse)->create(['code' => 'RPN-B2']);
        $externalItem = Item::factory()->for($external)->create([
            'sku' => 'REPOSICION-OTRO-TITULAR', 'merchandise_management_mode' => 'units', 'units_per_pallet' => 0,
        ]);
        $batch = StockPallet::factory()->for($externalItem)->for($externalOrigin)->create([
            'units_per_pallet' => 0, 'full_pallets' => 0, 'peaks_count' => 0, 'peak_1' => 0, 'warehouse_pallets' => null, 'quantity_units' => 10,
        ]);
        PutawayFixture::capacity($externalDestination, 30);
        $second = $this->rule(['client_id' => $external->id, 'warehouse_id' => $externalWarehouse->id], $batch, $externalOrigin, $externalDestination);
        $url = route('shift-board.proposals', ['type' => 'reposicion']);
        $externalUrl = route('picking.index', ['scope' => $external->id.':'.$externalWarehouse->id,
            'stage' => 'replenishment', 'replenishment_rule' => $second->id]);

        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Regla #'.$first->id)->assertDontSee('Regla #'.$second->id)
            ->assertDontSee('Nave B reservada');
        $this->get($externalUrl)->assertNotFound();
        $this->get(route('picking.index', ['scope' => implode(':', $scope), 'stage' => 'replenishment', 'replenishment_rule' => $second->id]))
            ->assertNotFound();
        $this->actingAs($operator)->get($url)->assertForbidden();
        $direction = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        $this->actingAs($direction)->get($url)->assertOk()->assertSee('Regla #'.$first->id)->assertSee('Regla #'.$second->id)
            ->assertSee('Nave B reservada');
        $this->get(route('shift-board.proposals', ['type' => 'reposicion', 'warehouse_id' => $externalWarehouse->id, 'client_id' => $external->id]))
            ->assertOk()->assertSee('Regla #'.$second->id)->assertDontSee('Regla #'.$first->id);
        $this->get($externalUrl)->assertOk()->assertSee('REPOSICION-OTRO-TITULAR');

        // A reservation with the wrong holder cannot inflate demand in the authorized route.
        StockReservation::query()->where('stock_pallet_id', $stock[0]->id)->update(['client_id' => $external->id]);
        $this->get($url)->assertOk()->assertDontSee('13 unidades propuestas')->assertSee('4 unidades propuestas');
        $second->update(['picking_location_id' => $destination->id]);
        $this->get($url)->assertOk()->assertDontSee('Nave B reservada');
        $this->get($externalUrl)->assertNotFound();
        config(['wms.picking_replenishment_laboratory' => false]);
        $this->get(route('shift-board.proposals'))->assertOk()->assertDontSee('Reposición necesaria');
        $this->get($externalUrl)->assertNotFound();
    }

    private function rule(array $scope, StockPallet $batch, Location $origin, Location $destination): PickingReplenishmentRule
    {
        return PickingReplenishmentRule::query()->create($scope + [
            'item_id' => $batch->item_id, 'reserve_location_id' => $origin->id, 'picking_location_id' => $destination->id,
            'minimum_units' => 4, 'maximum_units' => 20,
        ]);
    }
}
