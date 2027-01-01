<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\StockPallet;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsolidateStockBatchesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_reports_candidates_without_modifying_rows(): void
    {
        [$client, $item] = $this->makeLegacyRows();

        $this->artisan('wms:consolidate-stock-batches')
            ->expectsOutputToContain('ids=')
            ->expectsOutputToContain('Dry-run completado')
            ->assertSuccessful();

        $this->assertSame(3, StockPallet::query()->where('client_id', $client->id)->count());
        $this->assertSame(3, StockPallet::query()->where('item_id', $item->id)->where('active', true)->count());
    }

    public function test_command_consolidates_legacy_pallet_rows_into_one_batch(): void
    {
        [, $item] = $this->makeLegacyRows();

        $this->artisan('wms:consolidate-stock-batches --apply')
            ->expectsOutputToContain('Consolidacion completada correctamente.')
            ->assertSuccessful();

        $this->assertSame(1, StockPallet::query()->where('item_id', $item->id)->where('active', true)->count());
        $this->assertSame(2, StockPallet::query()->where('item_id', $item->id)->where('active', false)->count());
        $keeperId = StockPallet::query()->where('item_id', $item->id)->where('active', true)->value('id');
        $this->assertSame($keeperId, InventoryMovement::query()->where('idempotency_key', 'test:consolidation-reference')->value('stock_pallet_id'));

        $this->assertDatabaseHas('stock_pallets', [
            'item_id' => $item->id,
            'quantity_units' => 2500,
            'units_per_pallet' => 1000,
            'full_pallets' => 2,
            'peaks_count' => 1,
            'peak_1' => 500,
            'pallet_code' => null,
            'active' => true,
        ]);
    }

    public function test_a_peak_with_ledger_history_keeps_its_source_batch(): void
    {
        [, $item] = $this->makeLegacyRows(peakHistory: true);
        $tracedBatch = StockPallet::query()->where('item_id', $item->id)->where('peaks_count', 1)->sole();
        $movement = InventoryMovement::query()->where('idempotency_key', 'test:consolidation-reference')->sole();
        $this->artisan('wms:consolidate-stock-batches --apply')
            ->expectsOutputToContain('hay reservas o posiciones de pico trazadas')
            ->assertSuccessful();

        $this->assertSame(3, StockPallet::query()->where('item_id', $item->id)->where('active', true)->count());
        $this->assertSame($tracedBatch->id, $movement->fresh()->stock_pallet_id);
        $this->assertSame([1 => 500], $tracedBatch->fresh()->peakPositions());
    }

    /**
     * @return array{0: Client, 1: Item}
     */
    private function makeLegacyRows(bool $peakHistory = false): array
    {
        $this->seed(RoleSeeder::class);

        $client = Client::factory()->create();
        $item = Item::factory()->create([
            'client_id' => $client->id,
            'sku' => 'SKU-LEGACY',
            'units_per_pallet' => 1000,
        ]);
        $rows = collect();

        foreach ([1000, 1000, 500] as $index => $quantity) {
            $receipt = GoodsReceipt::factory()->create([
                'client_id' => $client->id,
                'supplier_id' => null,
            ]);

            $rows->push(StockPallet::query()->create([
                'client_id' => $client->id,
                'item_id' => $item->id,
                'goods_receipt_id' => $receipt->id,
                'location_text' => 'A1-01',
                'pallet_code' => 'GR-1-L1-P'.($index + 1),
                'lot' => 'LOT-CF1',
                'quantity_units' => $quantity,
                'units_per_pallet' => 1000,
                'received_at' => '2026-06-26',
                'status' => StockPallet::STATUS_AVAILABLE,
                'active' => true,
            ]));
        }

        InventoryMovement::query()->create([
            'uuid' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'idempotency_key' => 'test:consolidation-reference',
            'client_id' => $client->id,
            'item_id' => $item->id,
            'stock_pallet_id' => $rows[$peakHistory ? 2 : 1]->id,
            'movement_type' => InventoryMovement::RECEIPT,
            'source' => 'test',
            'units_delta' => $peakHistory ? 500 : 1000,
            'peaks_delta' => $peakHistory ? [500] : null,
            'full_pallets_delta' => $peakHistory ? 0 : 1,
            'warehouse_pallets_delta' => 1,
            'effective_at' => now(),
            'recorded_at' => now(),
            'created_at' => now(),
        ]);

        return [$client, $item];
    }
}
