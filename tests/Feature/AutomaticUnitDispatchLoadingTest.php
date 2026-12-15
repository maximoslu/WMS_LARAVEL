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
        $this->confirm($dispatch, $line, 1100)->assertSessionHasErrors();
        $this->assertSame(2 + 1, $this->movements($dispatch)->count());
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
            'description' => $item->description, 'line_type' => 'unit', 'requested_units' => $quantity,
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
