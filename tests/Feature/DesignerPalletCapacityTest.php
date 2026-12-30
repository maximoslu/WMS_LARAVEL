<?php

namespace Tests\Feature;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\StockPallet;
use App\Services\GoodsDispatches\StockDispatchAllocationService;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Services\Stock\StockBatchRelocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\DesignerPalletFixture;
use Tests\TestCase;

class DesignerPalletCapacityTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_receipts_fill_a_lane_and_only_physical_dispatch_releases_space(): void
    {
        [$lane, $item, $actor] = DesignerPalletFixture::lane();
        $receipts = app(GoodsReceiptConfirmationService::class);
        $first = DesignerPalletFixture::receipt($lane, $item, 18);
        $receipts->confirm($first, $actor);

        $this->assertSame([24, 18, 0, 0, 6, 75], $this->numbers($lane));
        $capacity = app(OperationalCapacity::class);
        $choice = $capacity->recommend($lane->warehouse, $item, $capacity->receiptLoad($item, 60, pallets: 6))[0];
        $this->assertSame('eligible', $choice['status']);
        $this->assertStringContainsString('quedará sin plazas', $choice['message']);

        $second = DesignerPalletFixture::receipt($lane, $item, 6);
        $receipts->confirm($second, $actor);
        $this->assertSame([24, 24, 0, 0, 0, 100], $this->numbers($lane));
        $this->assertBlocked(fn () => $receipts->confirm($second, $actor), 'no puede generar stock dos veces');

        $extra = DesignerPalletFixture::receipt($lane, $item, 1);
        $this->assertBlocked(fn () => $receipts->confirm($extra, $actor), 'No quedan plazas suficientes');
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $extra->fresh()->status);
        $this->assertDatabaseMissing('inventory_movements', ['source_id' => $extra->id, 'movement_type' => InventoryMovement::RECEIPT]);

        $batch = $lane->stockPallets()->sole();
        $dispatch = GoodsDispatch::factory()->create(['client_id' => $item->client_id]);
        GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create([
            'stock_pallet_id' => $batch->id, 'units_per_pallet' => 10, 'loaded_pallets' => 2,
            'loaded_partial_units' => 0, 'lot' => $batch->lot,
        ]);
        $this->assertSame([24, 24, 0, 0, 0, 100], $this->numbers($lane));
        DB::transaction(fn () => app(StockDispatchAllocationService::class)->apply($dispatch, $actor));
        $this->assertSame([24, 22, 0, 0, 2, 91], $this->numbers($lane));

        $receipts->confirm($extra, $actor);
        $this->assertSame([24, 23, 0, 0, 1, 95], $this->numbers($lane));
    }

    public function test_unverified_history_is_pending_and_active_grouped_pallet_labels_count_physical_pieces_once(): void
    {
        [$lane, $item, $actor] = DesignerPalletFixture::lane();
        $receipts = app(GoodsReceiptConfirmationService::class);
        $unverified = DesignerPalletFixture::receipt($lane, $item, 3, counted: false);
        $this->assertBlocked(fn () => $receipts->confirm($unverified, $actor), 'Acredita los palés');

        $legacy = StockPallet::factory()->for($item)->for($lane)->create([
            'quantity_units' => 30, 'units_per_pallet' => 10, 'peak_1' => 0,
        ]);
        $this->assertSame([24, null, 0, 0, null, null], $this->numbers($lane));
        $this->assertBlocked(fn () => $receipts->confirm(DesignerPalletFixture::receipt($lane, $item, 1), $actor), 'Acredita los palés');

        $unit = LogisticUnit::query()->create([
            'code' => 'WMS-00000000000000000001', 'client_id' => $item->client_id, 'stock_pallet_id' => $legacy->id,
            'status' => LogisticUnit::ACTIVE, 'kind' => 'grouped', 'contents' => ['pieces' => array_fill(0, 2, ['quantity' => 10, 'slot' => 0])],
            'operation_key' => (string) Str::uuid(), 'operation_index' => 0, 'operation_fingerprint' => hash('sha256', 'active'),
        ]);
        LogisticUnit::query()->create([
            'code' => 'WMS-00000000000000000002', 'client_id' => $item->client_id, 'stock_pallet_id' => $legacy->id,
            'status' => LogisticUnit::RETIRED, 'kind' => 'pallet', 'contents' => ['pieces' => [['quantity' => 10, 'slot' => 0]]],
            'operation_key' => (string) Str::uuid(), 'operation_index' => 0, 'operation_fingerprint' => hash('sha256', 'retired'),
        ]);
        $this->assertSame([24, null, 2, 0, null, null], $this->numbers($lane));
        $unit->update(['contents' => ['pieces' => array_fill(0, 3, ['quantity' => 10, 'slot' => 0])]]);
        $this->assertSame([24, 3, 3, 0, 21, 12], $this->numbers($lane));
    }

    public function test_grouped_incoming_hold_counts_two_without_counting_outgoing_reservations(): void
    {
        [$lane, $item, $actor] = DesignerPalletFixture::lane();
        $source = Location::factory()->for($lane->warehouse)->create();
        $receipts = app(GoodsReceiptConfirmationService::class);
        $receipts->confirm(DesignerPalletFixture::receipt($lane, $item, 18), $actor);
        $incoming = DesignerPalletFixture::receipt($source, $item, 2);
        $receipts->confirm($incoming, $actor);

        $task = OperationalTask::query()->create([
            'client_id' => $item->client_id, 'warehouse_id' => $lane->warehouse_id, 'created_by' => $actor->id,
            'kind' => 'ubicacion', 'source_type' => 'putaway', 'source_id' => $incoming->id, 'occurrence' => 'receipt',
            'creation_key' => (string) Str::uuid(), 'priority' => 3, 'status' => OperationalTask::IN_PROGRESS, 'version' => 1,
        ]);
        $sourceBatch = $source->stockPallets()->sole();
        $unit = LogisticUnit::query()->create([
            'code' => 'WMS-00000000000000000003', 'client_id' => $item->client_id, 'stock_pallet_id' => $sourceBatch->id,
            'status' => LogisticUnit::ACTIVE, 'kind' => 'grouped', 'contents' => ['pieces' => array_fill(0, 2, ['quantity' => 10, 'slot' => 0])],
            'operation_key' => (string) Str::uuid(), 'operation_index' => 0, 'operation_fingerprint' => hash('sha256', 'hold'),
        ]);
        DB::table('stock_putaways')->insert([
            'operational_task_id' => $task->id, 'held_location_id' => $lane->id, 'origin_location_id' => $source->id,
            'logistic_unit_id' => $unit->id,
            'receipt_movement_id' => InventoryMovement::query()->where('stock_pallet_id', $sourceBatch->id)->sole()->id,
        ]);
        $order = MerchandiseRequest::factory()->create(['client_id' => $item->client_id]);
        DB::table('stock_reservations')->insert(['client_id' => $item->client_id, 'merchandise_request_id' => $order->id,
            'stock_pallet_id' => $lane->stockPallets()->sole()->id, 'remaining_units' => 100]);

        $this->assertSame([24, 18, 0, 2, 4, 75], $this->numbers($lane));
        $pallets = app(PalletCapacity::class);
        $own = $pallets->read([$lane->id], exceptHold: $task->id)[$lane->id];
        $this->assertSame(0, $own['committed']);
        $this->assertSame(6, $own['available']);

        $own['max'] = 19;
        $own['available'] = 1;
        $this->assertSame('insufficient_capacity', $pallets->restriction($own, incoming: 2)['reason']);
    }

    public function test_splits_and_whole_moves_validate_the_same_limit_and_allow_overoccupied_stock_to_leave(): void
    {
        [$lane, $item, $actor] = DesignerPalletFixture::lane();
        $source = Location::factory()->for($lane->warehouse)->create();
        $receipts = app(GoodsReceiptConfirmationService::class);
        $receipts->confirm(DesignerPalletFixture::receipt($lane, $item, 23), $actor);
        $receipts->confirm(DesignerPalletFixture::receipt($source, $item, 2, lot: 'LOT-2'), $actor);
        $batch = $source->stockPallets()->sole();
        $transfer = app(StockBatchRelocationService::class);
        $this->assertBlocked(fn () => DB::transaction(fn () => $transfer->lockForRelocation($batch->id, $lane)), 'No quedan plazas suficientes');

        DB::transaction(fn () => $transfer->splitFullPallets($batch->id, [['location' => $lane, 'pallets' => 1, 'error_key' => 'allocations']], $actor));
        $this->assertSame([24, 24, 0, 0, 0, 100], $this->numbers($lane));
        $this->assertSame(1, $source->stockPallets()->sole()->evidencedPallets());

        $setting = LocationCapacitySetting::query()->findOrFail($lane->id);
        $facts = $setting->facts;
        $facts['logistic_units']['value'] = 22;
        $setting->update(['facts' => $facts]);
        $this->assertSame([22, 24, 0, 0, 0, 109], $this->numbers($lane));

        $outgoing = $lane->stockPallets()->where('lot', 'LOT-1')->sole();
        DB::transaction(function () use ($transfer, $source, $outgoing): void {
            $locked = $transfer->lockForRelocation($outgoing->id, $source);
            $locked->update(['location_id' => $source->id, 'location_text' => $source->code]);
        });
        $this->assertSame([22, 1, 0, 0, 21, 4], $this->numbers($lane));
        $this->assertSame(23, $outgoing->fresh()->evidencedPallets());
    }

    private function numbers(Location $lane): array
    {
        $row = app(PalletCapacity::class)->read([$lane->id])->get($lane->id);

        return [$row['max'], $row['occupied'], $row['identified'], $row['committed'], $row['available'], $row['percent']];
    }

    private function assertBlocked(callable $operation, string $reason): void
    {
        try {
            $operation();
            $this->fail('Se admitió stock que debía rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($reason, array_values($exception->errors())[0][0]);
        }
    }
}
