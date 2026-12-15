<?php

namespace Tests\Feature;

use App\Enums\MerchandiseManagementMode;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\DailyOperations\DailyOperationTotalsService;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\Stock\CiAutoUnitConversionPlan;
use App\Services\Stock\ConvertCiAutoUnits;
use App\Support\Stock\StockLinePayloadResolver;
use App\Support\Stock\StockVariantCatalog;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class MerchandiseManagementModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_administration_configures_default_and_item_exceptions_with_audit(): void
    {
        $client = Client::factory()->create();
        $this->assertSame(MerchandiseManagementMode::Pallets, $client->fresh()->merchandise_management_mode);

        $this->actingAs($this->user(Role::ADMINISTRACION))
            ->get(route('clients.edit', $client))
            ->assertOk()
            ->assertSeeText('Modalidad de gestión de mercancía')
            ->assertSeeText('Por palés')
            ->assertSeeText('Por unidades')
            ->assertSeeText('Por unidades y palés');

        $this->put(route('clients.update', $client), [
            'name' => $client->name, 'code' => $client->code, 'active' => '1',
            'merchandise_management_mode' => 'units_and_pallets',
        ])->assertSessionHasNoErrors();

        $item = Item::factory()->for($client)->create();
        $payload = ['client_id' => $client->id, 'sku' => $item->sku, 'description' => $item->description, 'status' => Item::STATUS_ACTIVE];
        $this->put(route('items.update', $item), $payload + [
            'merchandise_management_mode' => 'units',
        ])->assertSessionHasNoErrors();
        $this->assertSame(MerchandiseManagementMode::Units, $item->fresh()->effectiveMerchandiseManagementMode());
        $this->assertSame(0, $item->fresh()->units_per_pallet);

        $this->put(route('items.update', $item), $payload + ['merchandise_management_mode' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(MerchandiseManagementMode::UnitsAndPallets, $item->fresh()->effectiveMerchandiseManagementMode());

        $this->assertSame('units', AuditLog::query()->where('event', 'item_updated')->orderBy('id')->firstOrFail()->new_values['merchandise_management_mode']);
        $this->assertSame('units_and_pallets', AuditLog::query()->where('event', 'client_updated')->sole()->new_values['merchandise_management_mode']);
    }

    public function test_warehouse_cannot_override_modes_and_legacy_items_still_require_a_quantity_per_pallet(): void
    {
        $client = Client::factory()->create();
        $item = Item::factory()->for($client)->create();
        $payload = ['client_id' => $client->id, 'sku' => $item->sku, 'description' => $item->description, 'status' => Item::STATUS_ACTIVE];
        $this->actingAs($this->user(Role::ALMACEN))->put(route('items.update', $item), $payload + [
            'units_per_pallet' => 10,
            'merchandise_management_mode' => 'units',
        ])->assertForbidden();
        $this->put(route('clients.update', $client), [
            'name' => $client->name, 'code' => $client->code, 'merchandise_management_mode' => 'units',
        ])->assertForbidden();
        $this->put(route('items.update', $item), $payload)->assertSessionHasErrors('units_per_pallet');
    }

    public function test_preview_preserves_actual_quantities_and_occupancy_and_flags_contradictory_rows(): void
    {
        $client = Client::factory()->create(['code' => 'TESTAUTO']);
        $item = Item::factory()->for($client)->create(['sku' => 'P001', 'units_per_pallet' => 99]);

        $first = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'LOTE A',
            'quantity_units' => 150,
            'units_per_pallet' => 10,
            'peak_1' => 0,
            'warehouse_pallets' => 15,
        ]);
        $variable = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'LOTE B',
            'quantity_units' => 17,
            'units_per_pallet' => 7,
            'peak_1' => 3,
            'warehouse_pallets' => 3,
        ]);
        $bad = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'LOTE C',
            'quantity_units' => 9,
            'units_per_pallet' => 9,
            'peak_1' => 0,
            'warehouse_pallets' => 1,
        ]);
        DB::table('stock_pallets')->where('id', $bad->id)->update(['full_pallets' => 2]);

        $excluded = Item::factory()->for($client)->create(['sku' => 'N001']);
        StockPallet::factory()->for($client)->for($excluded)->create();
        $other = Item::factory()->create(['sku' => 'P001']);
        StockPallet::factory()->for($other->client)->for($other)->create();

        $before = DB::table('stock_pallets')->orderBy('id')->get()->toArray();
        $this->artisan('wms:ciauto-units:inspect', ['client' => $client->id, 'code' => 'WRONG'])->assertExitCode(2);
        $plan = app(CiAutoUnitConversionPlan::class)->inspect($client->id, 'TESTAUTO');
        $rows = collect($plan['batches'])->keyBy('batch_id');
        $this->assertSame(150, $rows[$first->id]['units_after']);
        $this->assertSame(15, $rows[$first->id]['full_pallets']);
        $this->assertSame([1 => 3], $rows[$variable->id]['peaks']);
        $this->assertNotNull($rows[$bad->id]['blocked_reason']);
        $this->assertSame(3, $plan['totals']['batches']);
        $this->assertSame(176, $plan['totals']['units_before']);
        $this->assertSame(176, $plan['totals']['units_after']);
        $this->assertEquals(19, $plan['totals']['warehouse_pallets']);
        $this->assertSame($plan['fingerprint'], app(CiAutoUnitConversionPlan::class)->inspect($client->id, 'TESTAUTO')['fingerprint']);
        $this->assertEquals($before, DB::table('stock_pallets')->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_receipt_registers_individual_units_without_creating_pallets_even_with_a_catalog_capacity(): void
    {
        $client = Client::factory()->create(['merchandise_management_mode' => MerchandiseManagementMode::Units]);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 10]);
        $receipt = GoodsReceipt::factory()->for($client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED]);
        $receipt->lines()->create([
            'item_id' => $item->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => 'UNIDADES',
            'quantity_units' => 17,
            'units_per_pallet' => null,
            'pallet_count' => 0,
        ]);
        $actor = $this->user(Role::ALMACEN);
        $service = app(GoodsReceiptStockApplicationService::class);
        DB::transaction(fn () => $service->apply($receipt, $actor, 'ciauto-test'));

        $stock = StockPallet::query()->where('item_id', $item->id)->sole();
        $this->assertSame(17, $stock->quantity_units);
        $this->assertSame('UNIDADES', $stock->lot);
        $this->assertSame(0, $stock->units_per_pallet);
        $this->assertSame(0, $stock->full_pallets);
        $this->assertSame(0, $stock->peaks_count);
        $this->assertSame('0.00', $stock->warehouse_pallets);
        $movement = InventoryMovement::query()->sole();
        $this->assertSame(17, $movement->units_delta);
        $this->assertEquals(0, $movement->warehouse_pallets_delta);
    }

    public function test_order_and_partial_dispatch_can_use_individual_units_without_pallet_movements(): void
    {
        $client = Client::factory()->create(['merchandise_management_mode' => MerchandiseManagementMode::Units]);
        $item = Item::factory()->for($client)->create(['sku' => 'P-UNIT-01', 'units_per_pallet' => 0]);
        $batch = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'P-LOT',
            'quantity_units' => 17,
            'units_per_pallet' => 0,
            'peak_1' => 0,
            'warehouse_pallets' => 0,
        ]);
        $variants = app(StockVariantCatalog::class)->search('P-UNIT-01', $client->id, requireAvailableStock: true);
        $this->assertSame(['unit'], array_column($variants, 'line_type'));
        $this->assertSame(17, $variants[0]['quantity_max']);

        $resolved = app(StockLinePayloadResolver::class)->resolve($client->id, [
            ['item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'line_type' => 'unit', 'quantity' => 12],
        ], requireAvailableStock: true);
        $this->assertSame([], $resolved['errors']);
        $this->assertSame(0, $resolved['lines'][0]['requested_pallets']);
        $this->assertSame(12, $resolved['lines'][0]['requested_units']);

        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $line = $dispatch->lines()->create([
            ...$resolved['lines'][0],
            'pallets' => 0,
        ]);
        $this->actingAs($this->user(Role::ALMACEN))->patch(route('dispatches.confirm-loading', $dispatch), [
            'lines' => [['line_id' => $line->id, 'stock_pallet_id' => $batch->id, 'loaded_quantity' => 5]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(5, $line->fresh()->loadedUnitsTotal());
        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $workflow = app(GoodsDispatchWorkflowService::class);
        $this->assertTrue($workflow->applyMissingStock($dispatch));
        $this->assertFalse($workflow->applyMissingStock($dispatch));
        $this->assertSame(12, $batch->fresh()->quantity_units);
        $this->assertSame('0.00', $batch->fresh()->warehouse_pallets);
        $this->assertSame(0, app(DailyOperationTotalsService::class)->dispatchLogisticUnits($dispatch->fresh()));
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_conversion_is_audited_recoverable_idempotent_and_isolates_incompatible_items(): void
    {
        Storage::fake('local');
        $client = Client::factory()->create(['code' => 'TESTAUTO']);
        $item = Item::factory()->for($client)->create(['sku' => 'P001']);
        $blocked = Item::factory()->for($client)->create(['sku' => 'P002']);
        $other = Item::factory()->for($client)->create(['sku' => 'N001']);
        $otherClient = Item::factory()->create(['sku' => 'P001']);
        $goodBatch = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'PRINCIPAL',
            'quantity_units' => 150,
            'units_per_pallet' => 10,
            'peak_1' => 0,
            'warehouse_pallets' => 15,
        ]);
        $badBatch = StockPallet::factory()->for($client)->for($blocked)->create([
            'lot' => 'REVISAR',
            'quantity_units' => 25,
            'units_per_pallet' => 10,
            'peak_1' => 5,
            'warehouse_pallets' => 3,
        ]);
        DB::table('stock_pallets')->where('id', $badBatch->id)->update(['full_pallets' => 4]);

        $order = MerchandiseRequest::factory()->for($client)->create();
        $orderLine = $order->lines()->create([
            'item_id' => $item->id, 'stock_pallet_id' => $goodBatch->id, 'line_type' => 'pallet',
            'lot' => $goodBatch->lot, 'units_per_pallet' => 10, 'requested_units' => 20, 'requested_pallets' => 2,
        ]);
        $reservation = StockReservation::query()->create([
            'client_id' => $client->id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $orderLine->id, 'stock_pallet_id' => $goodBatch->id, 'remaining_units' => 20,
        ]);
        $orderBefore = $orderLine->fresh()->getRawOriginal();
        $reservationBefore = $reservation->fresh()->getRawOriginal();

        $actor = $this->user(Role::ADMINISTRACION);
        $conversion = app(ConvertCiAutoUnits::class);
        $plans = app(CiAutoUnitConversionPlan::class);
        $staleFingerprint = $plans->inspect($client->id, $client->code)['fingerprint'];
        $goodBatch->update(['warehouse_pallets' => 16]);

        try {
            $conversion->execute($client->id, $client->code, $staleFingerprint, $actor);
            $this->fail('Se aceptó una simulación desactualizada.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('han cambiado', $exception->getMessage());
        }

        $plan = $plans->inspect($client->id, $client->code);
        $this->assertNull($client->fresh()->unit_managed_sku_prefix);
        $before = $goodBatch->fresh()->getRawOriginal();
        $result = $conversion->execute($client->id, $client->code, $plan['fingerprint'], $actor);
        $this->assertSame(150, $result['units_before']);
        $this->assertSame(150, $result['units_after']);
        $this->assertSame([$blocked->id], $result['excluded_item_ids']);
        $this->assertSame($orderBefore, $orderLine->fresh()->getRawOriginal());
        $this->assertSame($reservationBefore, $reservation->fresh()->getRawOriginal());
        $this->assertSame($orderLine->id, $plan['open_orders'][0]['line_id']);
        $this->assertSame(20, $plan['batches'][0]['reservations'][0]['remaining_units']);
        $this->assertEquals(16, $result['warehouse_pallets']);
        $this->assertSame(MerchandiseManagementMode::Units, $item->fresh()->effectiveMerchandiseManagementMode());
        $this->assertSame(MerchandiseManagementMode::Pallets, $blocked->fresh()->effectiveMerchandiseManagementMode());
        $this->assertSame(MerchandiseManagementMode::Pallets, $other->fresh()->effectiveMerchandiseManagementMode());
        $this->assertSame(MerchandiseManagementMode::Pallets, $otherClient->fresh()->effectiveMerchandiseManagementMode());
        $this->assertNull($badBatch->fresh()->getRawOriginal('unit_management_converted_at'));
        $this->assertNotNull($goodBatch->fresh()->getRawOriginal('unit_management_converted_at'));

        $backup = Storage::disk('local')->get($result['backup_path']);
        $this->assertSame($result['backup_sha256'], hash('sha256', $backup));
        $this->assertSame($before, json_decode($backup, true, flags: JSON_THROW_ON_ERROR)['batches'][0]);
        $this->assertTrue($conversion->execute($client->id, $client->code, $plan['fingerprint'], $actor)['replayed']);
        $this->assertSame(1, AuditLog::query()->where('event', 'ciauto_units_converted')->count());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_loose_unit_split_and_adjustment_keep_location_and_occupancy_separate(): void
    {
        $client = Client::factory()->create(['merchandise_management_mode' => MerchandiseManagementMode::Units]);
        $warehouse = Warehouse::factory()->for($client)->create();
        $origin = Location::factory()->for($warehouse)->create(['code' => 'CHI-1-A']);
        $destination = Location::factory()->for($warehouse)->create(['code' => 'CHI-1-B']);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 0]);
        $batch = StockPallet::factory()->for($client)->for($item)->create([
            'lot' => 'UNITARIO', 'location_id' => $origin->id, 'quantity_units' => 17, 'units_per_pallet' => 0,
            'peak_1' => 0, 'warehouse_pallets' => 0,
        ]);
        $this->actingAs($this->user(Role::ALMACEN))->post(route('stock.relocations.store'), [
            'client_id' => $client->id, 'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'relocation_mode' => 'split',
            'allocations' => [['location_id' => $destination->id, 'units' => 5]],
        ])->assertSessionHasNoErrors();

        $transferred = StockPallet::query()->where('item_id', $item->id)->where('location_id', $destination->id)->sole();
        $this->assertSame(5, $transferred->quantity_units);
        $this->assertSame(12, $batch->fresh()->quantity_units);
        $this->assertSame($batch->lot, $transferred->lot);
        $this->assertSame('0.00', $transferred->warehouse_pallets);
        $this->assertEquals(0, InventoryMovement::query()->sole()->warehouse_pallets_delta);

        $this->actingAs($this->user(Role::SUPERADMIN))->post(route('stock.adjustments.store'), [
            'client_id' => $client->id, 'item_id' => $item->id, 'stock_pallet_id' => $transferred->id,
            'mode' => 'existing', 'action' => 'add', 'quantity_units' => 2, 'note' => 'Recuento ficticio', 'confirmed' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(7, $transferred->fresh()->quantity_units);
        $this->assertSame('0.00', $transferred->fresh()->warehouse_pallets);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_conversion_rolls_back_configuration_and_batch_marker_if_audit_fails(): void
    {
        Storage::fake('local');
        $client = Client::factory()->create(['code' => 'TESTAUTO']);
        $item = Item::factory()->for($client)->create(['sku' => 'P-ROLLBACK']);
        $batch = StockPallet::factory()->for($client)->for($item)->create([
            'quantity_units' => 10, 'units_per_pallet' => 5, 'peak_1' => 0, 'warehouse_pallets' => 2,
        ]);
        $actor = $this->user(Role::ADMINISTRACION);
        $plan = app(CiAutoUnitConversionPlan::class)->inspect($client->id, $client->code);
        $realAudit = app(AuditLogService::class);
        $this->mock(AuditLogService::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('Auditoría de prueba'));
        try {
            app(ConvertCiAutoUnits::class)->execute($client->id, $client->code, $plan['fingerprint'], $actor);
            $this->fail('Se confirmó la conversión sin auditoría.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Auditoría de prueba', $exception->getMessage());
        }

        $this->assertNull($client->fresh()->unit_managed_sku_prefix);
        $this->assertNull($item->fresh()->merchandise_management_mode);
        $this->assertNull($batch->fresh()->getRawOriginal('unit_management_converted_at'));
        $this->assertSame(10, $batch->fresh()->quantity_units);
        $this->assertCount(1, Storage::disk('local')->allFiles('ciauto-conversions'));
        $this->app->instance(AuditLogService::class, $realAudit);
        $this->artisan('wms:ciauto-units:convert', [
            'client' => $client->id,
            'code' => $client->code,
            '--expect' => $plan['fingerprint'],
            '--execute' => true,
            '--forge-reference' => 'FORGE-TEST-CIAUTO',
        ])->assertSuccessful();

        $audit = AuditLog::query()->where('event', 'ciauto_units_converted')->sole();
        $this->assertSame('forge', $audit->source);
        $this->assertNull($audit->user_id);
        $this->assertSame('FORGE-TEST-CIAUTO', $audit->metadata['forge_reference']);
        $this->assertSame(1, $audit->metadata['converted_batches']);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->sole()->id]);
    }
}
