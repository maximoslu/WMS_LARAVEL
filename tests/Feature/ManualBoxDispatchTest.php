<?php

namespace Tests\Feature;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManualBoxDispatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_dispatch_converts_whole_boxes_and_preserves_the_original_factor(): void
    {
        Bus::fake();
        $this->seed(RoleSeeder::class);
        $operator = User::factory()->withRole(Role::where('slug', Role::ALMACEN)->sole())->create();
        $client = Client::factory()->create(['allow_unit_stock_deficit' => true]);
        $item = Item::factory()->for($client)->create([
            'sku' => 'QA001-CAJAS',
            'merchandise_management_mode' => MerchandiseManagementMode::UnitsAndPallets,
            'catalog' => ['packages' => [['name' => 'Caja ordinaria', 'units_per_box' => 6]]],
        ]);
        $batch = StockPallet::factory()->for($client)->for($item)->create([
            'quantity_units' => 18, 'units_per_pallet' => 0, 'full_pallets' => 0,
            'warehouse_pallets' => 0, 'peak_1' => 18, 'peaks_count' => 1, 'lot' => 'LOTE-CAJAS',
        ]);
        $this->actingAs($operator);
        $data = $this->getJson(route('ajax.stock-variants', ['q' => $item->sku, 'client_id' => $client->id, 'include_boxes' => 1]))
            ->assertOk()->json('data');
        $this->assertSame(3, collect($data)->where('line_type', 'box')->sole()['quantity_max']);

        $payload = [
            'client_id' => $client->id,
            'transport_mode' => 'client',
            'transport' => ['tractor_plate' => '0000ZZZ', 'carrier_name' => 'Transporte ficticio', 'carrier_tax_id' => '00000000T'],
            'lines' => ['box' => [
                'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'line_type' => 'box',
                'box_name' => 'Caja ordinaria', 'quantity' => 3,
            ]],
        ];
        $invalid = $payload;
        $invalid['lines']['box']['box_name'] = 'Caja inexistente';
        $this->post(route('dispatches.store'), $invalid)->assertSessionHasErrors('lines.box.box_name');
        $invalid = $payload;
        $invalid['lines']['box']['quantity'] = 4;
        $this->post(route('dispatches.store'), $invalid)->assertSessionHasErrors('lines.box.quantity');
        $this->assertSame(0, GoodsDispatch::count());

        $this->post(route('dispatches.store'), $payload)->assertSessionDoesntHaveErrors();
        $dispatch = GoodsDispatch::sole();
        $line = $dispatch->lines()->sole();
        $this->assertSame(18, $line->requestedUnitsTotal());
        $this->assertSame(['name' => 'Caja ordinaria', 'units_per_box' => 6], $line->box_package);
        $item->update(['catalog' => ['packages' => [['name' => 'Caja ordinaria', 'units_per_box' => 8]]]]);
        $this->get(route('dispatches.show', $dispatch))->assertOk()->assertSeeText('Cajas cargadas')->assertSeeText('6 uds/caja');

        $linePayload = ['line_id' => $line->id, 'stock_pallet_id' => $batch->id];
        $confirm = fn (array $input) => $this->patch(route('dispatches.confirm-loading', $dispatch), [
            'vehicle_type' => 'rigid', 'lines' => ['box' => $linePayload + $input],
        ]);
        $confirm(['loaded_boxes' => 4])->assertSessionHasErrors('lines.box.loaded_boxes');
        $confirm(['loaded_partial_units' => 7])->assertSessionHasErrors();
        $confirm(['loaded_boxes' => 2])->assertSessionDoesntHaveErrors();
        $this->assertSame(12, $line->fresh()->loadedUnitsTotal());
        $this->assertSame(18, $batch->fresh()->quantity_units);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
                ->assertSessionDoesntHaveErrors();
        }
        $this->assertSame(6, $batch->fresh()->quantity_units);
        $this->assertSame(-12, (int) InventoryMovement::where('movement_type', InventoryMovement::DISPATCH)->sole()->units_delta);
        $html = view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->fresh(['client', 'lines.allocations']),
        ])->render();
        $this->assertStringContainsString('2 cajas × 6 uds', $html);
        $this->assertStringContainsString('LOTE-CAJAS', $html);
    }

    public function test_serialized_boxes_ship_only_complete_matching_labels_and_preserve_another_reservation(): void
    {
        Bus::fake();
        $this->seed(RoleSeeder::class);
        $operator = User::factory()->withRole(Role::where('slug', Role::ALMACEN)->sole())->create();
        $client = Client::factory()->create(['stock_reservations_enabled_at' => now()]);
        $item = Item::factory()->for($client)->create([
            'merchandise_management_mode' => MerchandiseManagementMode::UnitsAndPallets,
            'catalog' => ['packages' => [['name' => 'Caja serializada', 'units_per_box' => 3]]],
        ]);
        $batch = StockPallet::factory()->for($client)->for($item)->create([
            'quantity_units' => 9, 'units_per_pallet' => 3, 'peak_1' => 3,
            'warehouse_pallets' => 3, 'serial_tracked' => true, 'lot' => 'LOTE-SERIES',
        ]);
        $receiptId = DB::table('goods_receipts')->insertGetId(['client_id' => $client->id, 'created_by' => $operator->id, 'status' => 'confirmed']);
        $receiptLineId = DB::table('goods_receipt_lines')->insertGetId(['goods_receipt_id' => $receiptId, 'item_id' => $item->id, 'quantity_units' => 9]);
        $serials = ['BOX-01', 'BOX-02', 'BOX-03', 'BOX-04', 'BOX-05', 'BOX-06', 'BOX-07', 'BOX-08', 'BOX-09'];
        foreach ($serials as $serial) {
            DB::table('stock_serials')->insert(['item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'goods_receipt_line_id' => $receiptLineId,
                'number' => $serial, 'number_key' => hash('sha256', $serial)]);
        }
        [$first, $second, $held] = array_chunk($serials, 3);
        $labels = app(LogisticUnits::class);
        $pallet = $labels->issue($batch, 0, $first, (string) Str::uuid(), $operator);
        $peak = $labels->issue($batch, 1, $second, (string) Str::uuid(), $operator);
        $untouched = $labels->issue($batch, 0, $held, (string) Str::uuid(), $operator);
        $this->actingAs($operator)->post(route('dispatches.store'), [
            'client_id' => $client->id, 'transport_mode' => 'client',
            'transport' => ['tractor_plate' => '0000ZZZ', 'carrier_name' => 'Transporte ficticio', 'carrier_tax_id' => '00000000T'],
            'lines' => ['box' => ['item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'line_type' => 'box', 'box_name' => 'Caja serializada', 'quantity' => 2]],
        ])->assertSessionDoesntHaveErrors();
        $dispatch = GoodsDispatch::sole();
        $line = $dispatch->lines()->sole();
        $confirm = fn (array $codes, array $selectedSerials, int $boxes = 2) => $this->patch(route('dispatches.confirm-loading', $dispatch), [
            'vehicle_type' => 'rigid', 'lines' => ['box' => ['line_id' => $line->id, 'loaded_boxes' => $boxes, 'stock_pallet_id' => $batch->id,
                'logistic_unit_codes' => implode("\n", $codes), 'serial_numbers' => implode("\n", $selectedSerials)]],
        ])->assertSessionDoesntHaveErrors();
        $send = fn () => $this->patch(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT]);

        $confirm([$pallet->code], [...$first, ...$second]);
        $send()->assertSessionHasErrors('logistic_units');
        $confirm([$pallet->code, $peak->code], [...$first, ...$held]);
        $send()->assertSessionHasErrors('logistic_units');
        $this->assertSame($serials, $batch->serialNumbers());
        $this->assertSame(9, $batch->fresh()->quantity_units);
        $this->assertFalse($dispatch->fresh()->hasStockApplied());
        $this->assertSame(0, InventoryMovement::where('movement_type', InventoryMovement::DISPATCH)->count());
        $this->assertSame(3, LogisticUnit::inStock()->count());

        $confirm([$pallet->code, $peak->code], [...$first, ...$second]);
        $otherOrder = MerchandiseRequest::factory()->for($client)->create();
        $otherLine = $otherOrder->lines()->create(['item_id' => $item->id, 'lot' => $batch->lot, 'units_per_pallet' => 3,
            'requested_pallets' => 1, 'requested_units' => 3]);
        $reservation = app(StockReservations::class)->revise($otherOrder, $otherLine->id, $batch->id, 3, (string) Str::uuid(), $operator,
            logisticUnitId: $untouched->id, serials: $held);
        $send()->assertSessionDoesntHaveErrors();
        $send()->assertSessionDoesntHaveErrors();

        $movement = InventoryMovement::where('movement_type', InventoryMovement::DISPATCH)->sole();
        $this->assertSame(-6, (int) $movement->units_delta);
        $this->assertEqualsCanonicalizing([$pallet->code, $peak->code], $movement->metadata['logistic_unit_codes']);
        $this->assertSame(3, $reservation->fresh()->remaining_units);
        $this->assertSame($held, $batch->serialNumbers());
        $this->assertSame(3, $batch->fresh()->quantity_units);
        $this->assertSame(1, $batch->fresh()->full_pallets);
        $this->assertSame(0, (int) $batch->fresh()->peak_1);
        $this->assertSame('1.00', $batch->fresh()->warehouse_pallets);
        $this->assertSame(LogisticUnit::ACTIVE, $untouched->fresh()->status);
        foreach ([$pallet, $peak] as $label) {
            $this->assertSame(LogisticUnit::DISPATCHED, $label->fresh()->status);
            $this->assertSame('expedida', $label->events()->latest('id')->firstOrFail()->event);
        }
        $this->assertSame(0, $line->allocations()->sole()->loadedPallets());
        $html = view('dispatches.delivery-note-pdf', ['dispatch' => $dispatch->fresh(['client', 'lines.allocations'])])->render();
        $this->assertStringContainsString('2 cajas × 3 uds', $html);
        $this->assertStringContainsString('LOTE-SERIES', $html);

        $this->actingAs(User::factory()->withRole(Role::where('slug', Role::SUPERADMIN)->sole())->create());
        $confirm([$pallet->code], $first, 1);
        $reversal = InventoryMovement::where('movement_type', InventoryMovement::REVERSAL)->sole();
        $this->assertSame(6, (int) $reversal->units_delta);
        $this->assertSame($movement->id, $reversal->reversal_of_id);
        $this->assertSame(6, $batch->fresh()->quantity_units);
        $this->assertSame(3, (int) $batch->fresh()->peak_1);
        $this->assertSame('2.00', $batch->fresh()->warehouse_pallets);
        $this->assertEqualsCanonicalizing([...$second, ...$held], $batch->serialNumbers());
        $this->assertSame(LogisticUnit::ACTIVE, $peak->fresh()->status);
        $this->assertSame('reintegrada', $peak->events()->latest('id')->firstOrFail()->event);
        $this->assertSame(3, $reservation->fresh()->remaining_units);
    }

    public function test_order_reserves_units_and_keeps_boxes_over_two_trips(): void
    {
        Bus::fake();
        $this->seed(RoleSeeder::class);
        $operator = User::factory()->withRole(Role::where('slug', Role::ALMACEN)->sole())->create();
        $client = Client::factory()->create();
        $client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $item = Item::factory()->for($client)->create([
            'sku' => 'QA001-PEDIDO-CAJAS',
            'merchandise_management_mode' => MerchandiseManagementMode::Units,
            'catalog' => ['packages' => [['name' => 'Caja estándar', 'units_per_box' => 6]]],
        ]);
        $batch = StockPallet::factory()->for($client)->for($item)->create([
            'quantity_units' => 24, 'units_per_pallet' => 0, 'full_pallets' => 0,
            'warehouse_pallets' => 0, 'peak_1' => 24, 'peaks_count' => 1, 'lot' => 'LOTE-PEDIDO',
        ]);
        $this->actingAs($operator);
        $this->getJson(route('merchandise-requests.items.search', ['q' => $item->sku, 'client_id' => $client->id]))
            ->assertOk()->assertJsonFragment(['box_name' => 'Caja estándar', 'quantity_max' => 4]);
        $payload = [
            'client_id' => $client->id, 'service_level' => 'standard_24h',
            'lines' => ['caja' => ['item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'line_type' => 'box',
                'box_name' => 'Caja estándar', 'box_factor' => 5, 'quantity' => 3]],
        ];
        $this->post(route('merchandise-requests.store'), $payload)->assertSessionHasErrors('lines.caja.box_name');
        $payload['lines']['caja']['box_factor'] = 6;
        $this->post(route('merchandise-requests.store'), $payload)->assertSessionDoesntHaveErrors();
        $order = MerchandiseRequest::sole();
        $line = $order->lines()->sole();
        $this->assertSame(3, $line->requestedQuantity());
        $this->assertSame(18, $line->requestedUnitsTotal());
        $this->post(route('merchandise-requests.reservations.store', $order), [
            'line_id' => $line->id, 'batch_id' => $batch->id, 'quantity' => 18, 'operation_key' => (string) Str::uuid(),
        ])->assertSessionDoesntHaveErrors();
        $reservation = StockReservation::sole();
        $this->assertSame(18, $reservation->remaining_units);
        $item->update(['catalog' => ['packages' => [['name' => 'Caja estándar', 'units_per_box' => 8]]]]);

        foreach ([1 => 1, 2 => 2] as $sequence => $boxes) {
            $this->post(route('dispatches.requests.generate', $order), ['return_to_request' => true])->assertSessionDoesntHaveErrors();
            $dispatch = $order->goodsDispatches()->where('shipment_sequence', $sequence)->sole();
            $tripLine = $dispatch->lines()->sole();
            $this->assertSame($line->box_package, $tripLine->box_package);
            $this->assertSame($sequence === 1 ? 18 : 12, $tripLine->requestedUnitsTotal());
            $this->get(route('dispatches.requests.show', $order))->assertOk()->assertSeeText('Preparar carga por cajas');
            $this->patch(route('dispatches.confirm-loading', $dispatch), [
                'vehicle_type' => 'rigid', 'transport_mode' => 'client',
                'transport' => ['tractor_plate' => '0000ZZZ', 'carrier_name' => 'Transporte ficticio', 'carrier_tax_id' => '00000000T'],
                'lines' => ['caja' => ['line_id' => $tripLine->id, 'loaded_boxes' => $boxes, 'stock_pallet_id' => $batch->id]],
            ])->assertSessionDoesntHaveErrors();
            if ($sequence === 1) {
                $this->get(route('dispatches.show', $dispatch))->assertOk()->assertSeeText('Dejar el resto pendiente para otro viaje');
            }
            $this->patch(route('dispatches.update-status', $dispatch), [
                'status' => GoodsDispatch::STATUS_SENT, 'completion_mode' => $sequence === 1 ? 'leave_pending' : null,
            ])->assertSessionDoesntHaveErrors();
            $this->assertSame($sequence === 1 ? 12 : 0, $reservation->fresh()->remaining_units);
            $this->assertSame($sequence === 1 ? 18 : 6, $batch->fresh()->quantity_units);
            $this->get(route('dispatches.delivery-note', $dispatch))->assertOk()->assertHeader('content-type', 'application/pdf');
        }

        $this->assertSame(MerchandiseRequest::STATUS_SENT, $order->fresh()->status);
        $this->assertSame(6, $order->goodsDispatches()->where('shipment_sequence', 1)->sole()->loadedUnitsCount());
    }
}
