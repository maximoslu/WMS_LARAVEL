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
use App\Models\StockReservationEvent;
use App\Models\User;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\CrossDocking;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\PackingStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

            $dispatch = $this->prepareDispatch($run->fresh(), $admin, $operator, $location, $line->id, 10, 'pallet');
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

    public function test_loose_serials_from_two_receipts_ship_with_their_own_reservations(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true, 'deca.dispatch.enabled' => false]);
        ['admin' => $admin, 'operator' => $operator, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'DOCK-SERIAL', 'description' => 'Series sueltas', 'active' => true,
            'merchandise_management_mode' => 'units', 'units_per_pallet' => 1, 'catalog' => ['shelf_life' => ['serial' => 'optional']]]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'sku' => $item->sku, 'line_type' => 'unit',
            'requested_units' => 5, 'requested_pallets' => 0, 'units_per_pallet' => 0]);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $order->id);
        $this->actingAs($admin)->post(route('packing.configure', $warehouse), ['enabled' => true])->assertSessionHasNoErrors();

        $first = $this->receive($item, $location, $admin, 'SER-LOT', 3, serials: ['A-1', 'A-2', 'A-3']);
        $second = $this->receive($item, $location, $admin, 'SER-LOT', 3, serials: ['B-1', 'B-2', 'B-3']);
        $this->assertSame($first->stock_pallet_id, $second->stock_pallet_id);
        $link = route('picking.processes.crossdock.link', $order);
        $serialsByReservation = [];
        foreach ([[$first, 2, ['A-1', 'A-2']], [$second, 3, ['B-1', 'B-2', 'B-3']]] as [$entry, $quantity, $serials]) {
            $payload = ['line_id' => $line->id, 'movement_id' => $entry->id, 'quantity_units' => $quantity, 'operation_key' => (string) Str::uuid()];
            $this->post($link, $payload)->assertRedirect()->assertSessionHasNoErrors();
            $this->post($link, $payload)->assertRedirect()->assertSessionHasNoErrors();
            $reservationId = DB::table('cross_dock_links')->where('receipt_movement_id', $entry->id)->sole()->stock_reservation_id;
            $this->assertSame($serials, StockReservation::findOrFail($reservationId)->serials);
            $serialsByReservation[$reservationId] = $serials;
        }
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->post(route('picking.processes.crossdock.release', $order), [
            'operator_id' => $operator->id, 'operation_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $run = GuidedPickingRun::query()->where('merchandise_request_id', $order->id)->sole();
        $observations = $run->lines()->orderBy('id')->get()->map(fn ($step) => [
            'quantity_units' => $step->planned_units, 'location' => $location->code, 'article' => $item->sku,
            'lot' => 'SER-LOT', 'serials' => $step->plan['serials'],
        ])->all();
        $this->assertEqualsCanonicalizing([['A-1', 'A-2'], ['B-1', 'B-2', 'B-3']], array_column($observations, 'serials'));
        $this->confirmPicking($run, $operator, $observations);
        $dispatch = $this->prepareDispatch($run->fresh(), $admin, $operator, $location, $line->id, 5);
        $this->assertSame(5, $dispatch->lines()->sole()->allocations()->sole()->loadedUnits());
        $this->assertEqualsCanonicalizing(array_keys($serialsByReservation), array_column($run->fresh()->handoff['allocations'], 'reservation_id'));
        $workflow = app(GoodsDispatchWorkflowService::class);
        $workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $admin, completionMode: 'leave_pending');
        $workflow->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $admin, completionMode: 'leave_pending');
        $this->assertSame(1, StockPallet::findOrFail($first->stock_pallet_id)->quantity_units);
        $this->assertSame(['A-3'], StockPallet::findOrFail($first->stock_pallet_id)->serialNumbers());
        $departure = InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole();
        $this->assertSame(-5, (int) $departure->units_delta);
        $this->assertEqualsCanonicalizing(['A-1', 'A-2', 'B-1', 'B-2', 'B-3'], array_column($departure->metadata['stock_serials'], 'number'));
        $consumption = StockReservationEvent::query()->where('goods_dispatch_id', $dispatch->id)->where('event', 'consumed')->get()
            ->keyBy('stock_reservation_id')->map(fn ($event) => $event->details['consumed_serials'])->all();
        $this->assertSame($serialsByReservation, $consumption);
        $this->assertSame(0, (int) StockReservation::query()->where('merchandise_request_line_id', $line->id)->sum('remaining_units'));
        $this->assertSame(MerchandiseRequest::STATUS_SENT, $order->fresh()->status);
    }

    #[DataProvider('peakFormats')]
    public function test_crossdock_ships_an_attributable_peak_and_preserves_its_slot(bool $labelled): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true, 'deca.dispatch.enabled' => false]);
        ['admin' => $admin, 'operator' => $operator, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'DOCK-PEAK', 'description' => 'Pico de tránsito', 'active' => true,
            'merchandise_management_mode' => 'pallets', 'units_per_pallet' => 10, 'catalog' => ['shelf_life' => ['serial' => 'optional']]]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'sku' => $item->sku, 'line_type' => 'peak',
            'requested_units' => 3, 'requested_pallets' => 0, 'units_per_pallet' => 0, 'requested_peaks' => 1, 'units_per_peak' => 3]);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $order->id);
        $this->actingAs($admin)->post(route('packing.configure', $warehouse), ['enabled' => true])->assertSessionHasNoErrors();
        $serials = $labelled ? ['P-1', 'P-2', 'P-3'] : [];
        $entry = $this->receive($item, $location, $admin, 'PEAK-LOT', 3, 10, $serials);
        $stock = StockPallet::findOrFail($entry->stock_pallet_id);
        $code = null;
        if ($labelled) {
            $other = $this->receive($item, $location, $admin, 'PEAK-LOT', 3, 10, ['Q-1', 'Q-2', 'Q-3']);
            $this->assertSame($stock->id, $other->stock_pallet_id);
            $code = app(LogisticUnits::class)->issue($stock, 1, $serials, (string) Str::uuid(), $admin)->code;
        }
        $this->get(route('picking.index', ['scope' => $client->id.':'.$warehouse->id, 'stage' => 'processes']))
            ->assertOk()->assertSee('name="pallet_code"', false);
        $link = route('picking.processes.crossdock.link', $order);
        $payload = ['line_id' => $line->id, 'movement_id' => $entry->id, 'quantity_units' => 3,
            'operation_key' => (string) Str::uuid(), 'pallet_code' => $code];
        $this->postJson($link, array_replace($payload, ['quantity_units' => 2]))->assertUnprocessable();
        if ($labelled) {
            $this->postJson($link, array_replace($payload, ['movement_id' => $other->id]))->assertUnprocessable();
            $this->postJson($link, array_replace($payload, ['pallet_code' => null]))->assertUnprocessable();
        }
        $this->assertDatabaseCount('cross_dock_links', 0);
        $this->assertDatabaseMissing('stock_reservations', ['merchandise_request_line_id' => $line->id]);
        $this->assertDatabaseCount('inventory_movements', $labelled ? 2 : 1);
        $this->post($link, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($link, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('picking.processes.crossdock.release', $order), [
            'operator_id' => $operator->id, 'operation_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $run = GuidedPickingRun::query()->where('merchandise_request_id', $order->id)->sole();
        $this->assertSame([1], $run->lines()->sole()->plan['peak_slots']);
        $this->confirmPicking($run, $operator, [[
            'quantity_units' => 3, 'location' => $location->code, 'article' => $item->sku, 'lot' => 'PEAK-LOT',
            'logistic_unit' => $code, 'serials' => $serials,
        ]]);
        $dispatch = $this->prepareDispatch($run->fresh(), $admin, $operator, $location, $line->id, 3);
        $allocation = $dispatch->lines()->sole()->allocations()->sole();
        $this->assertSame([1 => 3], $allocation->selectedPeakUnitsByIndex());
        if ($labelled) {
            $allocation->update(['selected_peaks' => [['index' => 2, 'units' => 3]]]);
            $this->assertThrows(fn () => app(CrossDocking::class)->guardDeparture($dispatch->fresh(), $warehouse->id),
                ValidationException::class, 'El albarán debe conservar');
            $allocation->update(['selected_peaks' => [['index' => 1, 'units' => 3]]]);
        }
        app(GoodsDispatchWorkflowService::class)->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $admin, completionMode: 'leave_pending');
        $this->assertSame($labelled ? 3 : 0, $stock->fresh()->quantity_units);
        $this->assertSame($labelled ? ['Q-1', 'Q-2', 'Q-3'] : [], $stock->fresh()->serialNumbers());
        $this->assertSame(-3, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole()->units_delta);
        $this->assertSame(MerchandiseRequest::STATUS_SENT, $order->fresh()->status);
    }

    public static function peakFormats(): array
    {
        return [
            'pico único sin matrícula' => [false],
            'pico serializado con matrícula en partida compartida' => [true],
        ];
    }

    public function test_a_mixed_serial_pallet_cannot_be_attributed_to_either_receipt(): void
    {
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true]);
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'DOCK-MERGED', 'description' => 'Palés en partida compartida', 'active' => true,
            'merchandise_management_mode' => 'pallets', 'units_per_pallet' => 2, 'catalog' => ['shelf_life' => ['serial' => 'optional']]]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'line_type' => 'pallet',
            'requested_units' => 2, 'requested_pallets' => 1, 'units_per_pallet' => 2]);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $order->id);
        $a = $this->receive($item, $location, $admin, 'MERGED', 2, 2, ['A-1', 'A-2']);
        $b = $this->receive($item, $location, $admin, 'MERGED', 4, 2, ['B-1', 'B-2', 'B-3', 'B-4']);
        $this->assertSame($a->stock_pallet_id, $b->stock_pallet_id);
        $batch = StockPallet::findOrFail($a->stock_pallet_id);
        $units = app(LogisticUnits::class);
        $mixed = $units->issue($batch, 0, ['A-1', 'B-3'], (string) Str::uuid(), $admin);
        $proven = $units->issue($batch, 0, ['B-1', 'B-2'], (string) Str::uuid(), $admin);
        $link = route('picking.processes.crossdock.link', $order);
        $payload = ['line_id' => $line->id, 'quantity_units' => 2, 'operation_key' => (string) Str::uuid()];
        foreach ([$a, $b] as $entry) {
            $this->actingAs($admin)->postJson($link, $payload + ['movement_id' => $entry->id, 'pallet_code' => $mixed->code])
                ->assertUnprocessable();
        }
        $this->postJson($link, $payload + ['movement_id' => $a->id, 'pallet_code' => $proven->code])->assertUnprocessable();
        $this->assertDatabaseCount('cross_dock_links', 0);
        $this->assertDatabaseMissing('stock_reservations', ['merchandise_request_line_id' => $line->id]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertSame(6, $batch->fresh()->quantity_units);
        $this->post($link, $payload + ['movement_id' => $b->id, 'pallet_code' => $proven->code])
            ->assertRedirect()->assertSessionHasNoErrors();
        $hold = StockReservation::query()->where('merchandise_request_line_id', $line->id)->sole();
        $this->assertSame($proven->id, $hold->logistic_unit_id);
        $this->assertSame(['B-1', 'B-2'], $hold->serials);
        $this->assertDatabaseHas('cross_dock_links', ['stock_reservation_id' => $hold->id, 'receipt_movement_id' => $b->id]);
    }

    public function test_equivalent_unidentified_peaks_from_two_receipts_cannot_be_linked(): void
    {
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true]);
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'DOCK-UNKNOWN-PEAK', 'description' => 'Picos sin identificar', 'active' => true,
            'merchandise_management_mode' => 'pallets', 'units_per_pallet' => 10]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'line_type' => 'peak',
            'requested_units' => 3, 'requested_pallets' => 0, 'units_per_pallet' => 0, 'requested_peaks' => 1, 'units_per_peak' => 3]);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $order->id);
        $a = $this->receive($item, $location, $admin, 'PEAK-UNKNOWN', 3, 10);
        $b = $this->receive($item, $location, $admin, 'PEAK-UNKNOWN', 3, 10);
        $this->assertSame($a->stock_pallet_id, $b->stock_pallet_id);
        $link = route('picking.processes.crossdock.link', $order);
        foreach ([$a, $b] as $entry) {
            $this->actingAs($admin)->postJson($link, ['line_id' => $line->id, 'movement_id' => $entry->id,
                'quantity_units' => 3, 'operation_key' => (string) Str::uuid()])
                ->assertUnprocessable()->assertJsonValidationErrors('crossdock');
        }
        $this->assertDatabaseCount('cross_dock_links', 0);
        $this->assertDatabaseMissing('stock_reservations', ['merchandise_request_line_id' => $line->id]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertSame(6, StockPallet::findOrFail($a->stock_pallet_id)->quantity_units);
    }

    public function test_a_reapplied_serial_receipt_cannot_be_linked_using_its_reversed_movement(): void
    {
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true]);
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location] = PickingWaveFixture::make();
        $item = $client->items()->create(['sku' => 'DOCK-REAPPLY', 'description' => 'Entrada rectificada', 'active' => true,
            'merchandise_management_mode' => 'units', 'units_per_pallet' => 1, 'catalog' => ['shelf_life' => ['serial' => 'optional']]]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'line_type' => 'unit',
            'requested_units' => 1, 'requested_pallets' => 0, 'units_per_pallet' => 0]);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $order->id);
        $original = $this->receive($item, $location, $admin, 'REAPPLY', 1, serials: ['RE-1']);
        $this->receive($item, $location, $admin, 'REAPPLY', 1, serials: ['RE-2']);
        $receipt = GoodsReceipt::findOrFail($original->source_id);
        DB::transaction(function () use ($admin, $receipt): void {
            $stock = app(GoodsReceiptStockApplicationService::class);
            $stock->revert($receipt, $admin, (string) Str::uuid());
            $stock->apply($receipt, $admin, (string) Str::uuid());
        });
        $reapplied = InventoryMovement::query()->where('source_id', $receipt->id)->where('movement_type', InventoryMovement::RECEIPT)->latest('id')->firstOrFail();
        $this->assertSame($original->stock_pallet_id, $reapplied->stock_pallet_id);
        $link = route('picking.processes.crossdock.link', $order);
        $payload = ['line_id' => $line->id, 'quantity_units' => 1, 'operation_key' => (string) Str::uuid()];
        $this->actingAs($admin)->postJson($link, $payload + ['movement_id' => $original->id])->assertNotFound();
        $this->assertDatabaseCount('cross_dock_links', 0);
        $this->post($link, $payload + ['movement_id' => $reapplied->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cross_dock_links', ['receipt_movement_id' => $reapplied->id]);
        $this->assertDatabaseCount('inventory_movements', 4);
    }

    private function prepareDispatch(GuidedPickingRun $run, User $admin, User $operator, Location $location, int $lineId, int $quantity, string $packaging = 'box'): GoodsDispatch
    {
        $job = DB::table('packing_jobs')->where('preparation_key', $run->preparation_uuid)->sole();
        app(PackingStation::class)->add($operator, $job->id, ['packaging' => $packaging, 'weight_g' => 1200, 'width_mm' => 200,
            'length_mm' => 400, 'height_mm' => 180], [$lineId => $quantity], (string) Str::uuid(), null);
        foreach (['confirm', 'handoff'] as $action) {
            $this->actingAs($operator)->post(route('packing.advance', $job->id), ['action' => $action])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $transport = DispatchTransportService::query()->create([
            'client_id' => $run->task->client_id, 'warehouse_id' => $location->warehouse_id, 'mode' => 'subcontracted',
            'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'LAB-ID', 'service' => 'Regional', 'zone' => 'Muelle',
            'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $manifest = DispatchManifest::query()->create([
            'transport_service_id' => $transport->id, 'client_id' => $transport->client_id, 'warehouse_id' => $transport->warehouse_id,
            'departure_date' => '2026-12-28', 'cutoff_at' => $transport->cutoffFor('2026-12-28'),
            'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB-U11', 'created_by' => $admin->id,
        ]);
        $reader = PdaDevice::query()->create(['label' => 'PDA ficticia', 'client_id' => $transport->client_id,
            'warehouse_id' => $transport->warehouse_id, 'registered_by' => $admin->id, 'device_hash' => hash('sha256', Str::random(40))]);
        $dispatch = GoodsDispatch::findOrFail($run->fresh()->goods_dispatch_id);
        $workflow = app(DispatchManifestWorkflow::class);
        $workflow->assign($manifest, $dispatch->id, $admin, '1.200');
        $workflow->scan($manifest, $manifest->units()->sole()->code, $operator, $reader);
        $workflow->sign($manifest, 'Entrega ficticia', $operator);

        return $dispatch->fresh();
    }

    private function confirmPallet(GuidedPickingRun $run, User $operator, Location $location, string $lot, string $sku, string $code, array $serials): void
    {
        $this->confirmPicking($run, $operator, [[
            'quantity_units' => 10, 'location' => $location->code, 'article' => $sku, 'lot' => $lot, 'logistic_unit' => $code, 'serials' => $serials,
        ]]);
    }

    private function confirmPicking(GuidedPickingRun $run, User $operator, array $observations): void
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
        foreach ($task->steps()->orderBy('id')->get() as $index => $step) {
            $command('start_step', ['step_id' => $step->id]);
            $command('confirm_step', ['step_id' => $step->id, 'observations' => $observations[$index]]);
        }
        $command('close');
    }

    private function receive(Item $item, Location $location, User $admin, string $lot, int $quantity, int $size = 0, array $serials = []): InventoryMovement
    {
        $receipt = GoodsReceipt::factory()->for($item->client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED, 'received_at' => today()]);
        $receipt->lines()->create(['item_id' => $item->id, 'location_id' => $location->id, 'sku' => $item->sku,
            'description' => $item->description, 'lot' => $lot, 'quantity_units' => $quantity, 'units_per_pallet' => $size,
            'pallet_count' => $size > 0 ? intdiv($quantity, $size) : 0, 'pico_units' => $size > 0 ? $quantity % $size : 0, 'serial_numbers' => $serials]);
        DB::transaction(function () use ($receipt, $admin): void {
            app(GoodsReceiptStockApplicationService::class)->apply($receipt, $admin, (string) Str::uuid());
            $receipt->update(['stock_applied_at' => now(), 'stock_applied_by' => $admin->id]);
        });

        return InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)
            ->where('source_id', $receipt->id)->sole();
    }
}
