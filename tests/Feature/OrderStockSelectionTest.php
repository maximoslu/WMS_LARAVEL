<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockRotation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class OrderStockSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Bus::fake();
    }

    public function test_catalog_and_batch_detail_are_distinct_and_scoped(): void
    {
        $client = Client::factory()->create(['show_storage_occupancy_to_client' => false]);
        $item = Item::factory()->for($client)->create(['sku' => 'INC-CATALOGO', 'description' => 'Grano ficticio']);
        $item->codes()->create(['client_id' => $client->id, 'value' => '0123456789012', 'kind' => 'barcode']);
        $other = Item::factory()->create(['sku' => 'INC-CATALOGO']);
        $warehouse = Warehouse::factory()->for($client)->create(['name' => 'Nave de prueba']);
        $newest = $this->batch($item, 'A', '2026-03-15', 2, ['unlocated_warehouse_id' => $warehouse->id, 'imported_at' => '2026-03-15 10:30:00']);
        $oldest = $this->batch($item, null, '2026-01-02');
        $tie = $this->batch($item, 'Z', '2026-01-02');
        foreach (range(1, 21) as $index) {
            $this->batch($item, 'Z', '2026-04-01');
        }
        $this->batch($item, 'RETENIDO', '2026-01-01', attributes: ['blocked_reason' => ReceiptQuarantineCase::BATCH_MARKER.'1']);
        $this->batch($item, 'OTRA-NAVE', '2026-01-01', attributes: ['unlocated_warehouse_id' => Warehouse::factory()->create(['client_id' => $other->client_id])->id]);

        $portal = $this->actor(Role::CLIENTE, $client);
        foreach (['INC-CATALOGO', 'Grano ficticio', '0123456789012'] as $term) {
            $this->actingAs($portal)->getJson(route('merchandise-requests.items.search', [
                'client_id' => $other->client_id, 'catalog' => 1, 'q' => $term,
            ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.item_id', $item->id);
        }

        $detail = route('merchandise-requests.items.search', ['client_id' => $client->id, 'item_id' => $item->id]);
        $this->actingAs($portal)->getJson($detail)
            ->assertOk()->assertJsonCount(24, 'data.batches')
            ->assertJsonPath('data.batches.0.id', $oldest->id)
            ->assertJsonPath('data.batches.1.id', $tie->id)
            ->assertJsonPath('data.batches.2.id', $newest->id)
            ->assertJsonPath('data.batches.2.registered_at', '15/03/2026 11:30')
            ->assertJsonPath('data.lots.0.lot', 'NO LOTE')
            ->assertJsonPath('data.available_units', 2500)
            ->assertJsonMissingPath('data.batches.2.location_label')
            ->assertJsonMissingPath('data.batches.2.receipt');
        $this->getJson(route('merchandise-requests.items.search', ['item_id' => $other->id]))->assertNotFound();
        $this->actingAs($this->actor(Role::ADMINISTRACION))->getJson($detail)->assertOk()
            ->assertJsonPath('data.batches.2.location_label', 'Nave de prueba · SIN UBICAR');
    }

    public function test_automatic_fifo_splits_only_available_stock_and_does_not_reserve_or_move_it(): void
    {
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        $newest = $this->batch($item, null, '2026-04-01', 2);
        $oldest = $this->batch($item, null, '2026-01-01', 2);
        $otherLot = $this->batch($item, 'L-EXACTO', '2026-02-01');
        $existing = MerchandiseRequest::factory()->for($client)->create();
        $line = $existing->lines()->create([
            'item_id' => $item->id, 'stock_pallet_id' => $oldest->id, 'line_type' => 'pallet',
            'lot' => $oldest->lot, 'units_per_pallet' => 100, 'requested_pallets' => 1, 'requested_units' => 100,
        ]);
        StockReservation::query()->create([
            'client_id' => $client->id, 'merchandise_request_id' => $existing->id,
            'merchandise_request_line_id' => $line->id, 'stock_pallet_id' => $oldest->id, 'remaining_units' => 100,
        ]);
        $portal = $this->actor(Role::CLIENTE, $client);
        $payload = ['service_level' => 'standard_24h', 'lines' => ['pedido' => [
            'item_id' => $item->id, 'line_type' => 'pallet', 'stock_lot' => 'NO LOTE', 'quantity' => 3,
        ]]];

        $tooMany = $payload;
        $tooMany['lines']['pedido']['quantity'] = 4;
        $this->actingAs($portal)->post(route('merchandise-requests.store'), $tooMany)
            ->assertSessionHasErrors('lines.pedido.quantity');
        $this->post(route('merchandise-requests.store'), $payload)->assertSessionHasNoErrors();

        $order = MerchandiseRequest::query()->where('requested_by', $portal->id)->sole();
        $parts = $order->lines()->orderBy('id')->get();
        $this->assertSame([$oldest->id, $newest->id], $parts->pluck('stock_pallet_id')->all());
        $this->assertSame([100, 200], $parts->pluck('requested_units')->all());
        $this->assertSame(['NO LOTE', 'NO LOTE'], $parts->pluck('lot')->all());
        $this->assertDatabaseCount('stock_reservations', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(200, $oldest->fresh()->quantity_units);

        $payload['lines']['pedido']['stock_lot'] = 'L-EXACTO';
        $payload['lines']['pedido']['quantity'] = 1;
        $this->post(route('merchandise-requests.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame($otherLot->id, MerchandiseRequest::query()->latest('id')->firstOrFail()->lines()->sole()->stock_pallet_id);

        $payload['lines']['pedido']['stock_pallet_id'] = $newest->id;
        $this->post(route('merchandise-requests.store'), $payload)->assertSessionHasErrors('lines.pedido.stock_pallet_id');
        $payload['lines']['pedido']['stock_lot'] = 'NO LOTE';
        $this->post(route('merchandise-requests.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame($newest->id, MerchandiseRequest::query()->latest('id')->firstOrFail()->lines()->sole()->stock_pallet_id);
    }

    public function test_fefo_and_peak_selection_preserve_exact_inventory_and_reject_foreign_batch(): void
    {
        $client = Client::factory()->create(['stock_rotation_policy' => 'fefo']);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        $earlierArrival = $this->batch($item, 'L-UNICO', '2026-01-01', attributes: ['shelf_life' => ['expiry' => '2030-01-01']]);
        $earlierExpiry = $this->batch($item, 'L-UNICO', '2026-02-01', attributes: ['shelf_life' => ['expiry' => '2029-01-01']]);
        $peak = $this->batch($item, 'L-PICO', '2026-01-01', attributes: ['quantity_units' => 140, 'peak_1' => 40]);
        $foreign = $this->batch(Item::factory()->create(), 'L-UNICO', '2026-01-01');
        $admin = $this->actor(Role::ADMINISTRACION);
        $payload = ['client_id' => $client->id, 'service_level' => 'standard_24h', 'lines' => [
            ['item_id' => $item->id, 'line_type' => 'pallet', 'quantity' => 1, 'stock_lot' => 'L-UNICO'],
            ['item_id' => $item->id, 'line_type' => 'peak', 'quantity' => 1, 'stock_lot' => 'L-PICO', 'stock_pallet_id' => $peak->id, 'stock_peak_index' => 1],
        ]];

        $invalid = $payload;
        $invalid['lines'][0]['stock_pallet_id'] = $foreign->id;
        $this->actingAs($admin)->post(route('merchandise-requests.store'), $invalid)->assertSessionHasErrors('lines.0.stock_pallet_id');
        $this->post(route('merchandise-requests.store'), $payload)->assertSessionHasNoErrors();
        $lines = MerchandiseRequest::query()->sole()->lines()->orderBy('id')->get();
        $this->assertSame([$earlierExpiry->id, $peak->id], $lines->pluck('stock_pallet_id')->all());
        $this->assertSame([100, 40], $lines->pluck('requested_units')->all());
        $this->assertSame(100, $earlierArrival->fresh()->quantity_units);
    }

    public function test_generic_unit_demand_uses_fifo_and_skips_quarantine_and_inactive_warehouses_at_loading(): void
    {
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['merchandise_management_mode' => 'units']);
        $loose = ['quantity_units' => 100, 'units_per_pallet' => 0, 'warehouse_pallets' => 0];
        $newest = $this->batch($item, 'L-NUEVO', '2026-03-01', attributes: $loose);
        $oldest = $this->batch($item, 'L-ANTIGUO', '2026-02-01', attributes: $loose);
        $inactive = Warehouse::factory()->for($client)->inactive()->create();
        $this->batch($item, 'L-NAVE-CERRADA', '2026-01-01', attributes: $loose + ['unlocated_warehouse_id' => $inactive->id]);
        $this->batch($item, 'L-CUARENTENA', '2026-01-01', attributes: $loose + ['blocked_reason' => ReceiptQuarantineCase::BATCH_MARKER.'1']);

        $portal = $this->actor(Role::CLIENTE, $client);
        $this->actingAs($portal)->post(route('merchandise-requests.store'), [
            'service_level' => 'standard_24h',
            'lines' => [['item_id' => $item->id, 'line_type' => 'unit', 'quantity' => 150]],
        ])->assertSessionHasNoErrors();

        $order = MerchandiseRequest::query()->sole();
        $requested = $order->lines()->sole();
        $this->assertNull($requested->stock_pallet_id);
        $dispatch = GoodsDispatch::factory()->for($client)->create(['merchandise_request_id' => $order->id]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create([
            'source_request_line_id' => $requested->id, 'line_type' => 'unit', 'lot' => null,
            'units_per_pallet' => 0, 'pallets' => 0, 'requested_pallets' => 0, 'requested_units' => 150,
            'loaded_pallets' => 0, 'loaded_peaks' => 0, 'loaded_partial_units' => 150, 'automatic_unit_allocation' => true,
        ]);
        $parts = app(StockRotation::class)->allocateUnits($dispatch, $line);
        $this->assertSame([$oldest->id, $newest->id], array_column($parts, 'stock_pallet_id'));
        $this->assertSame([100, 50], array_column($parts, 'loaded_partial_units'));
    }

    private function batch(Item $item, ?string $lot, string $received, int $pallets = 1, array $attributes = []): StockPallet
    {
        return StockPallet::factory()->for($item)->create(array_replace([
            'received_at' => $received, 'lot' => $lot, 'location_text' => null,
            'units_per_pallet' => 100, 'quantity_units' => 100 * $pallets, 'peak_1' => 0,
        ], $attributes));
    }

    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->sole()->id, 'client_id' => $client?->id]);
    }
}
