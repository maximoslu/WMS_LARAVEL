<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Traceability\LotTraceabilityService;
use App\Support\Stock\StockPhysicalComposition;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockPhysicalCompositionTest extends TestCase
{
    use RefreshDatabase;

    public function test_lot_composition_reconciles_every_partition_without_assigning_pallet_codes_or_duplicating_stock(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $own = Client::factory()->create();
        $other = Client::factory()->create();
        $item = Item::factory()->for($own)->create(['sku' => 'U031-PRUEBA', 'units_per_pallet' => 80]);
        $otherItem = Item::factory()->for($other)->create(['sku' => 'U031-OTRO-CLIENTE']);
        $location = Location::factory()->create(['code' => 'A1-01']);
        $warehouse = $this->user(Role::ALMACEN);
        $customer = $this->user(Role::CLIENTE, $other);

        $mixed = $this->batch($item, ['location_id' => $location->id, 'pallet_code' => 'REPETIDO', 'peak_2' => 10, 'peak_6' => 15]);
        $duplicateIdentity = $this->batch($item, ['location_id' => $location->id, 'pallet_code' => 'REPETIDO', 'peak_2' => 10, 'peak_6' => 15]);
        $variant = $this->batch($item, ['units_per_pallet' => 75, 'location_text' => 'Ubicación heredada', 'status' => StockPallet::STATUS_BLOCKED, 'peak_1' => 5]);
        $historical = $this->batch($item, ['active' => false, 'status' => StockPallet::STATUS_OBSOLETE]);
        $otherLot = $this->batch($item, ['lot' => 'OTRO-LOTE']);
        $foreign = $this->batch($otherItem);
        $before = $this->balances();
        $rowsBefore = DB::table('stock_pallets')->orderBy('id')->get()->toArray();

        $service = app(LotTraceabilityService::class);
        $first = $service->trace($own->id, 'LOTE-U031');
        $again = $service->trace($own->id, 'LOTE-U031');
        $compositions = $first['stock_composition'];
        $this->assertSame([$mixed->id, $duplicateIdentity->id, $variant->id, $historical->id], $compositions->keys()->all());
        $this->assertFalse($compositions->has($foreign->id));
        $this->assertFalse($compositions->has($otherLot->id));

        $mixedComposition = $compositions[$mixed->id];
        $this->assertSame([100, 100, 10, 15], array_column(iterator_to_array($mixedComposition->positions()), 'units'));
        $this->assertSame([1, 2, 2, 6], array_column(iterator_to_array($mixedComposition->positions()), 'position'));
        $this->assertSame(0, $mixedComposition->unassignedUnits);
        $this->assertSame('3.50', $mixedComposition->warehousePallets);
        $this->assertSame($mixedComposition->batchIdentity->hash(), $compositions[$duplicateIdentity->id]->batchIdentity->hash());
        $this->assertNotSame($mixedComposition->reference, $compositions[$duplicateIdentity->id]->reference);
        $this->assertSame(75, $compositions[$variant->id]->batchIdentity->unitsPerPallet);
        $this->assertSame('UBICACIÓN HEREDADA', $compositions[$variant->id]->batchIdentity->locationTextKey);
        $this->assertSame('historical', $compositions[$historical->id]->state);
        $this->assertSame([], iterator_to_array($compositions[$historical->id]->positions()));

        $positions = $compositions->flatMap(fn ($composition) => iterator_to_array($composition->positions()));
        $this->assertSame($positions->count(), $positions->pluck('reference')->unique()->count());
        foreach ($compositions as $id => $composition) {
            $this->assertSame($composition->sourceUnits, array_sum(array_column(iterator_to_array($composition->positions()), 'units')) + $composition->unassignedUnits);
            $this->assertSame($composition->reference, $again['stock_composition'][$id]->reference);
        }

        $url = route('traceability.lots.index', ['client_id' => $own->id, 'lot' => 'LOTE-U031']);
        $this->actingAs($warehouse)->get($url)->assertOk()
            ->assertSeeText('Composición registrada')->assertSeeText('Pico 6 · 15 uds.')
            ->assertSeeText('Ubicación heredada')->assertSeeText('3,50')->assertDontSeeText('U031-OTRO-CLIENTE');
        $this->actingAs($customer)->get($url)->assertForbidden();
        $this->assertSame($before, $this->balances());
        $this->assertEquals($rowsBefore, DB::table('stock_pallets')->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_incomplete_or_contradictory_legacy_rows_preserve_the_signed_remainder(): void
    {
        $item = Item::factory()->create();
        $partial = $this->batch($item, ['peak_4' => 10]);
        $unknownCapacity = $this->batch($item);
        $contradiction = $this->batch($item);
        $deficit = $this->batch($item, ['quantity_units' => -40, 'warehouse_pallets' => '-0.25']);

        DB::table('stock_pallets')->where('id', $unknownCapacity->id)->update(['units_per_pallet' => 0]);
        DB::table('stock_pallets')->where('id', $contradiction->id)->update(['peak_5' => 300, 'peaks_count' => 2]);
        $before = $this->balances();

        $composition = StockPhysicalComposition::fromStockPallet($partial);
        $this->assertSame('partial', $composition->state);
        $this->assertSame(15, $composition->unassignedUnits);
        $this->assertSame([100, 100, 10], array_column(iterator_to_array($composition->positions()), 'units'));

        foreach ([$unknownCapacity, $contradiction, $deficit] as $batch) {
            $batch->refresh();
            $composition = StockPhysicalComposition::fromStockPallet($batch);
            $this->assertSame($batch->id === $deficit->id ? 'deficit' : 'unreconciled', $composition->state);
            $this->assertSame($batch->quantity_units, $composition->unassignedUnits);
            $this->assertSame([], iterator_to_array($composition->positions()));
            $this->assertSame($batch->warehouse_pallets, $composition->warehousePallets);
        }
        $this->assertSame($before, $this->balances());
    }

    public function test_confirmed_receipt_composition_uses_the_batch_and_keeps_the_original_ledger(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Bus::fake();
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        $receipt = GoodsReceipt::factory()->for($client)->create(['camion_propio' => true]);
        GoodsReceiptLine::factory()->for($receipt)->for($item)->create([
            'lot' => 'ENTRADA-U031', 'location_id' => null, 'quantity_units' => 225,
            'units_per_pallet' => 100, 'pallet_count' => 2, 'pico_units' => 25,
        ]);
        $warehouse = $this->user(Role::ALMACEN);
        $this->actingAs($warehouse)->patch(route('goods-receipts.confirm', $receipt))
            ->assertRedirect()->assertSessionHasNoErrors();

        $batch = StockPallet::query()->where('client_id', $client->id)->where('lot', 'ENTRADA-U031')->sole();
        $movement = InventoryMovement::query()->where('stock_pallet_id', $batch->id)
            ->where('movement_type', InventoryMovement::RECEIPT)->sole();
        $this->assertSame(225, (int) $movement->units_delta);
        $before = $this->balances();
        $ledgerBefore = $movement->getRawOriginal();
        $receiptBefore = $receipt->fresh()->getRawOriginal();
        $receiptLineBefore = $receipt->lines()->sole()->getRawOriginal();

        $this->put(route('items.update', $item), [
            'client_id' => $client->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'status' => $item->status,
            'units_per_pallet' => 100,
            'catalog' => ['packages' => [['name' => 'Embalaje posterior', 'units_per_pallet' => 300]]],
        ])->assertRedirect(route('items.index'))->assertSessionHasNoErrors();

        $this->assertSame($receiptBefore, $receipt->fresh()->getRawOriginal());
        $this->assertSame($receiptLineBefore, $receipt->lines()->sole()->getRawOriginal());
        $trace = app(LotTraceabilityService::class)->trace($client->id, 'ENTRADA-U031');
        $this->assertSame($receipt->id, $trace['receipt_lines']->sole()->goods_receipt_id);
        $this->assertSame([100, 100, 25], array_column(iterator_to_array($trace['stock_composition'][$batch->id]->positions()), 'units'));
        $this->assertSame($before, $this->balances());
        $this->assertSame($ledgerBefore, $movement->fresh()->getRawOriginal());
        $this->assertDatabaseCount('stock_pallets', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    private function batch(Item $item, array $attributes = []): StockPallet
    {
        return StockPallet::factory()->for($item)->create($attributes + [
            'lot' => 'LOTE-U031', 'location_text' => 'A1-01', 'quantity_units' => 225,
            'units_per_pallet' => 100, 'warehouse_pallets' => '3.50', 'peak_1' => 0,
        ]);
    }

    private function user(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::whereSlug($role)->firstOrFail())->create(['client_id' => $client?->id]);
    }

    private function balances(): array
    {
        $dimensions = ['client_id', 'item_id', 'lot', 'location_id', 'location_text', 'status', 'stock_category', 'active', 'units_per_pallet'];

        return DB::table('stock_pallets')->select($dimensions)
            ->selectRaw('SUM(quantity_units) AS units, SUM(full_pallets) AS full_pallets, SUM(peaks_count) AS peaks, SUM(warehouse_pallets) AS warehouse_pallets')
            ->groupBy($dimensions)->orderByRaw(implode(', ', $dimensions))->get()
            ->map(fn ($row) => (array) $row)->all();
    }
}
