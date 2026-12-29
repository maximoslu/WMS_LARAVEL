<?php

namespace Tests\Feature;

use App\Enums\StockRotationPolicy;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Support\Stock\LotNormalizer;
use Database\Seeders\ClientSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class AutomaticUnitDispatchLoadingTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_unit_order_shows_one_prefilled_quantity_and_allocates_by_fifo_at_confirmation(): void
    {
        [$client, $item, $order, $dispatch, $line] = $this->order();
        $client->update(['stock_rotation_policy' => StockRotationPolicy::Fifo]);
        $newer = $this->batch($item, 1100, 'LOTE-NUEVO', '2026-02-01');
        $older = $this->batch($item, 1000, 'LOTE-ANTIGUO', '2026-01-01');

        $this->get(route('dispatches.requests.show', $order))->assertOk()
            ->assertSee('Cantidad a cargar (uds)')
            ->assertSee('value="1800"', false)
            ->assertSee('1.800 uds')
            ->assertSee('0 uds')
            ->assertDontSee('LOTE-ANTIGUO')
            ->assertDontSee('Añadir otra partida')
            ->assertDontSee('[stock_pallet_id]', false);

        $this->get(route('dispatches.show', $dispatch))->assertOk()
            ->assertSee('value="1800"', false)->assertDontSee('Partida de recogida');

        $this->assertSame(0, $line->allocations()->count());
        $this->assertSame(0, $this->movements($dispatch)->count());

        $this->confirm($dispatch, $line, 1800)->assertSessionDoesntHaveErrors();
        $this->assertSame(1800, $line->fresh()->loadedUnitsTotal());
        $this->assertSame(1000, $line->allocations()->where('stock_pallet_id', $older->id)->sole()->loadedPartialUnits());
        $this->assertSame(800, $line->allocations()->where('stock_pallet_id', $newer->id)->sole()->loadedPartialUnits());
        $this->assertSame(1000, $older->fresh()->quantity_units);
        $this->assertSame(1100, $newer->fresh()->quantity_units);
        $this->assertSame(0, $this->movements($dispatch)->count());

        $this->send($dispatch)->assertSessionDoesntHaveErrors();
        $this->send($dispatch)->assertSessionDoesntHaveErrors();
        $this->assertSame(0, $older->fresh()->quantity_units);
        $this->assertSame(300, $newer->fresh()->quantity_units);
        $this->assertSame(2, $this->movements($dispatch)->count());
        $this->assertTrue($this->movements($dispatch)->firstOrFail()->metadata['automatic_unit_allocation']);
        $this->assertTrue($line->fresh()->pickingLocationSummaries()->isEmpty());
    }

    public function test_manual_unit_dispatch_with_serials_offers_explicit_batch_and_serial_selection(): void
    {
        [$client, $item] = $this->order(clientCode: 'FRIESLAND');
        $item->update(['catalog' => ['shelf_life' => ['serial' => 'required']]]);
        $batch = $this->batch($item, 3, 'LOTE-SERIES', null, ['serial_tracked' => true]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id,
            'created_by' => auth()->id(),
            'type' => GoodsDispatch::TYPE_MANUAL,
            'merchandise_request_id' => null,
        ]);
        $line = $dispatch->lines()->create([
            'item_id' => $item->id,
            'stock_pallet_id' => $batch->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'line_type' => 'unit',
            'lot' => $batch->lot,
            'pallets' => 0,
            'requested_units' => 1,
        ]);

        $this->get(route('dispatches.show', $dispatch))->assertOk()
            ->assertSeeText('Partida de recogida')
            ->assertSeeText('Números de serie (uno por línea)')
            ->assertSee('lines[line_'.$line->id.'][serial_numbers]', false)
            ->assertDontSee('data-automatic-unit-load', false);
    }

    public function test_grouped_existing_lines_keep_previous_load_and_offer_remaining_units_on_the_next_trip(): void
    {
        [, $item, $order, $dispatch, $line] = $this->order(1000);
        $this->line($item, $order, $dispatch, 800);
        $first = $this->batch($item, 700, 'LOTE-A');
        $second = $this->batch($item, 1600, 'LOTE-B');

        $page = $this->get(route('dispatches.requests.show', $order))->assertOk();
        $this->assertSame(1, substr_count($page->getContent(), 'data-automatic-unit-load'));
        $page->assertSee('value="1800"', false);

        $this->confirm($dispatch, $line, 1100)->assertSessionDoesntHaveErrors();
        $this->get(route('dispatches.requests.show', $order))->assertOk()
            ->assertSee('700 uds')->assertSee('value="1100"', false);

        $this->send($dispatch, 'leave_pending')->assertSessionDoesntHaveErrors();
        $this->confirm($dispatch, $line, 1100)->assertForbidden();
        $this->assertSame(3, $this->movements($dispatch)->count());
        $this->assertSame(0, $first->fresh()->quantity_units);
        $this->assertSame(1200, $second->fresh()->quantity_units);

        $this->post(route('dispatches.requests.generate', $order), ['return_to_request' => true])->assertSessionDoesntHaveErrors();
        $this->get(route('dispatches.requests.show', $order))->assertOk()->assertSee('value="700"', false);
        $this->assertSame(1100, $dispatch->fresh()->loadedUnitsCount());
    }

    public function test_tiauto_records_only_the_missing_units_as_a_deficit_without_physical_identity(): void
    {
        [$client, $item, , $dispatch, $line] = $this->order();
        $client->update(['allow_unit_stock_deficit' => true, 'stock_rotation_policy' => StockRotationPolicy::Fefo]);
        $late = $this->batch($item, 600, 'LOTE-TARDE', '2026-01-01', ['shelf_life' => ['expiry' => '2099-12-01']]);
        $early = $this->batch($item, 700, 'LOTE-PRONTO', '2026-03-01', ['shelf_life' => ['expiry' => '2099-11-01']]);

        $this->confirm($dispatch, $line, 1800)->assertSessionDoesntHaveErrors();
        $this->assertSame([$early->id, $late->id], $line->allocations()->orderBy('id')->pluck('stock_pallet_id')->all());
        $this->assertSame(1800, $line->fresh()->loadedUnitsTotal());
        $this->assertSame(2, $item->stockPallets()->count());
        $this->send($dispatch)->assertSessionDoesntHaveErrors();
        $this->send($dispatch)->assertSessionDoesntHaveErrors();

        $debt = $item->stockPallets()->where('quantity_units', '<', 0)->sole();
        $this->assertSame(-500, $debt->quantity_units);
        $this->assertContains($debt->lot, [null, LotNormalizer::NO_LOT]);
        $this->assertNull($debt->location_id);
        $this->assertNull($debt->location_text);
        $this->assertNull($debt->pallet_code);
        $this->assertSame(3, $this->movements($dispatch)->count());
        $this->assertSame(-1800, (int) $this->movements($dispatch)->sum('units_delta'));
        $this->assertSame([
            ['lot' => 'LOTE-PRONTO', 'units' => 700],
            ['lot' => 'LOTE-TARDE', 'units' => 600],
            ['lot' => null, 'units' => 500],
        ], $line->fresh('allocations')->automaticDeliveryNoteLots());
    }

    public function test_delivery_notes_show_automatic_lots_and_preserve_the_first_trip(): void
    {
        [, $item, $order, $first, $line] = $this->order(1000);
        $first->update(['shipment_sequence' => 1]);
        $lot = 'LOTE-Ñ-É-'.str_repeat('1234567890', 7);
        $this->batch($item, 400, $lot);
        $this->batch($item, 150, 'LOTE-A2');
        $this->batch($item, 50, 'LOTE-A2');
        $lastBatch = $this->batch($item, 500, 'LOTE-B');

        $this->confirm($first, $line, 600)->assertSessionDoesntHaveErrors();
        $this->send($first, 'leave_pending')->assertSessionDoesntHaveErrors();
        $this->assertSame([
            ['lot' => $lot, 'units' => 400],
            ['lot' => 'LOTE-A2', 'units' => 200],
        ], $line->fresh('allocations')->automaticDeliveryNoteLots());

        $render = fn (GoodsDispatch $dispatch): string => view('dispatches.delivery-note-pdf', [
            'dispatch' => $dispatch->fresh(['client', 'lines.allocations', 'lines.sourceRequestLine']),
        ])->render();
        $firstNote = $render($first);
        $this->assertStringContainsString($lot, $firstNote);
        $this->assertStringContainsString('Asignación automática', $firstNote);
        $this->assertStringContainsString('400 uds', $firstNote);
        $this->assertStringContainsString('200 uds', $firstNote);
        $this->assertStringNotContainsString('LOTE-B', $firstNote);
        $this->get(route('dispatches.delivery-note', $first))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->post(route('dispatches.requests.generate', $order), ['return_to_request' => true])->assertSessionDoesntHaveErrors();
        $second = $order->goodsDispatches()->where('shipment_sequence', 2)->sole();
        $second->update(['vehicle_type' => $first->vehicle_type, 'transport_mode' => $first->transport_mode, 'transport_data' => $first->transport_data]);
        $this->confirm($second, $second->lines()->sole(), 400)->assertSessionDoesntHaveErrors();
        $this->send($second)->assertSessionDoesntHaveErrors();
        $this->assertSame(100, $lastBatch->fresh()->quantity_units);
        $this->assertStringContainsString('LOTE-B', $render($second));
        $this->assertStringNotContainsString('LOTE-A2', $render($second));
        $this->assertSame($firstNote, $render($first));
    }

    public function test_tiauto_loads_with_zero_or_negative_stock_and_keeps_the_old_deficit(): void
    {
        [$client, $item, , $dispatch, $line] = $this->order();
        $client->update(['allow_unit_stock_deficit' => true]);
        $zero = $this->batch($item, 0, 'LOTE-CERO');
        $oldDebt = $this->batch($item, -90, 'LOTE-DÉFICIT');

        $this->confirm($dispatch, $line, 1800)->assertSessionDoesntHaveErrors();
        $this->assertSame(0, $line->allocations()->count());
        $this->send($dispatch)->assertSessionDoesntHaveErrors();

        $this->assertSame(0, $zero->fresh()->quantity_units);
        $this->assertSame(-90, $oldDebt->fresh()->quantity_units);
        $this->assertSame(-1800, (int) $this->movements($dispatch)->sole()->units_delta);
    }

    public function test_mixed_order_uses_automatic_units_and_the_existing_manual_pallet_allocation(): void
    {
        [$client, $item, $order, $dispatch, $line] = $this->order();
        $unitBatch = $this->batch($item, 1800, 'LOTE-UNIDADES');
        $palletItem = Item::factory()->create(['client_id' => $client->id, 'units_per_pallet' => 100]);
        $palletBatch = $this->batch($palletItem, 100, 'LOTE-PALET', null, ['units_per_pallet' => 100, 'full_pallets' => 1, 'warehouse_pallets' => 1]);
        $source = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $order->id, 'item_id' => $palletItem->id, 'line_type' => 'pallet',
            'lot' => $palletBatch->lot, 'units_per_pallet' => 100, 'requested_pallets' => 1, 'requested_units' => 100,
            'stock_pallet_id' => $palletBatch->id,
        ]);
        $palletLine = $dispatch->lines()->create([
            'source_request_line_id' => $source->id, 'item_id' => $palletItem->id, 'sku' => $palletItem->sku,
            'description' => $palletItem->description, 'line_type' => 'pallet', 'pallets' => 1, 'requested_pallets' => 1,
            'requested_units' => 100, 'units_per_pallet' => 100, 'stock_pallet_id' => $palletBatch->id,
        ]);

        $this->get(route('dispatches.requests.show', $order))->assertOk()
            ->assertSeeText('Cantidad a cargar (uds)')->assertSeeText('Añadir otra partida')
            ->assertSeeText('LOTE-PALET')->assertDontSeeText('LOTE-UNIDADES');

        $this->patch(route('dispatches.confirm-loading', $dispatch), [
            'lines' => [
                ['line_id' => $line->id, 'automatic_units' => 1800],
                ['line_id' => $palletLine->id, 'allocations' => [
                    ['stock_pallet_id' => $palletBatch->id, 'loaded_pallets' => 1],
                ]],
            ],
        ])->assertSessionDoesntHaveErrors();
        $this->send($dispatch)->assertSessionDoesntHaveErrors();

        $this->assertSame(0, $unitBatch->fresh()->quantity_units);
        $this->assertSame(0, $palletBatch->fresh()->quantity_units);
        $this->assertSame(1, $palletLine->fresh()->loadedPallets());
        $this->assertSame(2, $this->movements($dispatch)->count());
    }

    public function test_resubmitting_the_same_legacy_quantity_preserves_its_allocation_and_confirmation(): void
    {
        [, $item, , $dispatch, $line] = $this->order();
        $batch = $this->batch($item, 1800, 'LOTE-LEGADO');
        $confirmation = now()->subDay()->startOfSecond();
        $line->update(['loaded_partial_units' => 1000, 'confirmed_at' => $confirmation, 'confirmed_by' => auth()->id()]);
        $allocation = $line->allocations()->create([
            'stock_pallet_id' => $batch->id, 'loaded_pallets' => 0, 'loaded_partial_units' => 1000,
        ]);

        $this->confirm($dispatch, $line, 1000)->assertSessionDoesntHaveErrors();

        $this->assertSame($allocation->id, $line->allocations()->sole()->id);
        $this->assertTrue($line->fresh()->confirmed_at->eq($confirmation));
        $this->assertSame(1000, $line->fresh()->loadedUnitsTotal());
        $this->assertSame(1800, $batch->fresh()->quantity_units);
    }

    public function test_other_client_cannot_use_tiauto_stock_or_its_deficit_permission(): void
    {
        [$client, $item, , $dispatch, $line] = $this->order(clientCode: 'FRIESLAND');
        $client->update(['allow_unit_stock_deficit' => true]);
        $foreign = Item::factory()->create([
            'client_id' => Client::where('code', 'TIAUTO')->sole()->id,
            'sku' => $item->sku,
        ]);
        $batch = $this->batch($foreign, 1800, 'OTRO-CLIENTE');
        $this->batch($item, 1000, 'PROPIO');

        $this->confirm($dispatch, $line, 1800)->assertSessionHasErrors('lines');
        $this->assertNull($line->fresh()->confirmed_at);
        $this->assertSame(0, $line->allocations()->count());
        $this->assertSame(1800, $batch->fresh()->quantity_units);
        $this->assertSame(0, $this->movements($dispatch)->count());
    }

    private function order(int $quantity = 1800, string $clientCode = 'TIAUTO'): array
    {
        Bus::fake();
        $this->seed([RoleSeeder::class, ClientSeeder::class]);
        Client::factory()->create(['id' => 4, 'code' => 'TIAUTO', 'name' => 'TI-AUTOMOTIVE']);
        $client = Client::where('code', $clientCode)->sole();
        $warehouse = User::factory()->create(['role_id' => Role::where('slug', Role::ALMACEN)->sole()->id]);
        $this->actingAs($warehouse);
        $item = Item::factory()->create(['client_id' => $client->id, 'sku' => 'P-PRUEBA-1800', 'units_per_pallet' => 0]);
        $order = MerchandiseRequest::factory()->create([
            'client_id' => $client->id, 'requested_by' => $warehouse->id, 'status' => MerchandiseRequest::STATUS_PREPARING,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $client->id, 'created_by' => $warehouse->id, 'merchandise_request_id' => $order->id,
            'type' => GoodsDispatch::TYPE_REQUEST, 'status' => GoodsDispatch::STATUS_PREPARING, 'vehicle_type' => 'rigid',
            'transport_mode' => 'client',
            'transport_data' => ['tractor_plate' => '0000TEST', 'carrier_name' => 'Transporte ficticio', 'carrier_tax_id' => 'TEST'],
        ]);

        return [$client, $item, $order, $dispatch, $this->line($item, $order, $dispatch, $quantity)];
    }

    private function line(Item $item, MerchandiseRequest $order, GoodsDispatch $dispatch, int $quantity): GoodsDispatchLine
    {
        $source = MerchandiseRequestLine::factory()->create([
            'merchandise_request_id' => $order->id, 'item_id' => $item->id, 'line_type' => 'unit',
            'lot' => null, 'units_per_pallet' => 0, 'requested_pallets' => 0, 'requested_units' => $quantity,
        ]);

        return $dispatch->lines()->create([
            'source_request_line_id' => $source->id, 'item_id' => $item->id, 'sku' => $item->sku,
            'description' => $item->description, 'line_type' => 'unit', 'pallets' => 0, 'requested_units' => $quantity,
        ]);
    }

    private function batch(Item $item, int $quantity, string $lot, ?string $receivedAt = null, array $extras = []): StockPallet
    {
        return StockPallet::factory()->create([
            'client_id' => $item->client_id, 'item_id' => $item->id, 'lot' => $lot, 'quantity_units' => $quantity,
            'units_per_pallet' => 0, 'full_pallets' => 0, 'peaks_count' => 0, 'peak_1' => 0,
            'received_at' => $receivedAt, ...$extras,
        ]);
    }

    private function confirm(GoodsDispatch $dispatch, GoodsDispatchLine $line, int $quantity)
    {
        return $this->patch(route('dispatches.confirm-loading', $dispatch), [
            'return_to_request' => true,
            'lines' => ['line_'.$line->id => ['line_id' => $line->id, 'automatic_units' => $quantity]],
        ]);
    }

    private function send(GoodsDispatch $dispatch, ?string $completion = null)
    {
        return $this->patch(route('dispatches.update-status', $dispatch), [
            'status' => GoodsDispatch::STATUS_SENT, 'completion_mode' => $completion,
        ]);
    }

    private function movements(GoodsDispatch $dispatch)
    {
        return InventoryMovement::query()->where('source_id', $dispatch->id)->where('movement_type', InventoryMovement::DISPATCH);
    }
}
