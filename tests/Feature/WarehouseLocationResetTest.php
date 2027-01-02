<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DecaDocument;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\GoodsDispatches\StockDispatchAllocationService;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Stock\StockAvailability;
use App\Services\WarehouseVisual\WarehouseLocationReset;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WarehouseLocationResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_from_plan_retires_old_ids_and_preserves_every_other_inventory_field_and_warehouse(): void
    {
        [$manager, $site, $location, $batch, $item] = $this->nave();
        $other = Warehouse::factory()->create(['code' => 'N19', 'client_id' => $site->client_id]);
        $otherLocation = Location::factory()->for($other)->create(['code' => $location->code]);
        $otherBatch = StockPallet::factory()->for($item)->create(['location_id' => $otherLocation->id]);
        $otherBefore = $otherBatch->fresh()->getRawOriginal();
        $before = $batch->fresh()->getRawOriginal();

        $this->actingAs($manager)->get(route('warehouse-designer.show', $site->id))
            ->assertOk()->assertSee('Reiniciar ubicaciones');
        $draft = $this->savePlan($site);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertOk()->assertJsonPath('stock', 1)->assertJsonPath('defaults', 1)
            ->assertJsonPath('retire.0', 'N23U1')->assertJsonPath('create.0', 'N23U1')->assertJsonCount(0, 'blockers')->json();
        $this->assertSame($location->id, $batch->fresh()->location_id);
        $this->assertSame(0, WarehousePlanRevision::query()->where('scenario', WarehouseLocationReset::BACKUP)->count());

        $response = $this->reset($site, $preview['token'])->assertOk()
            ->assertJsonPath('unlocated', 1)->assertJsonPath('retired', 1)->assertJsonPath('created', 1);
        $fresh = $batch->fresh();
        $columns = ['location_id', 'location_text', 'unlocated_warehouse_id'];
        $this->assertEquals(Arr::except($before, $columns), Arr::except($fresh->getRawOriginal(), $columns));
        $this->assertNull($fresh->location_id);
        $this->assertNull($fresh->location_text);
        $this->assertSame($site->id, $fresh->unlocatedWarehouse->id);
        $this->assertTrue(StockPallet::query()->inWarehouse($site->id)->whereKey($batch->id)->exists());
        $this->assertFalse(StockPallet::query()->inWarehouse($other->id)->whereKey($batch->id)->exists());
        $this->assertEquals($otherBefore, $otherBatch->fresh()->getRawOriginal());
        $this->assertFalse($location->fresh()->active);
        $this->assertSame('N23U1', $location->fresh()->code);
        $this->assertTrue($location->fresh()->retired());
        $new = $site->locations()->sole();
        $this->assertNotSame($location->id, $new->id);
        $this->assertSame($location->code, $new->code);
        $this->assertNull($item->fresh()->default_location_id);
        $this->assertDatabaseHas('inventory_movements', [
            'stock_pallet_id' => $batch->id, 'movement_type' => InventoryMovement::TRANSFER, 'units_delta' => 0,
            'from_location_id' => $location->id, 'to_location_id' => null, 'to_warehouse_id' => $site->id,
        ]);
        $this->getJson($this->route('state', $site))->assertJsonPath('document.objects.0.x', $draft['objects'][0]['x'])
            ->assertJsonPath('document.links.0.location_id', $new->id);
        $this->getJson(route('warehouse-visual.map', $site->id).'?scenario=__reinicio_ubicaciones')->assertNotFound();
        $this->getJson(route('warehouse-visual.map', $site->id))->assertJsonCount(0, 'scenarios');
        $backup = WarehousePlanRevision::query()->findOrFail($response->json('backup'));
        $payload = json_decode(Crypt::decryptString($backup->geometry['payload']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($location->id, $payload['stock'][0]['location_id']);
        $this->assertEquals(Arr::except($before, 'unlocated_warehouse_id'), Arr::except($payload['stock'][0], 'unlocated_warehouse_id'));
        $this->assertSame($manager->id, $backup->created_by);
        $this->reset($site, $preview['token'])->assertConflict();
        $this->patch(route('locations.toggle-active', $location), [])->assertStatus(409);
    }

    public function test_sealed_backup_recovers_original_links_and_stock_in_the_isolated_database(): void
    {
        [$manager, $site, $location, $batch, $item] = $this->nave();
        $this->actingAs($manager);
        $before = $batch->fresh()->getRawOriginal();
        $this->savePlan($site);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])->assertOk()->json();
        $result = $this->reset($site, $preview['token'])->assertOk()->json();

        $this->artisan('wms:locations:recover', ['reference' => $result['backup']])->assertSuccessful();
        $this->assertNull($batch->fresh()->location_id);
        $this->artisan('wms:locations:recover', ['reference' => $result['backup'], '--apply' => true])->assertSuccessful();
        $this->assertSame($location->id, $site->locations()->sole()->id);
        $this->assertSame($location->id, $item->fresh()->default_location_id);
        $this->assertEquals($before, $batch->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertSame(0, (int) InventoryMovement::query()->sum('units_delta'));
        $this->artisan('wms:locations:recover', ['reference' => $result['backup'], '--apply' => true])->assertFailed();
    }

    public function test_later_keeps_the_designed_geometry_and_publication_creates_new_locations(): void
    {
        [$manager, $site, $location, $batch] = $this->nave();
        $this->actingAs($manager);
        $this->savePlan($site);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'later', 'version' => 1])
            ->assertOk()->assertJsonCount(0, 'create')->json();
        $this->reset($site, $preview['token'], 'later')->assertOk()->assertJsonPath('created', 0);
        $this->assertFalse($site->locations()->exists());
        $state = $this->getJson($this->route('state', $site))->assertJsonCount(1, 'document.objects')
            ->assertJsonCount(0, 'document.links')->json();
        $review = $this->postJson($this->route('preview', $site), ['document' => $state['document']])
            ->assertOk()->assertJsonCount(0, 'conflicts')->assertJsonCount(1, 'new')->assertJsonPath('already_published', false)->json();
        $this->postJson($this->route('publish', $site), ['version' => $state['version'], 'token' => $review['token'], 'confirmed' => true])
            ->assertOk()->assertJsonPath('created', 1);
        $this->assertNull($batch->fresh()->location_id);
        $this->assertSame($site->id, $batch->fresh()->unlocated_warehouse_id);
        $this->assertTrue($location->fresh()->retired());
        $this->expectException(QueryException::class);
        DB::table('stock_pallets')->where('id', $batch->id)->update(['location_id' => $location->id]);
    }

    public function test_rechecks_preview_preserves_active_reservations_and_forbids_non_superadministration(): void
    {
        [$manager, $site, $location, $batch] = $this->nave();
        $admin = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail()->id, 'client_id' => null]);
        OperationalTaskScope::query()->create(['user_id' => $admin->id, 'warehouse_id' => $site->id, 'client_id' => $site->client_id, 'enabled' => true]);
        $this->actingAs($admin)->get(route('warehouse-designer.show', $site->id))
            ->assertForbidden();
        $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])->assertForbidden();
        $this->reset($site, str_repeat('0', 64))->assertForbidden();

        $this->actingAs($manager);
        $this->savePlan($site);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])->assertOk()->json();
        $order = MerchandiseRequest::factory()->create(['client_id' => $site->client_id]);
        $line = MerchandiseRequestLine::factory()->create(['merchandise_request_id' => $order->id, 'item_id' => $batch->item_id]);
        $reservation = StockReservation::query()->create(['client_id' => $site->client_id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $line->id, 'stock_pallet_id' => $batch->id, 'remaining_units' => 1]);
        $before = $reservation->fresh()->getRawOriginal();
        $availability = app(StockAvailability::class)->forBatches([$batch])->get($batch->id);
        $this->reset($site, $preview['token'])->assertConflict();
        $review = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertOk()->assertJsonPath('impact.reservations', 1)->assertJsonCount(0, 'blockers')->json();
        $this->reset($site, $review['token'], confirmed: false)->assertUnprocessable();
        $this->assertSame($location->id, $batch->fresh()->location_id);
        $this->assertDatabaseCount('warehouse_plan_revisions', 1);
        $this->reset($site, $review['token'])->assertOk();
        $this->assertSame($before, $reservation->fresh()->getRawOriginal());
        $this->assertSame($site->id, $batch->fresh()->unlocated_warehouse_id);
        $this->assertSame($availability, app(StockAvailability::class)->forBatches([$batch->fresh()])->get($batch->id));
    }

    public function test_blocks_open_receipts_linked_to_the_warehouse_and_checks_the_confirmation(): void
    {
        [$manager, $site, $location, $batch] = $this->nave();
        $this->actingAs($manager);
        $this->savePlan($site);
        $receipt = GoodsReceipt::factory()->create(['client_id' => $site->client_id, 'status' => GoodsReceipt::STATUS_DRAFT]);
        $other = Warehouse::factory()->for($site->client)->create(['code' => 'N38']);
        $foreign = Location::factory()->for($other)->create(['code' => $location->code]);
        GoodsReceiptLine::factory()->create(['goods_receipt_id' => $receipt->id, 'location_id' => $foreign->id]);
        GoodsReceiptLine::factory()->create(['goods_receipt_id' => $receipt->id, 'location_id' => null, 'unlocated_warehouse_id' => $site->id]);
        $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertOk()->assertJsonCount(0, 'blockers');
        GoodsReceiptLine::factory()->create(['goods_receipt_id' => $receipt->id, 'location_id' => $location->id]);
        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertOk()->assertJsonPath('blockers.Entradas pendientes con destino en la selección', 1)->json();
        $this->reset($site, $preview['token'])->assertUnprocessable();
        $this->postJson($this->route('reset', $site), [
            'mode' => 'plan', 'version' => 1, 'token' => $preview['token'],
            'confirmation' => 'N19', 'exclusive_window' => true,
        ])->assertUnprocessable()->assertJsonPath('message', 'El código de confirmación no coincide con esta nave.');
        $this->assertSame($location->id, $batch->fresh()->location_id);
        $this->assertTrue($location->fresh()->active);
    }

    public function test_reset_invalidates_only_its_nave_dispatch_instructions_and_preserves_pending_demand(): void
    {
        [$manager, $site, $location, $batch, $item] = $this->nave();
        $this->actingAs($manager);
        $dispatch = GoodsDispatch::factory()->create(['client_id' => $site->client_id, 'created_by' => $manager->id]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create(['stock_pallet_id' => $batch->id, 'requested_units' => 80]);
        $task = OperationalTask::query()->create([
            'client_id' => $site->client_id, 'warehouse_id' => $site->id, 'created_by' => $manager->id,
            'kind' => 'preparacion', 'source_type' => 'dispatch', 'source_id' => $dispatch->id,
            'occurrence' => 'LAB-INC004', 'creation_key' => (string) Str::uuid(), 'priority' => 3,
            'status' => OperationalTask::PENDING, 'version' => 1,
        ]);
        $other = Warehouse::factory()->for($site->client)->create(['code' => 'N38']);
        $foreign = Location::factory()->for($other)->create(['code' => $location->code]);
        $foreignBatch = StockPallet::factory()->for($item)->for($foreign, 'location')->create();
        GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create(['stock_pallet_id' => $foreignBatch->id]);
        $foreignTask = OperationalTask::query()->create(array_replace($task->getAttributes(), [
            'id' => null, 'warehouse_id' => $other->id, 'creation_key' => (string) Str::uuid(),
        ]));
        $foreignBefore = $foreignTask->fresh()->getRawOriginal();
        $foreignStockBefore = $foreignBatch->fresh()->getRawOriginal();

        $this->savePlan($site);
        $review = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertOk()->assertJsonPath('impact.tasks', 1)->assertJsonCount(0, 'blockers')->json();
        $this->reset($site, $review['token'])->assertOk();
        $this->assertSame(OperationalTask::INCIDENT, $task->fresh()->status);
        $this->assertSame(2, $task->fresh()->version);
        $this->assertSame('location_retirement', $task->events()->sole()->action);
        $this->assertSame($foreignBefore, $foreignTask->fresh()->getRawOriginal());
        $this->assertSame($foreignStockBefore, $foreignBatch->fresh()->getRawOriginal());
        $this->assertFalse($foreignTask->events()->exists());
        $this->assertSame(GoodsDispatch::STATUS_DRAFT, $dispatch->fresh()->status);
        $this->assertSame(80, $line->fresh()->requested_units);
        $this->assertSame(80, $batch->fresh()->quantity_units);
        $this->assertTrue($location->fresh()->retired());
        $this->assertTrue($dispatch->hasPendingPlacementStock());
    }

    public function test_pending_placement_preserves_origin_for_physical_dispatch_and_historical_balance_repair(): void
    {
        [$manager, $site, , $batch, $item] = $this->nave();
        $batch->update([
            'location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $site->id, 'warehouse_pallets' => 2,
            'full_pallets' => 2, 'quantity_units' => 80, 'units_per_pallet' => 40,
            'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create(['client_id' => $site->client_id, 'created_by' => $manager->id]);
        GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create([
            'stock_pallet_id' => $batch->id, 'requested_units' => 40, 'units_per_pallet' => 40, 'loaded_pallets' => 1,
        ]);
        $allocation = app(StockDispatchAllocationService::class);
        $this->assertTrue($dispatch->hasPendingPlacementStock());
        DB::transaction(fn () => $allocation->apply($dispatch));
        $this->assertSame(40, $batch->refresh()->quantity_units);
        $this->assertEquals(1, $batch->warehouse_pallets);
        $this->assertTrue($batch->isPendingPlacement());
        $this->assertSame($site->id, $batch->unlocated_warehouse_id);
        $this->assertDatabaseHas('inventory_movements', [
            'movement_type' => InventoryMovement::DISPATCH, 'stock_pallet_id' => $batch->id, 'units_delta' => -40,
            'from_warehouse_id' => $site->id, 'from_location_id' => null,
        ]);
        $this->assertDatabaseMissing('inventory_movements', ['movement_type' => InventoryMovement::TRANSFER]);

        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $allocation->applyWarehousePalletsOnly($dispatch);
        $this->assertSame(40, $batch->refresh()->quantity_units);
        $this->assertEquals(0, $batch->warehouse_pallets);
        $this->assertTrue($batch->isPendingPlacement());
    }

    public function test_confirmed_dispatch_blocks_both_retirement_previews_until_stock_is_posted_and_keeps_its_origin(): void
    {
        [$manager, $site, $location, $batch, $item] = $this->nave();
        $this->withoutVite()->actingAs($manager);
        $site->update(['name' => 'Almacén de pruebas', 'code' => 'N11']);
        $location->update(['name' => 'Hueco de origen', 'active' => false]);
        $batch->update([
            'client_id' => $site->client_id, 'location_text' => null, 'units_per_pallet' => 600,
            'quantity_units' => 1200, 'full_pallets' => 2, 'warehouse_pallets' => 2, 'peaks_count' => 0, 'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->create([
            'client_id' => $site->client_id, 'created_by' => $manager->id, 'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create([
            'stock_pallet_id' => $batch->id, 'requested_pallets' => 1, 'requested_units' => 600,
            'units_per_pallet' => 600, 'loaded_pallets' => 1, 'confirmed_at' => now(), 'confirmed_by' => $manager->id,
        ]);
        $allocation = $line->allocations()->create([
            'stock_pallet_id' => $batch->id, 'units_per_pallet' => 600, 'loaded_pallets' => 1, 'loaded_partial_units' => 0,
        ]);
        $this->savePlan($site);
        $catalog = ['action' => 'retire', 'all' => false, 'ids' => [$location->id],
            'filters' => ['warehouse_id' => $site->id, 'status' => 'all']];
        $designer = ['mode' => 'plan', 'version' => 1];
        $outside = collect(['N19', 'N23', 'N38', 'NIC8'])->map(function (string $code) use ($site, $location, $item): array {
            $warehouse = Warehouse::factory()->create(['code' => $code, 'client_id' => $site->client_id]);
            $foreignLocation = Location::factory()->for($warehouse)->create(['code' => $location->code, 'active' => true]);
            $foreignBatch = StockPallet::factory()->for($item)->create(['client_id' => $site->client_id, 'location_id' => $foreignLocation->id]);

            return [$foreignLocation, $foreignBatch, $foreignBatch->fresh()->getRawOriginal()];
        });

        $blocked = $this->postJson(route('locations.selection.preview'), $catalog)->assertOk()
            ->assertJsonPath('selected_locations.0.id', $location->id)
            ->assertJsonPath('blockers.Salidas con carga física confirmada', 1)
            ->assertJsonPath('blocking_dispatches.0.id', $dispatch->id)
            ->assertJsonPath('blocking_dispatches.0.locations.0.id', $location->id)->json('token');
        $designerToken = $this->postJson($this->route('reset-preview', $site), $designer)->assertOk()
            ->assertJsonPath('impact.blocking_dispatches.0.number', $dispatch->dispatchNumber())
            ->assertJsonPath('impact.blocking_dispatches.0.batch_ids.0', $batch->id)->json('token');
        $this->postJson(route('locations.selection.apply'), $catalog + ['token' => $blocked, 'confirm_stock' => true])->assertUnprocessable();
        $this->reset($site, $designerToken)->assertUnprocessable();
        $this->assertSame(1200, $batch->fresh()->quantity_units);
        $this->assertFalse($location->fresh()->retired());

        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now()]);
        $this->postJson(route('locations.selection.preview'), $catalog)->assertOk()
            ->assertJsonPath('blockers.Salidas con carga confirmada pendiente de conciliación', 1)
            ->assertJsonPath('blocking_dispatches.0.id', $dispatch->id);

        DB::transaction(fn () => app(StockDispatchAllocationService::class)->apply($dispatch, $manager));
        $document = DecaDocument::query()->create([
            'number' => 'LAB-FROZEN', 'created_by' => $manager->id, 'submission_key' => (string) Str::uuid(),
            'carrier_key' => 'own', 'transport_date' => today(),
            'snapshot' => ['origin' => 'Almacén de pruebas - Hueco de origen', 'destination' => 'Destino de prueba', 'plate' => 'LAB-001'],
            'public_token' => Str::random(64), 'public_url' => 'https://example.test/lab', 'pdf_path' => 'lab/frozen.pdf',
            'pdf_sha256' => hash('sha256', 'lab'), 'pdf_size' => 3, 'issued_at' => now(), 'retain_until' => now()->addYear(),
        ]);
        $dispatch->update([
            'status' => GoodsDispatch::STATUS_COMPLETED, 'completed_at' => now(), 'stock_applied_at' => now(),
            'deca_document_id' => $document->id,
        ]);
        $shipmentState = [$dispatch->fresh()->getRawOriginal(), $line->fresh()->getRawOriginal(), $allocation->fresh()->getRawOriginal(),
            $document->fresh()->getRawOriginal(), InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole()->getRawOriginal()];

        $this->get(route('dispatches.show', $dispatch))->assertOk()->assertSeeText('Almacén de pruebas - Hueco de origen');
        $token = $this->postJson($this->route('reset-preview', $site), $designer)->assertOk()
            ->assertJsonPath('impact.units', 600)->assertJsonCount(0, 'impact.blocking_dispatches')->assertJsonCount(0, 'blockers')->json('token');
        $this->reset($site, $token)->assertOk();
        $this->reset($site, $token)->assertConflict();
        $this->assertTrue($location->fresh()->retired());
        $this->assertSame(600, $batch->fresh()->quantity_units);
        $this->assertSame($site->id, $batch->fresh()->unlocated_warehouse_id);
        $this->assertSame($shipmentState, [
            $dispatch->fresh()->getRawOriginal(), $line->fresh()->getRawOriginal(), $allocation->fresh()->getRawOriginal(),
            $document->fresh()->getRawOriginal(), InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sole()->getRawOriginal(),
        ]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_movements', [
            'movement_type' => InventoryMovement::TRANSFER, 'stock_pallet_id' => $batch->id, 'units_delta' => 0,
            'from_location_id' => $location->id, 'to_location_id' => null, 'to_warehouse_id' => $site->id,
        ]);
        foreach ($outside as [$foreignLocation, $foreignBatch, $stockBefore]) {
            $this->assertFalse($foreignLocation->fresh()->retired());
            $this->assertSame($stockBefore, $foreignBatch->fresh()->getRawOriginal());
        }
        $this->get(route('dispatches.show', $dispatch))->assertOk()
            ->assertSeeText('Almacén de pruebas - Hueco de origen')->assertDontSeeText('Almacén de pruebas · SIN UBICAR');
    }

    public function test_latest_saved_plan_replaces_the_catalog_twice_and_keeps_stock_available_to_its_warehouse(): void
    {
        [$manager, $site, $old, $batch, $item] = $this->nave();
        $this->actingAs($manager);
        $other = Warehouse::factory()->create(['code' => 'N19', 'client_id' => $site->client_id]);
        $otherLocation = Location::factory()->for($other)->create(['code' => 'N19-KEEP']);
        $otherBatch = StockPallet::factory()->for($item)->create(['location_id' => $otherLocation->id, 'lot' => 'OTRA-NAVE']);
        $otherBefore = $otherBatch->fresh()->getRawOriginal();
        $unit = LogisticUnit::query()->create(['client_id' => $site->client_id, 'stock_pallet_id' => $batch->id,
            'code' => 'LAB-001', 'status' => LogisticUnit::ACTIVE, 'kind' => 'pallet', 'contents' => ['pieces' => [['slot' => 0, 'units' => 80, 'serials' => []]]],
            'operation_key' => 'lab-reset-unit', 'operation_fingerprint' => str_repeat('a', 64)]);
        $unitBefore = $unit->fresh()->getRawOriginal();
        $receipt = GoodsReceipt::factory()->create(['client_id' => $site->client_id, 'status' => GoodsReceipt::STATUS_CONFIRMED]);
        $receiptLine = GoodsReceiptLine::factory()->create(['goods_receipt_id' => $receipt->id, 'location_id' => $old->id]);
        StockPallet::query()->whereKey($batch->id)->update(['serial_tracked' => true]);
        $batch->refresh();
        $serialId = DB::table('stock_serials')->insertGetId(['item_id' => $item->id, 'stock_pallet_id' => $batch->id,
            'goods_receipt_line_id' => $receiptLine->id, 'number' => 'SERIE-LAB', 'number_key' => hash('sha256', 'SERIE-LAB')]);
        $serialBefore = DB::table('stock_serials')->find($serialId);
        $movement = app(InventoryMovementService::class);
        $opening = $movement->record($movement->snapshot(null), $movement->snapshot($batch), InventoryMovement::OPENING_BALANCE,
            'lab-reset-opening', 'lab-reset');
        $openingBefore = $opening->fresh()->getRawOriginal();

        $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 0])->assertConflict();
        $document = $this->savePlan($site);
        $oldInactive = Location::factory()->for($site)->create(['code' => 'NO-RECREAR', 'active' => false]);
        $earlier = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])->assertOk()->json();
        $document['objects'][0]['label'] = 'Zona temporal';
        $document['objects'][0]['height'] = 0;
        $document['objects'][0]['code'] = 'N23-ESPERA';
        $document['objects'][] = ['id' => 'c1', 'type' => 'floor-aisle', 'label' => 'Calle norte', 'x' => 2500, 'y' => 1000,
            'z' => 0, 'width' => 1000, 'depth' => 4500, 'height' => 2300, 'turn' => 0];
        $document['objects'][] = ['id' => 'paso', 'type' => 'traffic', 'label' => 'Paso', 'x' => 4000, 'y' => 1000,
            'z' => 0, 'width' => 1000, 'depth' => 4500, 'height' => 0, 'turn' => 0];
        $document['overrides'] = [['key' => 'c1', 'code' => 'N23-CALLE-NORTE', 'name' => 'Suelo norte'],
            ['key' => 'antiguo', 'code' => 'NO-RECREAR', 'name' => 'Histórico']];
        $this->postJson($this->route('save', $site), ['document' => $document, 'version' => 1])->assertCreated();
        $this->reset($site, $earlier['token'])->assertConflict();
        $this->assertSame($old->id, $batch->fresh()->location_id);

        $preview = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 2])
            ->assertOk()->assertJsonPath('version', 2)->assertExactJsonStructure([
                'warehouse' => ['id', 'name', 'code'], 'version', 'retire', 'create', 'stock', 'defaults', 'unlocated', 'blockers', 'impact', 'token',
            ])->json();
        $this->assertSame(['N23-ESPERA', 'N23-CALLE-NORTE'], $preview['create']);
        $first = $this->reset($site, $preview['token'], version: 2)->assertOk()->assertJsonPath('retired', 2)
            ->assertJsonPath('created', 2)->assertJsonPath('unlocated', 1)->json();
        $firstIds = $site->locations()->orderBy('id')->pluck('id')->all();
        $this->assertTrue($oldInactive->fresh()->retired());
        $this->assertTrue($old->fresh()->retired());
        $this->assertSame('N23', $batch->fresh()->unlocatedWarehouse->code);
        $this->get(route('stock.index', ['client_id' => $site->client_id]))->assertOk()->assertSee('Nave 23 · SIN UBICAR');
        $this->get(route('stock.inventory.index', ['client_id' => $site->client_id, 'warehouse_id' => $site->id]))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('id')->all() === [$batch->id]);
        $this->get(route('stock.relocations.create', ['client_id' => $site->client_id, 'item_id' => $item->id, 'stock_pallet_id' => $batch->id]))
            ->assertOk()->assertSee('Nave 23 · SIN UBICAR')
            ->assertViewHas('locations', fn ($locations) => $locations->where('warehouse_id', $site->id)->pluck('id')->sort()->values()->all() === $firstIds);
        $this->getJson(route('warehouse-visual.map', $site->id))->assertOk()
            ->assertJsonPath('geometry.features.0.height', 0)
            ->assertJsonPath('geometry.features.1.display_name', 'Suelo norte')
            ->assertJsonPath('geometry.features.1.height', 2300)
            ->assertJsonPath('geometry.features.2.location_id', null);

        $document = $this->getJson($this->route('state', $site))->assertJsonCount(2, 'document.links')
            ->assertJsonCount(1, 'document.overrides')->json('document');
        array_shift($document['objects']);
        $this->postJson($this->route('save', $site), ['document' => $document, 'version' => 3])->assertCreated();
        $next = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 4])
            ->assertOk()->assertJsonPath('unlocated', 1)->assertJsonPath('stock', 0)->json();
        $second = $this->reset($site, $next['token'], version: 4)->assertOk()->assertJsonPath('retired', 2)
            ->assertJsonPath('created', 1)->assertJsonPath('unlocated', 0)->json();

        $last = $site->locations()->sole();
        $this->assertSame('N23-CALLE-NORTE', $last->code);
        $this->assertNotContains($last->id, $firstIds);
        $this->assertSame(2, Location::query()->whereIn('id', $firstIds)->where('active', false)->count());
        $this->assertSame([$last->id], WarehousePlanRevision::currentPublished($site->id)->catalogLocationIds());
        $this->assertSame(80, $batch->fresh()->quantity_units);
        $this->assertSame($unitBefore, $unit->fresh()->getRawOriginal());
        $this->assertSame($openingBefore, $opening->fresh()->getRawOriginal());
        $this->assertEquals($serialBefore, DB::table('stock_serials')->find($serialId));
        $this->assertEquals($otherBefore, $otherBatch->fresh()->getRawOriginal());
        $this->assertTrue($otherLocation->fresh()->active);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->artisan('wms:locations:recover', ['reference' => $first['backup']])->assertFailed();
        $this->artisan('wms:locations:recover', ['reference' => $second['backup'], '--apply' => true])->assertSuccessful();
        $this->assertSame($firstIds, $site->locations()->orderBy('id')->pluck('id')->all());
        $this->assertSame($site->id, $batch->fresh()->unlocated_warehouse_id);
    }

    public function test_duplicate_catalog_codes_in_the_saved_plan_are_rejected_without_writing(): void
    {
        [$manager, $site, $old, $batch] = $this->nave();
        $this->actingAs($manager);
        $document = $this->savePlan($site);
        $document['objects'][] = array_replace($document['objects'][0], ['id' => 'other', 'x' => 3000]);
        $document['overrides'] = [['key' => 'u1', 'code' => 'N23-DUP'], ['key' => 'other', 'code' => 'N23-DUP']];
        $this->postJson($this->route('save', $site), ['document' => $document, 'version' => 1])->assertCreated();
        $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 2])
            ->assertUnprocessable()->assertJsonPath('errors.mode.0', 'Corrige los códigos repetidos en el borrador: N23-DUP.');
        $this->assertSame($old->id, $site->locations()->sole()->id);
        $this->assertSame($old->id, $batch->fresh()->location_id);
        $this->assertDatabaseCount('warehouse_plan_revisions', 2);
    }

    public function test_reset_rejects_foreign_location_links_carried_by_a_legacy_revision(): void
    {
        [$manager, $site, $local, $batch] = $this->nave();
        $other = Warehouse::factory()->create(['code' => 'N38']);
        $foreign = Location::factory()->for($other)->create(['code' => $local->code]);
        $this->actingAs($manager);
        $document = $this->savePlan($site);
        $valid = $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])->assertOk()->json('token');
        $draft = WarehousePlanRevision::query()->where('warehouse_id', $site->id)->sole();
        $invalid = array_replace($document, ['links' => [['key' => 'u1', 'location_id' => $foreign->id]]]);
        $draft->update(['geometry' => ['document' => $invalid]]);

        foreach (['plan', 'later'] as $mode) {
            $this->postJson($this->route('reset-preview', $site), ['mode' => $mode, 'version' => 1])
                ->assertUnprocessable()->assertJsonValidationErrors('links');
        }
        $this->reset($site, $valid)->assertUnprocessable()->assertJsonValidationErrors('links');

        $draft->update(['geometry' => ['document' => $document]]);
        WarehousePlanRevision::query()->create([
            'warehouse_id' => $site->id, 'scenario' => '', 'version' => 1, 'created_by' => $manager->id,
            'geometry' => ['features' => [['type' => 'slot', 'location_id' => $foreign->id]]],
        ]);
        $this->postJson($this->route('reset-preview', $site), ['mode' => 'plan', 'version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('links');
        $this->assertSame($local->id, $batch->fresh()->location_id);
        $this->assertTrue($local->fresh()->active);
        $this->assertTrue($foreign->fresh()->active);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function nave(): array
    {
        $this->seed(RoleSeeder::class);
        $manager = User::factory()->create(['role_id' => Role::query()->where('slug', Role::SUPERADMIN)->firstOrFail()->id, 'client_id' => null]);
        $site = Warehouse::factory()->create(['code' => 'N23', 'name' => 'Nave 23', 'client_id' => Client::factory()->create()->id]);
        $location = Location::factory()->for($site)->create(['code' => 'N23U1', 'active' => true]);
        $item = Item::factory()->create(['client_id' => $site->client_id, 'default_location_id' => $location->id]);
        $batch = StockPallet::factory()->for($item)->create([
            'location_id' => $location->id, 'quantity_units' => 80, 'pallet_code' => 'LAB-001',
            'lot' => 'LAB-2026', 'shelf_life' => ['expiry' => '2027-01-15'],
        ]);

        return [$manager, $site, $location, $batch, $item];
    }

    private function savePlan(Warehouse $site): array
    {
        $plan = ['width' => 10000, 'depth' => 15000, 'height' => 6000, 'orientation' => 'N',
            'pattern' => 'MAXIMO', 'background' => null, 'models' => [],
            'objects' => [['id' => 'u1', 'type' => 'floor', 'label' => 'Suelo', 'code' => 'N23U1', 'x' => 1000, 'y' => 1000,
                'z' => 0, 'width' => 1000, 'depth' => 1000, 'height' => 100, 'turn' => 0]],
            'links' => [['key' => 'antiguo', 'location_id' => $site->locations()->sole()->id]],
        ];
        $this->postJson($this->route('save', $site), ['document' => $plan, 'version' => 0])->assertCreated();

        return $plan;
    }

    private function route(string $action, Warehouse $warehouse): string
    {
        return route('warehouse-designer.'.$action, $warehouse->id);
    }

    private function reset(Warehouse $site, string $token, string $mode = 'plan', int $version = 1, bool $confirmed = true)
    {
        return $this->postJson($this->route('reset', $site), [
            'mode' => $mode, 'version' => $version, 'token' => $token,
            'confirmation' => $site->code, 'exclusive_window' => true, 'confirm_stock' => $confirmed,
        ]);
    }
}
