<?php

namespace Tests\Feature;

use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\PdaDevice;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\PackingStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class CrossDockingTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('receiptPlacement')]
    public function test_admitted_receipt_reserves_picking_and_ships_the_same_lot_without_a_second_receipt(bool $pendingPlacement): void
    {
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true, 'deca.dispatch.enabled' => false]);
        ['admin' => $admin, 'operator' => $operator, 'client' => $client, 'warehouse' => $warehouse,
            'first' => $destination, 'orders' => $orders] = PickingWaveFixture::make();
        $recipient = $client->deliveryRecipients()->create(['name' => 'Destino FBA ficticio', 'address' => 'Muelle ficticio 7']);
        $order = MerchandiseRequest::factory()->for($client)->create(['requested_date' => today(),
            'delivery_address_override' => true, 'delivery_address_text' => $recipient->deliveryAddress()]);
        $line = $order->lines()->save($orders[0]->lines()->sole()->replicate(['created_at', 'updated_at']));
        $sku = $client->items()->create(['sku' => 'DOCK-LAB', 'description' => 'Artículo de tránsito', 'active' => true,
            'merchandise_management_mode' => 'units', 'units_per_pallet' => 1]);
        $line->update(['requested_units' => 6, 'item_id' => $sku->id, 'sku' => $sku->sku, 'description' => $sku->description]);
        $processes = app(OrderProcesses::class);
        $version = $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []);
        $processes->assign($admin, $version, $order->id);
        $receipt = GoodsReceipt::factory()->for($client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED, 'received_at' => today()]);
        $receipt->lines()->create(['item_id' => $line->item_id,
            'location_id' => $pendingPlacement ? null : $destination->id,
            'unlocated_warehouse_id' => $pendingPlacement ? $warehouse->id : null, 'sku' => $line->item->sku,
            'description' => $line->item->description, 'lot' => 'DOCK-1', 'quantity_units' => 6, 'units_per_pallet' => 0,
            'pallet_count' => 0, 'pico_units' => 0]);
        DB::transaction(function () use ($receipt, $admin): void {
            app(GoodsReceiptStockApplicationService::class)->apply($receipt, $admin, (string) Str::uuid());
            $receipt->update(['stock_applied_at' => now(), 'stock_applied_by' => $admin->id]);
        });
        $received = InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)->sole();
        $this->actingAs($admin)->post(route('packing.configure', $warehouse), ['enabled' => true])->assertRedirect()->assertSessionHasNoErrors();
        $checkConfig = route('packing.recipients.configure', $warehouse);
        $rules = ['recipient_id' => $recipient->id, 'channel' => 'fba', 'label_prefix' => 'LAB-FBA-',
            'packaging' => ['box'], 'maximum' => ['weight_g' => 1300, 'length_mm' => 450]];
        $this->actingAs($operator)->post($checkConfig, $rules)->assertForbidden();
        $this->actingAs($admin)->post($checkConfig, $rules)->assertRedirect()->assertSessionHasNoErrors();

        $link = route('picking.processes.crossdock.link', $order);
        $this->post($link, ['line_id' => $line->id, 'movement_id' => $received->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($link, ['line_id' => $line->id, 'movement_id' => $received->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cross_dock_links', 1);
        $this->assertSame(6, (int) StockReservation::query()->where('merchandise_request_line_id', $line->id)->active()->sum('remaining_units'));
        $this->post(route('picking.processes.crossdock.release', $order), [
            'operator_id' => $operator->id, 'operation_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $run = GuidedPickingRun::query()->where('merchandise_request_id', $order->id)->sole();
        $task = $run->task;
        $commands = app(TaskCommands::class);
        $session = hash('sha256', 'pda-ficticia-crossdock');
        $payload = fn (array $body = []) => $body + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
        $assignment = $commands->acquire($operator, $task->id, $payload(), $session)['assignment']['id'];
        $command = fn (string $action, array $fields = []) => $commands->execute($operator, $task->id,
            $payload(['action' => $action, 'assignment_id' => $assignment] + $fields), $session,
            $action === 'confirm_step' ? static fn () => [] : null);
        $command('start');
        $step = $task->steps()->sole();
        $command('start_step', ['step_id' => $step->id]);
        $command('confirm_step', ['step_id' => $step->id, 'observations' => [
            'quantity_units' => 6, ...($pendingPlacement ? [] : ['location' => $destination->code]),
            'article' => $line->item->sku, 'lot' => 'DOCK-1',
        ]]);
        $command('close');
        $this->assertSame(6, $run->fresh()->handoff['quantities'][$line->id]);
        $this->assertDatabaseCount('inventory_movements', 1);
        $job = DB::table('packing_jobs')->where('merchandise_request_id', $order->id)->sole();
        $packing = app(PackingStation::class);
        $packing->add($operator, $job->id, ['packaging' => 'box', 'weight_g' => 1200, 'width_mm' => 200, 'length_mm' => 400,
            'height_mm' => 180], [$line->id => 6], (string) Str::uuid(), null);
        $this->actingAs($operator)->post(route('packing.advance', $job->id), ['action' => 'confirm'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('packing.advance', $job->id), ['action' => 'handoff'])
            ->assertUnprocessable()->assertJsonValidationErrors('label');
        $parcel = DB::table('packing_parcels')->where('packing_job_id', $job->id)->sole();
        $preview = route('packing.label', [$job->id, $parcel->id, 'preview' => 1]);
        $this->get($preview)->assertOk()->assertSee('Previsualización FBA')->assertSee('LAB-FBA-')
            ->assertSee('1200 g')->assertSee('1300 g')->assertSee('Muestra de comprobación interna');
        $this->assertDatabaseCount('packing_recipient_checks', 0);
        $this->actingAs($admin)->post($checkConfig, array_replace($rules, ['channel' => 'b2b', 'label_prefix' => 'LAB-B2B-',
            'maximum' => ['weight_g' => 1100]]))->assertSessionHasNoErrors();
        $this->actingAs($operator)->get($preview)->assertOk()->assertSee('Previsualización B2B')->assertSee('Fuera de regla');
        $this->actingAs($admin)->post($checkConfig, $rules)->assertSessionHasNoErrors();
        $this->actingAs($operator);
        $checks = route('packing.recipients.verify', [$job->id, $parcel->id]);
        $reading = ['internal_code' => $parcel->code, 'label' => 'LAB-FBA-100', 'packaging' => 'box', 'weight_g' => 1200,
            'width_mm' => 200, 'length_mm' => 400, 'height_mm' => 180];
        $this->get(route('packing.show', $job->id))->assertOk()->assertSee('Verificar etiqueta FBA');
        $this->postJson($checks, array_replace($reading, ['label' => 'LAB-B2B-100']))->assertUnprocessable();
        $this->postJson($checks, array_replace($reading, ['weight_g' => 1000]))->assertUnprocessable();
        $this->post($checks, $reading)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($checks, $reading)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('packing_recipient_checks', 1);
        $this->get(route('packing.label', [$job->id, $parcel->id]))->assertOk()->assertSee('LAB-FBA-100');
        $this->actingAs($admin)->post($checkConfig, array_replace($rules, ['channel' => 'b2b', 'label_prefix' => 'LAB-B2B-']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($operator)->post($checks, $reading)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('packing.advance', $job->id), ['action' => 'handoff'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $dispatch = GoodsDispatch::query()->where('merchandise_request_id', $order->id)->sole();
        $service = DispatchTransportService::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'mode' => 'subcontracted',
            'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'LAB-ID', 'service' => 'Regional', 'zone' => 'Muelle',
            'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $manifest = DispatchManifest::query()->create([
            'transport_service_id' => $service->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'departure_date' => '2026-12-28', 'cutoff_at' => $service->cutoffFor('2026-12-28'),
            'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB-DOCK', 'created_by' => $admin->id,
        ]);
        $reader = PdaDevice::query()->create(['label' => 'PDA ficticia', 'client_id' => $client->id,
            'warehouse_id' => $warehouse->id, 'registered_by' => $admin->id, 'device_hash' => hash('sha256', Str::random(40))]);
        $manifestWorkflow = app(DispatchManifestWorkflow::class);
        $manifestWorkflow->assign($manifest, $dispatch->id, $admin, '1.200');
        $manifestWorkflow->scan($manifest, $manifest->units()->sole()->code, $operator, $reader);
        $manifestWorkflow->sign($manifest, 'Entrega ficticia', $operator);
        app(GoodsDispatchWorkflowService::class)->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $admin);
        $batch = StockPallet::query()->findOrFail($received->stock_pallet_id);
        $this->assertSame(0, $batch->quantity_units);
        $this->assertSame($pendingPlacement, $batch->isPendingPlacement());
        $this->assertDatabaseHas('inventory_movements', [
            'movement_type' => InventoryMovement::DISPATCH, 'stock_pallet_id' => $batch->id, 'units_delta' => -6,
            'from_warehouse_id' => $warehouse->id, 'from_location_id' => $pendingPlacement ? null : $destination->id,
            'lot' => 'DOCK-1',
        ]);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public static function receiptPlacement(): array
    {
        return ['calle' => [false], 'sin ubicar' => [true]];
    }
}
