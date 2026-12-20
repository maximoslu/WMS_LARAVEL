<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\StockReservations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class PickingExceptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true]);
    }

    public function test_bandeja_reads_open_shortages_and_incidents_with_native_links_and_no_writes(): void
    {
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'orders' => $orders, 'first' => $location] = PickingWaveFixture::make();
        $run = app(GuidedPicking::class)->create($admin, $orders[0]->id, $scope['warehouse_id'], $operator->id, (string) Str::uuid());
        $task = $run->task;
        $step = $task->steps()->firstOrFail();
        $session = hash('sha256', 'laboratorio-excepciones');
        $commands = app(TaskCommands::class);
        $payload = fn () => ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
        $assignment = $commands->acquire($operator, $task->id, $payload(), $session)['assignment']['id'];
        $command = fn (string $action, array $fields = []) => $commands->execute($operator, $task->id,
            $fields + $payload() + ['action' => $action, 'assignment_id' => $assignment], $session, $action === 'confirm_step' ? static fn () => [] : null);
        $command('start');
        $command('start_step', ['step_id' => $step->id]);
        $command('confirm_step', ['step_id' => $step->id, 'observations' => [
            'location' => $location->code, 'quantity_units' => 0, 'shortage' => 'Faltante ficticio <aislado>',
        ]]);
        $command('incident', ['reason' => 'Terminal interrumpida']);
        $this->assertSame(OperationalTask::INCIDENT, $task->fresh()->status);
        $shortage = DB::table('guided_picking_shortages')->sole();
        $snapshot = $this->operationalSnapshot();
        $key = $scope['client_id'].':'.$scope['warehouse_id'];
        $url = route('picking.exceptions.index', ['scope' => $key]);

        $this->actingAs($admin)->get(route('picking.index', ['scope' => $key]))
            ->assertOk()->assertSee($url);
        $this->get($url)->assertOk()
            ->assertSee('Faltante por conciliar')->assertSee('Faltante ficticio <aislado>')->assertDontSee('<aislado>', false)
            ->assertSee($shortage->reference)->assertSee('Terminal interrumpida')
            ->assertSee(route('merchandise-requests.show', $orders[0]))
            ->assertSee(route('shift-board.assignment', ['task' => $task->id]))
            ->assertSee(route('stock.inventory.index', $scope))
            ->assertSee(route('picking.index', ['scope' => $key, 'stage' => 'incident']));
        $this->get($url.'&kind=shortage')->assertOk()->assertSee($shortage->reference)->assertDontSee('Terminal interrumpida');
        $this->get($url.'&kind=blocked')->assertOk()->assertDontSee($shortage->reference)->assertSee('Terminal interrumpida');
        $this->get(route('shift-board.assignment', ['task' => $task->id]))->assertOk();
        $this->assertSame($snapshot, $this->operationalSnapshot());

        DB::table('guided_picking_shortages')->where('id', $shortage->id)->update(['reconciled_at' => now()]);
        $this->get($url.'&kind=shortage')->assertOk()->assertDontSee($shortage->reference)->assertSee('No hay excepciones pendientes');

        $interrupted = app(GuidedPicking::class)->create($admin, $orders[1]->id, $scope['warehouse_id'], $operator->id, (string) Str::uuid())->task;
        $this->assertSame('physical', $interrupted->steps()->firstOrFail()->kind);
        $payload = fn () => ['operation_key' => (string) Str::uuid(), 'version' => $interrupted->fresh()->version];
        $assignment = $commands->acquire($operator, $interrupted->id, $payload(), $session)['assignment']['id'];
        $commands->execute($operator, $interrupted->id, $payload() + ['action' => 'start', 'assignment_id' => $assignment], $session);
        $commands->execute($operator, $interrupted->id, $payload() + [
            'action' => 'start_step', 'assignment_id' => $assignment, 'step_id' => $interrupted->steps()->firstOrFail()->id,
        ], $session);
        $link = route('shift-board.assignment', ['task' => $interrupted->id]);
        $this->get($url.'&kind=blocked')->assertOk()->assertDontSee($link);
        $this->travel(20)->minutes();
        $this->get($url.'&kind=blocked')->assertOk()->assertSee($link)->assertSee('Comprobación física pendiente')
            ->assertSee('Conciliar el paso físico antes de reanudar');
    }

    public function test_receipt_rejection_remains_a_pending_link_until_a_persisted_origin_conflict_exists(): void
    {
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'EX-PAL', 'description' => 'Palé ficticio', 'active' => true,
            'merchandise_management_mode' => 'pallets', 'units_per_pallet' => 2, 'catalog' => ['shelf_life' => ['serial' => 'optional']]]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'sku' => $item->sku, 'line_type' => 'pallet',
            'requested_units' => 2, 'requested_pallets' => 1, 'units_per_pallet' => 2]);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $order->id);
        $first = $this->receive($item, $location, $admin, ['A-1', 'A-2']);
        $second = $this->receive($item, $location, $admin, ['B-1', 'B-2']);
        $this->assertSame($first->stock_pallet_id, $second->stock_pallet_id);
        $batch = StockPallet::findOrFail($first->stock_pallet_id);
        $mixed = app(LogisticUnits::class)->issue($batch, 0, ['A-1', 'B-1'], (string) Str::uuid(), $admin);
        $key = $client->id.':'.$warehouse->id;
        $url = route('picking.exceptions.index', ['scope' => $key]);

        $snapshot = $this->operationalSnapshot();
        $this->actingAs($admin)->postJson(route('picking.processes.crossdock.link', $order), [
            'line_id' => $line->id, 'movement_id' => $first->id, 'pallet_code' => $mixed->code,
            'quantity_units' => 2, 'operation_key' => (string) Str::uuid(),
        ])->assertUnprocessable();
        $this->get($url)->assertOk()->assertSee('Entrada pendiente de vincular')->assertDontSee($mixed->code);
        $this->get($url.'&kind=origin')->assertOk()->assertSee('No hay excepciones pendientes');
        $this->assertSame($snapshot, $this->operationalSnapshot());

        // Historical link predating cross-docking's serial-origin checks.
        $hold = app(StockReservations::class)->revise($order, $line->id, $batch->id, 2, (string) Str::uuid(), $admin,
            logisticUnitId: $mixed->id, serials: ['A-1', 'B-1']);
        DB::table('cross_dock_links')->insert([
            'merchandise_request_line_id' => $line->id, 'receipt_movement_id' => $first->id, 'stock_reservation_id' => $hold->id,
            'quantity_units' => 2, 'created_by' => $admin->id, 'created_at' => now(), 'operation_key' => (string) Str::uuid(),
        ]);
        $snapshot = $this->operationalSnapshot();
        $this->get($url.'&kind=origin')->assertOk()->assertSee($mixed->code)->assertSee('Cotejar la matrícula y su recepción')
            ->assertSee(route('picking.index', ['scope' => $key, 'stage' => 'processes']));
        $this->get($url.'&kind=receipt')->assertOk()->assertSee('No hay excepciones pendientes');
        $this->assertSame($snapshot, $this->operationalSnapshot());
    }

    public function test_scope_role_and_tenant_filters_do_not_reveal_orders_or_warehouses_elsewhere(): void
    {
        ['admin' => $admin, 'operator' => $operator, 'client' => $client, 'warehouse' => $warehouse, 'orders' => $orders] = PickingWaveFixture::make();
        ['admin' => $otherAdmin, 'client' => $otherClient, 'warehouse' => $otherWarehouse, 'orders' => $otherOrders] = PickingWaveFixture::make();
        $elsewhere = Warehouse::factory()->for($client)->create(['name' => 'Nave fuera de ámbito', 'code' => 'LAB-OM004-OTRA']);
        OperationalTaskScope::query()->create(['user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $elsewhere->id, 'enabled' => true]);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $orders[0]->id);
        $processes->assign($admin, $processes->publish($admin, $client->id, $elsewhere->id, 'crossdock', []), $orders[1]->id);
        $processes->assign($otherAdmin, $processes->publish($otherAdmin, $otherClient->id, $otherWarehouse->id, 'crossdock', []), $otherOrders[0]->id);
        $key = $client->id.':'.$warehouse->id;
        $elseKey = $client->id.':'.$elsewhere->id;
        $otherKey = $otherClient->id.':'.$otherWarehouse->id;

        $this->actingAs($admin)->get(route('picking.exceptions.index', ['scope' => $key]))
            ->assertOk()->assertSee($orders[0]->referenceCode())->assertDontSee($orders[1]->referenceCode())->assertDontSee($otherOrders[0]->referenceCode());
        $this->get(route('picking.exceptions.index', ['scope' => $elseKey]))
            ->assertOk()->assertSee($orders[1]->referenceCode())->assertDontSee($orders[0]->referenceCode());
        $this->get(route('picking.exceptions.index', ['scope' => $client->id.':'.$otherWarehouse->id]))->assertNotFound();
        $this->get(route('picking.exceptions.index', ['scope' => $otherKey]))->assertNotFound();
        $this->getJson(route('picking.exceptions.index', ['scope' => $key, 'kind' => 'no-valido']))->assertUnprocessable();
        OperationalTaskScope::query()->where('user_id', $admin->id)->where('warehouse_id', $elsewhere->id)->update(['enabled' => false]);
        $this->get(route('picking.exceptions.index', ['scope' => $elseKey]))->assertNotFound();
        $this->get(route('picking.exceptions.index', ['scope' => $key]))->assertOk()->assertDontSee($elsewhere->name);
        $this->actingAs($operator)->get(route('picking.exceptions.index', ['scope' => $key]))->assertForbidden();
    }

    public function test_pagination_keeps_the_scope_and_filter(): void
    {
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'stock' => $stock] = PickingWaveFixture::make();
        $processes = app(OrderProcesses::class);
        $version = $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []);
        $orders = MerchandiseRequest::factory()->for($client)->count(27)->create();
        foreach ($orders as $order) {
            $order->lines()->create(['item_id' => $stock[0]->item_id, 'line_type' => 'unit',
                'requested_units' => 1, 'requested_pallets' => 0, 'units_per_pallet' => 0]);
            $processes->assign($admin, $version, $order->id);
        }
        $filters = ['scope' => $client->id.':'.$warehouse->id, 'kind' => 'receipt'];
        $url = route('picking.exceptions.index', $filters + ['page' => 2]);
        $this->actingAs($admin)->get(route('picking.exceptions.index', $filters))
            ->assertOk()->assertSee($url)->assertDontSee($orders->first()->referenceCode());
        $this->get($url)->assertOk()->assertSee($orders->first()->referenceCode())->assertDontSee($orders->last()->referenceCode());
    }

    private function operationalSnapshot(): array
    {
        return collect(['inventory_movements', 'stock_pallets', 'stock_reservations', 'cross_dock_links', 'guided_picking_shortages',
            'operational_tasks', 'operational_task_events', 'merchandise_requests'])
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    private function receive(Item $item, Location $location, User $admin, array $serials): InventoryMovement
    {
        $receipt = GoodsReceipt::factory()->for($item->client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED, 'received_at' => today()]);
        $receipt->lines()->create(['item_id' => $item->id, 'location_id' => $location->id, 'sku' => $item->sku, 'description' => $item->description,
            'lot' => 'MISMO-LOTE', 'quantity_units' => 2, 'units_per_pallet' => 2, 'pallet_count' => 1, 'serial_numbers' => $serials]);
        DB::transaction(function () use ($receipt, $admin): void {
            app(GoodsReceiptStockApplicationService::class)->apply($receipt, $admin, (string) Str::uuid());
            $receipt->update(['stock_applied_at' => now(), 'stock_applied_by' => $admin->id]);
        });

        return InventoryMovement::query()->where('source_id', $receipt->id)->where('movement_type', InventoryMovement::RECEIPT)->sole();
    }
}
