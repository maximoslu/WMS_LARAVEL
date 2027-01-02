<?php

namespace Tests\Feature;

use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\StockReservationEvent;
use App\Models\Supplier;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\OrderProcesses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class Om014PdaJourneyTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('terminalIdentities')]
    public function test_two_partial_dispatches_from_three_confirmed_receipts_through_pda_and_manifest(bool $withUsername): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.order_process_laboratory' => true, 'deca.dispatch.enabled' => false]);
        ['admin' => $admin, 'operator' => $operator, 'client' => $client, 'warehouse' => $warehouse, 'first' => $location, 'scope' => $scope] = PickingWaveFixture::make();
        $supplier = Supplier::factory()->for($client)->create();
        $item = $client->items()->create(['sku' => 'OM014-SER', 'description' => 'Artículo ficticio OM-014', 'active' => true,
            'merchandise_management_mode' => 'units', 'units_per_pallet' => 1, 'catalog' => ['shelf_life' => ['serial' => 'required']]]);
        $order = MerchandiseRequest::factory()->for($client)->create();
        $line = $order->lines()->create(['item_id' => $item->id, 'sku' => $item->sku, 'line_type' => 'unit',
            'requested_units' => 7, 'requested_pallets' => 0, 'units_per_pallet' => 0, 'lot' => 'OM014-LOTE']);
        $processes = app(OrderProcesses::class);
        $processes->assign($admin, $processes->publish($admin, $client->id, $warehouse->id, 'crossdock', []), $order->id);
        $this->actingAs($admin)->post(route('packing.configure', $warehouse), ['enabled' => true])->assertSessionHasNoErrors();
        $this->post(route('dispatch-manifests.services.store'), $scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'LAB-ID',
            'service' => 'Regional', 'zone' => 'Muelle', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00',
            'working_days' => [1, 2, 3, 4, 5], 'holiday_dates' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $service = DispatchTransportService::query()->sole();
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA ficticia OM-014'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        if ($withUsername) {
            $credentials = ['username' => 'om014.operaria', 'password' => 'Contraseña de ensayo OM014'];
            $operator->forceFill($credentials + ['email' => null, 'must_change_password' => false])->save();
            $operator->operatorWarehouses()->attach($warehouse->id);
        } else {
            $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $operator->id, 'pin' => '654321', 'pin_confirmation' => '654321'])->assertOk();
            $credentials = ['email' => $operator->email, 'pin' => '654321'];
        }
        $this->app['auth']->forgetGuards();
        $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
            ->postJson(route('pda.login'), $credentials)
            ->assertOk()->assertJsonPath('user.id', $operator->id)->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $session);

        $receive = function (string $reference, array $serials) use ($admin, $client, $supplier, $item, $location): InventoryMovement {
            $fields = ['client_id' => $client->id, 'supplier_id' => $supplier->id, 'receipt_number' => $reference,
                'received_at' => today()->toDateString(), 'submission_token' => (string) Str::uuid(), 'lines' => [[
                    'item_id' => $item->id, 'sku' => $item->sku, 'lot' => 'OM014-LOTE', 'quantity_units' => count($serials),
                    'location_id' => $location->id, 'serial_numbers' => implode("\n", $serials),
                ]]];
            $this->actingAs($admin)->post(route('goods-receipts.store'), $fields)->assertRedirect()->assertSessionHasNoErrors();
            $receipt = GoodsReceipt::query()->where('receipt_number', $reference)->sole();
            $this->patch(route('goods-receipts.confirm', $receipt))->assertRedirect(route('goods-receipts.show', $receipt))->assertSessionHasNoErrors();
            $this->from(route('goods-receipts.show', $receipt))->patch(route('goods-receipts.confirm', $receipt))
                ->assertRedirect(route('goods-receipts.show', $receipt))->assertSessionHasErrors('goods_receipt');

            return InventoryMovement::query()->where('source_id', $receipt->id)->where('movement_type', InventoryMovement::RECEIPT)->sole();
        };
        $link = function (InventoryMovement $entry, int $quantity) use ($admin, $order, $line): int {
            $url = route('picking.processes.crossdock.link', $order);
            $payload = ['line_id' => $line->id, 'movement_id' => $entry->id, 'quantity_units' => $quantity, 'operation_key' => (string) Str::uuid()];
            $this->actingAs($admin)->postJson($url, array_replace($payload, ['quantity_units' => (int) $entry->units_delta + 1]))
                ->assertUnprocessable()->assertJsonValidationErrors('crossdock');
            $this->assertDatabaseMissing('cross_dock_links', ['receipt_movement_id' => $entry->id]);
            $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
            $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();

            return (int) DB::table('cross_dock_links')->where('receipt_movement_id', $entry->id)->sole()->stock_reservation_id;
        };

        $a = $receive('OM014-A', ['OM-A1', 'OM-A2', 'OM-A3']);
        $b = $receive('OM014-B', ['OM-B1', 'OM-B2', 'OM-B3']);
        $this->assertSame($a->stock_pallet_id, $b->stock_pallet_id);
        $firstId = $link($a, 2);
        $secondId = $link($b, 3);
        $this->assertSame(['OM-A1', 'OM-A2'], StockReservation::findOrFail($firstId)->serials);
        $this->assertSame(['OM-B1', 'OM-B2', 'OM-B3'], StockReservation::findOrFail($secondId)->serials);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->get(route('picking.index', ['scope' => $client->id.':'.$warehouse->id, 'stage' => 'processes']))
            ->assertOk()->assertSee('2 uds. pendientes de entrada');

        $ship = function (int $quantity, string $vehicle, array $expectedSerials, bool $first) use ($admin, $operator, $order, $line, $location, $item, $service, $withUsername): GuidedPickingRun {
            $key = (string) Str::uuid();
            $this->actingAs($admin)->post(route('picking.processes.crossdock.release', $order), [
                'operator_id' => $operator->id, 'operation_key' => $key,
            ])->assertRedirect()->assertSessionHasNoErrors();
            $run = GuidedPickingRun::query()->where('preparation_uuid', $key)->sole();
            $task = $run->task;
            $steps = $task->steps()->orderBy('id')->get();
            $plans = $run->lines()->orderBy('id')->get();
            $payload = fn (array $data = []) => $data + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
            $command = route('pda.tasks.command', $task);
            $this->postJson(route('pda.tasks.acquire', $task), $payload())->assertForbidden();
            $this->app['auth']->forgetGuards();
            $assignment = $this->postJson(route('pda.tasks.acquire', $task), $payload())->assertOk()->json('assignment.id');
            $send = fn (string $action, array $data = []) => $this->postJson($command, $payload($data + ['action' => $action, 'assignment_id' => $assignment]));
            $send('start')->assertOk();
            foreach ($steps as $index => $step) {
                $plan = $plans[$index];
                $send('start_step', ['step_id' => $step->id])->assertOk();
                $confirmation = $payload(['action' => 'confirm_step', 'assignment_id' => $assignment, 'step_id' => $step->id, 'observations' => [
                    'quantity_units' => $plan->planned_units, 'location' => $location->code, 'article' => $item->sku,
                    'lot' => 'OM014-LOTE', 'serials' => $plan->plan['serials'],
                ]]);
                if ($first && $index === 0) {
                    $wrong = $confirmation;
                    $wrong['observations']['serials'][0] = 'OM-B1';
                    $this->postJson($command, $wrong)->assertUnprocessable()->assertJsonValidationErrors('observations');
                    $this->assertSame($confirmation['version'], $task->fresh()->version);
                    $this->assertDatabaseMissing('operational_task_events', ['operation_key' => $confirmation['operation_key']]);
                }
                $ack = $this->postJson($command, $confirmation)->assertOk()->assertJsonPath('confirmation.quantity_units', $plan->planned_units)->json();
                $this->assertDatabaseHas('operational_task_events', [
                    'operation_key' => $confirmation['operation_key'], 'actor_id' => $operator->id,
                ]);
                $this->getJson(route('pda.tasks.receipt', [$task, $confirmation['operation_key']]))->assertOk()->assertExactJson(['receipt' => $ack]);
                $this->postJson($command, $confirmation)->assertOk()->assertExactJson($ack);
            }
            $send('close')->assertOk();
            $handoff = $run->fresh()->handoff;
            $this->assertSame($quantity, $handoff['quantities'][$line->id]);
            $this->assertEqualsCanonicalizing($expectedSerials, collect($handoff['allocations'])->pluck('serials')->collapse()->all());
            $this->assertSame($first ? [$line->id => 2] : [], $handoff['pending']);
            $this->assertDatabaseCount('guided_picking_shortages', 0);
            $job = DB::table('packing_jobs')->where('preparation_key', $key)->sole();
            $this->actingAs($withUsername ? $admin : $operator)->get(route('packing.show', $job->id))->assertOk()->assertSee($order->referenceCode());
            $this->post(route('packing.add', $job->id), [
                'packaging' => 'box', 'weight_g' => 1200, 'width_mm' => 200, 'length_mm' => 400, 'height_mm' => 180,
                'contents' => [$line->id => $quantity], 'operation_key' => (string) Str::uuid(),
            ])->assertRedirect()->assertSessionHasNoErrors();
            foreach (['confirm', 'handoff'] as $action) {
                $this->post(route('packing.advance', $job->id), ['action' => $action])->assertRedirect()->assertSessionHasNoErrors();
            }
            $dispatch = GoodsDispatch::findOrFail($run->fresh()->goods_dispatch_id);
            $this->assertSame($quantity, $dispatch->lines()->sole()->allocations()->sole()->loadedUnits());
            $this->actingAs($admin)->post(route('dispatch-manifests.store'), ['transport_service_id' => $service->id,
                'vehicle_type' => 'rigid', 'vehicle_plate' => $vehicle, 'departure_date' => '2026-12-28',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $manifest = DispatchManifest::query()->where('vehicle_plate', $vehicle)->sole();
            $this->post(route('dispatch-manifests.assign', $manifest), ['dispatch_id' => $dispatch->id, 'weight_kg' => '1.200'])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->app['auth']->forgetGuards();
            $this->get(route('pda.dispatch-loading.show', $manifest))->assertOk()->assertSee('Verificar carga');
            $scan = route('pda.dispatch-loading.scan', $manifest);
            $parcel = ['code' => $manifest->units()->sole()->code];
            $this->post($scan, $parcel)->assertRedirect()->assertSessionHas('status', 'Lectura registrada.');
            $this->assertSame($operator->id, $manifest->units()->sole()->verified_by);
            $this->post($scan, $parcel)->assertRedirect()->assertSessionHas('status', 'Lectura ya registrada. El total no cambia.');
            $this->post(route('pda.dispatch-loading.sign', $manifest), ['signed_name' => 'Nombre ficticio OM-014', 'attestation' => '1'])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($operator->id, $manifest->fresh()->signed_by);
            $this->assertSame($first ? 0 : 1, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());
            $depart = route('dispatch-manifests.depart', [$manifest, $dispatch]);
            $this->actingAs($admin)->post($depart)->assertRedirect()->assertSessionHasNoErrors();
            $this->post($depart)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($first ? 1 : 2, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());
            $this->assertSame($first ? MerchandiseRequest::STATUS_PARTIALLY_FULFILLED : MerchandiseRequest::STATUS_SENT, $order->fresh()->status);

            return $run->fresh();
        };

        $firstRun = $ship(5, 'OM014-1', ['OM-A1', 'OM-A2', 'OM-B1', 'OM-B2', 'OM-B3'], true);
        $this->assertSame(['OM-A3'], StockPallet::findOrFail($a->stock_pallet_id)->serialNumbers());
        $third = $receive('OM014-C', ['OM-C1', 'OM-C2']);
        $thirdId = $link($third, 2);
        $secondRun = $ship(2, 'OM014-2', ['OM-C1', 'OM-C2'], false);
        $this->assertSame($firstRun->id, $secondRun->continued_from_id);
        $this->assertNotSame($firstRun->preparation_uuid, $secondRun->preparation_uuid);
        $dispatches = GoodsDispatch::query()->where('merchandise_request_id', $order->id)
            ->orderBy('shipment_sequence')->get();
        $this->assertCount(2, $dispatches);
        $this->assertSame([$firstRun->goods_dispatch_id, $secondRun->goods_dispatch_id], $dispatches->modelKeys());
        $this->get(route('dispatch-manifests.index', [
            'scope' => $client->id.'-'.$warehouse->id, 'referencia' => $order->referenceCode(),
        ]))->assertOk()->assertViewHas('documents', fn ($list) => $list->pluck('id')->all() === $dispatches->modelKeys());
        foreach ($dispatches as $dispatch) {
            $this->get(route('dispatch-manifests.documents.delivery-note', [$client, $warehouse, $dispatch]))
                ->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->assertSame(['OM-A3'], StockPallet::findOrFail($a->stock_pallet_id)->serialNumbers());
        $this->assertSame([3, 3, -5, 2, -2], InventoryMovement::query()->orderBy('id')->pluck('units_delta')->map(fn ($units) => (int) $units)->all());
        $this->assertSame(0, (int) StockReservation::query()->where('merchandise_request_line_id', $line->id)->sum('remaining_units'));
        $this->assertSame([$firstId => ['OM-A1', 'OM-A2'], $secondId => ['OM-B1', 'OM-B2', 'OM-B3'], $thirdId => ['OM-C1', 'OM-C2']],
            StockReservationEvent::query()->whereIn('stock_reservation_id', [$firstId, $secondId, $thirdId])->where('event', 'consumed')
                ->orderBy('stock_reservation_id')->get()->keyBy('stock_reservation_id')->map(fn ($event) => $event->details['consumed_serials'])->all());
    }

    public static function terminalIdentities(): array
    {
        return [
            'email y PIN heredados' => [false],
            'operaria identificada sin correo' => [true],
        ];
    }
}
