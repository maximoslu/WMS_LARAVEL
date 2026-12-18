<?php

namespace Tests\Feature;

use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\PdaDevice;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\PackingStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class CrossDockingReceiptsTest extends TestCase
{
    use RefreshDatabase;

    public static function partialReceipts(): array
    {
        return [
            'partidas separadas' => ['DOCK-B', 100, 60, 45],
            'misma partida' => ['DOCK-A', 100, 60, 45],
            'dos entradas exactas de tres' => ['DOCK-A', 6, 3, 3],
        ];
    }

    #[DataProvider('partialReceipts')]
    public function test_two_partial_receipts_cover_the_same_line_without_reserving_another_orders_share(string $secondLot, int $requested, int $firstUnits, int $secondUnits): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'DOCK-MULTI', 'description' => 'Ensayo tránsito', 'active' => true,
            'merchandise_management_mode' => 'units', 'units_per_pallet' => 1]);
        $processes = app(OrderProcesses::class);
        $version = $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $otherOrder = MerchandiseRequest::factory()->for($client)->create();
        $remaining = $requested - $firstUnits;
        foreach ([$order, $otherOrder] as $pending) {
            $processes->assign($admin, $version, $pending->id);
            $pending->lines()->create(['item_id' => $item->id, 'sku' => $item->sku, 'line_type' => 'unit',
                'requested_units' => $pending->is($order) ? $requested : 15, 'requested_pallets' => 0, 'units_per_pallet' => 0]);
        }
        $this->actingAs($admin)->postJson(route('dispatches.requests.generate', $order))->assertUnprocessable();
        $first = $this->receive($item, $location, $admin, 'DOCK-A', $firstUnits);
        $line = $order->lines()->sole();
        $link = route('picking.processes.crossdock.link', $order);
        $payload = ['line_id' => $line->id, 'movement_id' => $first->id, 'quantity_units' => $firstUnits, 'operation_key' => (string) Str::uuid()];
        $this->actingAs($admin)->post($link, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($link, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($link, array_replace($payload, ['quantity_units' => $firstUnits - 1]))->assertConflict();
        $this->get(route('picking.index', ['scope' => $client->id.':'.$warehouse->id, 'stage' => 'processes']))
            ->assertOk()->assertSee($remaining.' uds. pendientes de entrada');
        $this->postJson(route('picking.processes.crossdock.link', $otherOrder), [
            'line_id' => $otherOrder->lines()->sole()->id, 'movement_id' => $first->id,
            'quantity_units' => 1, 'operation_key' => (string) Str::uuid(),
        ])->assertUnprocessable();
        $second = $this->receive($item, $location, $admin, $secondLot, $secondUnits);
        $this->assertSame($secondLot === 'DOCK-A', $first->stock_pallet_id === $second->stock_pallet_id);
        $this->postJson($link, ['quantity_units' => $remaining + 1, 'movement_id' => $second->id, 'operation_key' => (string) Str::uuid()] + $payload)
            ->assertUnprocessable();
        $this->post($link, ['quantity_units' => $remaining, 'movement_id' => $second->id, 'operation_key' => (string) Str::uuid()] + $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $release = route('picking.processes.crossdock.release', $order);
        $command = ['operator_id' => $operator->id, 'operation_key' => (string) Str::uuid()];
        $this->postJson($release, $command)->assertConflict();
        $this->post(route('packing.configure', $warehouse), ['enabled' => true])->assertSessionHasNoErrors();
        $this->post($release, $command)->assertRedirect()->assertSessionHasNoErrors();
        $run = GuidedPickingRun::query()->where('merchandise_request_id', $order->id)->sole();
        $this->assertEqualsCanonicalizing([$firstUnits, $remaining], $run->lines()->pluck('planned_units')->all());
        $this->assertEqualsCanonicalizing(['DOCK-A', $secondLot], $run->lines->map(fn ($line) => $line->plan['lot'])->all());
        $this->assertSame($requested, (int) StockReservation::query()->where('merchandise_request_line_id', $line->id)->active()->sum('remaining_units'));
        $this->assertSame($firstUnits + $secondUnits, (int) StockPallet::query()->where('item_id', $item->id)->sum('quantity_units'));
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_two_identified_pallets_ship_in_separate_batches_with_pending_receipt_units(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true, 'deca.dispatch.enabled' => false]);
        ['admin' => $admin, 'operator' => $operator, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'DOCK-PAL', 'description' => 'Palé de tránsito', 'active' => true,
            'merchandise_management_mode' => 'pallets', 'units_per_pallet' => 10, 'catalog' => ['shelf_life' => ['serial' => 'optional']]]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'sku' => $item->sku, 'line_type' => 'pallet',
            'requested_units' => 20, 'requested_pallets' => 2, 'units_per_pallet' => 10]);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $order->id);
        $this->actingAs($admin)->post(route('packing.configure', $warehouse), ['enabled' => true])->assertSessionHasNoErrors();
        $transport = DispatchTransportService::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'mode' => 'subcontracted', 'carrier_name' => 'Agencia ficticia',
            'carrier_tax_id' => 'LAB-ID', 'service' => 'Regional', 'zone' => 'Muelle', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00',
            'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $reader = PdaDevice::query()->create(['label' => 'PDA ficticia', 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'registered_by' => $admin->id, 'device_hash' => hash('sha256', Str::random(40))]);
        $runs = [];
        foreach (['PAL-A', 'PAL-B'] as $index => $lot) {
            $serials = $index === 0 ? [] : array_map(fn ($unit) => 'SER-'.$unit, range(1, 10));
            $entry = $this->receive($item, $location, $admin, $lot, 10, 10, $serials);
            $stock = StockPallet::query()->findOrFail($entry->stock_pallet_id);
            $pallet = app(LogisticUnits::class)->issue($stock, 0, $serials, (string) Str::uuid(), $admin);
            $url = route('picking.processes.crossdock.link', $order);
            $body = ['line_id' => $line->id, 'movement_id' => $entry->id, 'quantity_units' => 10, 'pallet_code' => $pallet->code,
                'operation_key' => (string) Str::uuid()];
            $this->actingAs($admin)->postJson($url, ['quantity_units' => 5] + $body)->assertUnprocessable();
            foreach (range(1, 2) as $attempt) {
                $response = $this->postJson($url, $body);
                $this->assertSame(302, $response->status(), "Vínculo $lot, intento $attempt: ".$response->getContent());
            }
            $release = route('picking.processes.crossdock.release', $order);
            $taskKey = (string) Str::uuid();
            $response = $this->postJson($release, ['operator_id' => $operator->id, 'operation_key' => $taskKey]);
            $this->assertSame(302, $response->status(), 'Preparación '.$lot.': '.$response->getContent());
            $run = GuidedPickingRun::query()->where('preparation_uuid', $taskKey)->sole();
            $runs[] = $run;
            $this->confirmPallet($run, $operator, $location, $lot, $item->sku, $pallet->code, $serials);
            $this->assertEqualsCanonicalizing($serials, $run->fresh()->handoff['allocations'][0]['serials']);
            $this->assertSame($index === 0 ? [$line->id => 10] : [], $run->fresh()->handoff['pending']);
            $this->assertDatabaseCount('guided_picking_shortages', 0);
            $this->assertSame(10, $stock->fresh()->quantity_units);

            $job = DB::table('packing_jobs')->where('preparation_key', $taskKey)->sole();
            app(PackingStation::class)->add($operator, $job->id, ['packaging' => 'pallet', 'weight_g' => 1200, 'width_mm' => 200,
                'length_mm' => 400, 'height_mm' => 180], [$line->id => 10], (string) Str::uuid(), null);
            foreach (['confirm', 'handoff'] as $action) {
                $this->actingAs($operator)->post(route('packing.advance', $job->id), ['action' => $action])
                    ->assertRedirect()->assertSessionHasNoErrors();
            }
            $dispatch = GoodsDispatch::query()->findOrFail($run->fresh()->goods_dispatch_id);
            $manifest = DispatchManifest::query()->create([
                'transport_service_id' => $transport->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
                'departure_date' => '2026-12-28', 'cutoff_at' => $transport->cutoffFor('2026-12-28'),
                'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB-P'.$index, 'created_by' => $admin->id,
            ]);
            $workflow = app(DispatchManifestWorkflow::class);
            $workflow->assign($manifest, $dispatch->id, $admin, '1.200');
            $workflow->scan($manifest, $manifest->units()->sole()->code, $operator, $reader);
            $workflow->sign($manifest, 'Entrega ficticia', $operator);
            $departure = app(GoodsDispatchWorkflowService::class);
            $departure->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $admin, completionMode: 'leave_pending');
            $departure->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $admin, completionMode: 'leave_pending');
            $this->assertSame($index === 0 ? MerchandiseRequest::STATUS_PARTIALLY_FULFILLED : MerchandiseRequest::STATUS_SENT, $order->fresh()->status);
            $this->assertSame(0, $stock->fresh()->quantity_units);
            $this->assertDatabaseHas('inventory_movements', ['movement_type' => InventoryMovement::DISPATCH,
                'stock_pallet_id' => $stock->id, 'units_delta' => -10, 'lot' => $lot]);
        }

        $this->assertSame($runs[0]->id, $runs[1]->continued_from_id);
        $this->assertDatabaseCount('cross_dock_links', 2);
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertSame(0, (int) StockReservation::query()->where('merchandise_request_line_id', $line->id)->sum('remaining_units'));
    }

    private function confirmPallet(GuidedPickingRun $run, User $operator, Location $location, string $lot, string $sku, string $code, array $serials): void
    {
        $task = $run->task;
        $commands = app(TaskCommands::class);
        $session = hash('sha256', 'pda-ficticia-pales-transito');
        $payload = fn (array $body = []) => $body + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
        $assignment = $commands->acquire($operator, $task->id, $payload(), $session)['assignment']['id'];
        $command = fn (string $action, array $fields = []) => $commands->execute($operator, $task->id,
            $payload(['action' => $action, 'assignment_id' => $assignment] + $fields), $session,
            $action === 'confirm_step' ? static fn () => [] : null);
        $command('start');
        $step = $task->steps()->sole();
        $command('start_step', ['step_id' => $step->id]);
        $command('confirm_step', ['step_id' => $step->id, 'observations' => [
            'quantity_units' => 10, 'location' => $location->code, 'article' => $sku, 'lot' => $lot, 'logistic_unit' => $code,
            'serials' => $serials,
        ]]);
        $command('close');
    }

    private function receive(Item $item, Location $location, User $admin, string $lot, int $quantity, int $size = 0, array $serials = []): InventoryMovement
    {
        $receipt = GoodsReceipt::factory()->for($item->client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED, 'received_at' => today()]);
        $receipt->lines()->create(['item_id' => $item->id, 'location_id' => $location->id, 'sku' => $item->sku,
            'description' => $item->description, 'lot' => $lot, 'quantity_units' => $quantity, 'units_per_pallet' => $size,
            'pallet_count' => $size > 0 ? intdiv($quantity, $size) : 0, 'pico_units' => 0, 'serial_numbers' => $serials]);
        DB::transaction(function () use ($receipt, $admin): void {
            app(GoodsReceiptStockApplicationService::class)->apply($receipt, $admin, (string) Str::uuid());
            $receipt->update(['stock_applied_at' => now(), 'stock_applied_by' => $admin->id]);
        });

        return InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)
            ->where('source_id', $receipt->id)->sole();
    }
}
