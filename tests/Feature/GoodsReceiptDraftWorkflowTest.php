<?php

namespace Tests\Feature;

use App\Jobs\ProcessGoodsReceiptDocumentNotificationsJob;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\PalletCapacity;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GoodsReceiptDraftWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_capture_resumes_one_empty_draft_without_notifying_or_creating_stock(): void
    {
        [$actor, $client] = $this->fixture();
        Storage::fake('local');
        Queue::fake();
        $request = [
            'receipt_flow' => 1, 'receipt_step' => 2, 'submission_token' => (string) Str::uuid(),
            'client_id' => $client->id, 'received_at' => '2026-12-30', 'document_date' => '2026-12-29',
            'receipt_number' => 'LAB-INC005-001',
        ];
        $this->actingAs($actor)->post(route('goods-receipts.store'), $request + [
            'document' => UploadedFile::fake()->createWithContent('albaran.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();

        $receipt = GoodsReceipt::query()->sole();
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->status);
        $this->assertSame(GoodsReceipt::AI_STATUS_PENDING, $receipt->ai_status);
        $this->assertSame('2026-12-30', $receipt->received_at->toDateString());
        $this->assertSame('2026-12-29', $receipt->document_date->toDateString());
        Storage::disk('local')->assertExists($receipt->document_path);
        $this->post(route('goods-receipts.store'), $request + ['start_capture' => 1])
            ->assertRedirect(route('goods-receipts.edit', [$receipt, 'step' => 1, 'capture' => 1]));
        $this->get(route('goods-receipts.index', ['status' => 'draft']))->assertOk()->assertSee('LAB-INC005-001');
        $this->get(route('goods-receipts.edit', [$receipt, 'step' => 1]))->assertOk()->assertViewHas('receiptStep', 1);
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('goods_receipt_lines', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        Queue::assertNotPushed(ProcessGoodsReceiptDocumentNotificationsJob::class);
    }

    public function test_draft_does_not_create_new_articles_and_requires_complete_lines_before_confirmation(): void
    {
        [$actor, $client] = $this->fixture();
        $receipt = GoodsReceipt::factory()->for($client)->create(['created_by' => $actor->id, 'supplier_id' => null]);
        $request = ['receipt_flow' => 1, 'receipt_step' => 2, 'client_id' => $client->id];

        $this->actingAs($actor)->put(route('goods-receipts.update', $receipt), $request + [
            'lines' => [['sku' => 'PENDIENTE-005', 'description' => 'Propuesta de ensayo']],
        ])->assertRedirect(route('goods-receipts.edit', [$receipt, 'step' => 2]))->assertSessionHasNoErrors();
        $this->assertSame('PENDIENTE-005', $receipt->lines()->sole()->sku);
        $this->assertNull($receipt->lines()->sole()->item_id);
        $this->assertDatabaseMissing('items', ['sku' => 'PENDIENTE-005']);

        $this->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasErrors('goods_receipt');
        $this->assertDatabaseMissing('items', ['sku' => 'PENDIENTE-005']);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $receipt->fresh()->status);
    }

    public function test_confirmation_preserves_distributed_stock_and_scopes_unlocated_batches_by_warehouse(): void
    {
        [$actor, $client] = $this->fixture();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 10]);
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'INC005-A', 'active' => true]);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['code' => 'INC005-B', 'active' => true]);
        $lane = Location::factory()->for($warehouse)->create(['code' => 'N23-CALLE-1']);
        LocationCapacitySetting::query()->create(['location_id' => $lane->id, 'version' => 1, 'facts' => [
            'logistic_units' => ['status' => 'accredited', 'source' => 'designer', 'value' => 1],
        ]]);
        $receipt = GoodsReceipt::factory()->for($client)->create(['created_by' => $actor->id, 'supplier_id' => null]);
        $line = ['item_id' => $item->id, 'lot' => 'LAB-INC005', 'units_per_pallet' => 10, 'pallet_count' => 1, 'quantity_units' => 10];
        $data = ['receipt_flow' => 1, 'receipt_step' => 3, 'client_id' => $client->id, 'notify_on_confirmation' => 0, 'lines' => [
            $line + ['location_id' => $lane->id, 'physical_pallet_count' => 1],
            $line + ['unlocated_warehouse_id' => $warehouse->id, 'observed_pallet_count' => 1],
            $line + ['unlocated_warehouse_id' => $otherWarehouse->id],
        ]];

        $this->actingAs($actor)->put(route('goods-receipts.update', $receipt), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasNoErrors();
        $this->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasErrors('goods_receipt');
        $this->assertSame(GoodsReceipt::STATUS_CONFIRMED, $receipt->fresh()->status);
        $this->assertSame(30, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertSame(1, StockPallet::query()->where('location_id', $lane->id)->sole()->evidencedPallets());
        foreach ([$warehouse, $otherWarehouse] as $site) {
            $stock = StockPallet::query()->where('unlocated_warehouse_id', $site->id)->sole();
            $this->assertNull($stock->location_id);
            $this->assertSame(10, $stock->quantity_units);
        }
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertSame(30, (int) InventoryMovement::query()->sum('units_delta'));
    }

    public function test_receipt_permissions_and_inactive_destinations_are_rechecked_before_posting(): void
    {
        [$actor, $client] = $this->fixture();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 10]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $receipt = GoodsReceipt::factory()->for($client)->create(['created_by' => $actor->id, 'supplier_id' => null]);
        $outsider = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->for(Client::factory())->create();
        $this->actingAs($outsider)->get(route('goods-receipts.edit', $receipt))->assertNotFound();
        $this->actingAs($actor)->put(route('goods-receipts.update', $receipt), [
            'receipt_flow' => 1, 'client_id' => $client->id, 'lines' => [[
                'item_id' => $item->id, 'quantity_units' => 10, 'units_per_pallet' => 10, 'pallet_count' => 1,
                'unlocated_warehouse_id' => $warehouse->id,
            ]],
        ])->assertSessionHasNoErrors();
        $warehouse->update(['active' => false]);
        $this->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasErrors('goods_receipt');
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_shared_receipt_destinations_ignore_previous_stock_but_preserve_explicit_ownership(): void
    {
        [$actor, $client] = $this->fixture();
        $otherClient = Client::factory()->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 190]);
        $otherItem = Item::factory()->for($otherClient)->create(['units_per_pallet' => 190]);
        $shared = Warehouse::factory()->create(['client_id' => null, 'code' => 'INC0051-A', 'active' => true]);
        $sharedWithoutLocations = Warehouse::factory()->create(['client_id' => null, 'code' => 'INC0051-B', 'active' => true]);
        $foreign = Warehouse::factory()->for($otherClient)->create(['code' => 'INC0051-C', 'active' => true]);
        $inactive = Warehouse::factory()->for($client)->create(['code' => 'INC0051-D', 'active' => false]);
        $lane = Location::factory()->for($shared)->create(['code' => 'A-1', 'active' => true]);
        $foreignLane = Location::factory()->for($foreign)->create(['code' => 'C-1', 'active' => true]);
        StockPallet::factory()->for($otherClient)->for($otherItem)->for($lane)->create(['quantity_units' => 190]);
        StockPallet::factory()->for($otherClient)->for($otherItem)->create([
            'location_id' => null, 'unlocated_warehouse_id' => $sharedWithoutLocations->id, 'quantity_units' => 190,
        ]);
        $receipt = GoodsReceipt::factory()->for($client)->create(['created_by' => $actor->id, 'supplier_id' => null]);
        $response = $this->actingAs($actor)->get(route('goods-receipts.edit', [$receipt, 'step' => 2]))->assertOk();

        $this->assertEqualsCanonicalizing([$shared->id, $sharedWithoutLocations->id], $response->viewData('warehouseOptions')->modelKeys());
        $this->assertSame([$lane->id], $response->viewData('locations')->pluck('id')->all());
        $this->assertSame([$client->id, $otherClient->id], collect($response->viewData('locationClientOptions')[$lane->id])->sort()->values()->all());

        $payload = ['receipt_flow' => 1, 'receipt_step' => 3, 'client_id' => $client->id, 'notify_on_confirmation' => 0];
        $line = ['item_id' => $item->id, 'lot' => 'INC0051-CARGA', 'units_per_pallet' => 190, 'pallet_count' => 1, 'quantity_units' => 190];
        $this->put(route('goods-receipts.update', $receipt), $payload + ['lines' => [
            $line + ['location_id' => $foreignLane->id],
            $line + ['unlocated_warehouse_id' => $foreign->id],
            $line + ['unlocated_warehouse_id' => $inactive->id],
            $line + ['location_id' => $lane->id, 'unlocated_warehouse_id' => $sharedWithoutLocations->id],
        ]])->assertSessionHasErrors(['lines.0.location_id', 'lines.1.unlocated_warehouse_id', 'lines.2.unlocated_warehouse_id', 'lines.3.unlocated_warehouse_id']);
        $this->assertDatabaseCount('goods_receipt_lines', 0);
        $this->assertDatabaseMissing('stock_pallets', ['item_id' => $item->id]);

        $this->put(route('goods-receipts.update', $receipt), $payload + ['lines' => [
            $line + ['location_id' => $lane->id],
            $line + ['unlocated_warehouse_id' => $sharedWithoutLocations->id],
        ]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('goods_receipt_lines', 2);
        $this->assertDatabaseMissing('stock_pallets', ['item_id' => $item->id]);
        $this->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasNoErrors();

        $received = StockPallet::query()->where('item_id', $item->id)->get();
        $this->assertSame(380, (int) $received->sum('quantity_units'));
        $this->assertSame($lane->id, $received->sole(fn (StockPallet $batch) => $batch->location_id !== null)->location_id);
        $this->assertSame($sharedWithoutLocations->id, $received->sole(fn (StockPallet $batch) => $batch->location_id === null)->unlocated_warehouse_id);
        $this->assertSame(380, (int) StockPallet::query()->where('item_id', $otherItem->id)->sum('quantity_units'));
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    #[DataProvider('realPalletDistributions')]
    public function test_receipt_uses_accredited_supports_and_preserves_every_peak(int $total, int $full, array $peaks, int $supports, bool $fromTotal): void
    {
        [$actor, $client] = $this->fixture();
        $superadmin = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 1000]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $lane = Location::factory()->for($warehouse)->create(['code' => 'INC0052-CALLE']);
        $locationCapacity = LocationCapacitySetting::query()->create(['location_id' => $lane->id, 'version' => 1, 'facts' => [
            'logistic_units' => ['status' => 'accredited', 'source' => 'designer', 'value' => $supports + 1],
        ]]);
        $receipt = GoodsReceipt::factory()->for($client)->create(['created_by' => $actor->id, 'supplier_id' => null]);
        $header = ['receipt_flow' => 1, 'receipt_step' => 3, 'client_id' => $client->id, 'notify_on_confirmation' => 0];
        $line = ['item_id' => $item->id, 'lot' => 'INC0052-LOTE', 'location_id' => $lane->id,
            'units_per_pallet' => 1000, 'pallet_count' => $full];
        foreach ($peaks as $index => $units) {
            $line['peak_'.($index + 1)] = $units;
        }
        if ($fromTotal) {
            $line['quantity_units'] = $total;
        }

        $this->actingAs($actor)->put(route('goods-receipts.update', $receipt), $header + ['lines' => [
            array_replace($line, ['quantity_units' => $total + 1, 'physical_pallet_count' => $supports]),
        ]])->assertSessionHasErrors(['lines.0.quantity_units', 'lines.0.physical_pallet_count']);
        $this->put(route('goods-receipts.update', $receipt), $header + ['lines' => [
            $line + ['physical_pallet_count' => $full],
        ]])->assertSessionHasErrors('lines.0.physical_pallet_count');

        $this->put(route('goods-receipts.update', $receipt), $header + ['lines' => [
            $line + ['observed_pallet_count' => $supports],
        ]])->assertSessionHasNoErrors();
        $this->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasErrors('goods_receipt');
        $this->assertDatabaseCount('stock_pallets', 0);

        $this->put(route('goods-receipts.update', $receipt), $header + ['lines' => [
            $line + ['physical_pallet_count' => $supports],
        ]])->assertSessionHasNoErrors();
        $this->patch(route('goods-receipts.confirm', $receipt))->assertSessionHasNoErrors();
        $received = $receipt->lines()->sole();
        $this->assertSame($total, $received->quantity_units);
        $this->assertSame($full, $received->pallet_count);
        $this->assertSame($peaks, $received->peakUnits());
        $this->assertSame($supports, $received->physical_pallet_count);
        $batch = StockPallet::query()->sole();
        $this->assertSame($total, $batch->quantity_units);
        $this->assertSame($full, $batch->full_pallets);
        $this->assertSame(count($peaks), $batch->peaks_count);
        $this->assertSame($peaks, array_values($batch->peakPositions()));
        $this->assertNull($batch->evidencedPallets());
        $this->assertSame($supports, $batch->evidencedPallets(allowPeaks: true));

        $extra = GoodsReceipt::factory()->for($client)->create(['created_by' => $actor->id, 'supplier_id' => null]);
        $this->put(route('goods-receipts.update', $extra), $header + ['lines' => [[
            'item_id' => $item->id, 'lot' => 'INC0052-LOTE', 'location_id' => $lane->id,
            'units_per_pallet' => 1000, 'pallet_count' => 1, 'quantity_units' => 1000, 'physical_pallet_count' => 1,
        ]]])->assertSessionHasNoErrors();
        $locationCapacity->update(['facts' => ['logistic_units' => ['status' => 'accredited', 'source' => 'designer', 'value' => $supports]]]);
        $this->patch(route('goods-receipts.confirm', $extra))->assertSessionHasErrors('goods_receipt');
        $locationCapacity->update(['facts' => ['logistic_units' => ['status' => 'accredited', 'source' => 'designer', 'value' => $supports + 1]]]);
        $this->patch(route('goods-receipts.confirm', $extra))->assertSessionHasNoErrors();
        $this->assertSame($supports + 1, app(PalletCapacity::class)->read([$lane->id])->get($lane->id)['occupied']);

        $this->actingAs($superadmin)->delete(route('goods-receipts.destroy', $extra))->assertSessionHasNoErrors();
        $this->assertSame($supports, app(PalletCapacity::class)->read([$lane->id])->get($lane->id)['occupied']);
        $this->assertSame($total, $batch->fresh()->quantity_units);
        $this->actingAs($superadmin)->delete(route('goods-receipts.destroy', $receipt))->assertSessionHasNoErrors();
        $this->assertSame(0, app(PalletCapacity::class)->read([$lane->id])->get($lane->id)['occupied']);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertSame(0, (int) InventoryMovement::query()->sum('units_delta'));
        $this->assertSame(0, (int) InventoryMovement::query()->sum('warehouse_pallets_delta'));
    }

    public static function realPalletDistributions(): array
    {
        return [
            '11.000 unidades, 10 completos y 2 picos independientes' => [11000, 10, [500, 500], 12, true],
            '12 completos, 2 picos independientes y 13.000 unidades' => [13000, 12, [500, 500], 14, false],
            'dos picos compartiendo un soporte' => [13000, 12, [500, 500], 13, true],
            'cuatro picos que suman dos palés completos' => [12000, 10, [500, 500, 500, 500], 12, true],
            'once picos en posiciones históricas y ampliadas' => [15500, 10, array_fill(0, 11, 500), 16, true],
        ];
    }

    private function fixture(): array
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $actor = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create(['client_id' => null]);

        return [$actor, Client::factory()->create()];
    }
}
