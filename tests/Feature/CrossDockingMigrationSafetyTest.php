<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\StockReservation;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class CrossDockingMigrationSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_reversal_preserves_the_operation_key_of_a_single_receipt_link(): void
    {
        ['client' => $client, 'admin' => $admin, 'orders' => $orders, 'first' => $location] = PickingWaveFixture::make();
        $orderLine = $orders[0]->lines()->sole();
        $receipt = GoodsReceipt::factory()->for($client)->create([
            'status' => GoodsReceipt::STATUS_CONFIRMED,
            'received_at' => today(),
        ]);
        $receipt->lines()->create([
            'item_id' => $orderLine->item_id,
            'location_id' => $location->id,
            'sku' => $orderLine->sku,
            'description' => $orderLine->description,
            'quantity_units' => 7,
            'lot' => 'OM001-RETORNO',
            'pallet_count' => 0,
            'pico_units' => 0,
            'units_per_pallet' => 0,
        ]);
        app(GoodsReceiptStockApplicationService::class)->apply($receipt, $admin, (string) Str::uuid());
        $movement = InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)->sole();
        $reservation = StockReservation::query()->where('merchandise_request_line_id', $orderLine->id)->orderBy('id')->firstOrFail();
        $operation = (string) Str::uuid();
        DB::table('cross_dock_links')->insert([
            'merchandise_request_line_id' => $orderLine->id,
            'receipt_movement_id' => $movement->id,
            'stock_reservation_id' => $reservation->id,
            'created_by' => $admin->id,
            'quantity_units' => 7,
            'created_at' => now(),
            'operation_key' => $operation,
        ]);

        $migration = require database_path('migrations/2026_12_18_111000_allow_partial_cross_dock_receipts.php');
        $failure = null;
        try {
            $migration->down();
        } catch (RuntimeException $exception) {
            $failure = $exception->getMessage();
        }

        $this->assertNotNull($failure, 'La reversión debe conservar el UUID aunque solo exista una recepción vinculada.');
        $this->assertStringContainsString('claves de operación', $failure);

        $this->assertTrue(Schema::hasColumn('cross_dock_links', 'operation_key'));
        $this->assertDatabaseHas('cross_dock_links', [
            'merchandise_request_line_id' => $orderLine->id,
            'receipt_movement_id' => $movement->id,
            'operation_key' => $operation,
        ]);
    }
}
