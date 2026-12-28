<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DecaDocument;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class UbikaOrderDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_open_dispatch_with_planned_quantities_does_not_count_as_prepared(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $operator = User::factory()->withRole(Role::whereSlug(Role::ALMACEN)->firstOrFail())->create();
        $order = MerchandiseRequest::factory()->create(['status' => MerchandiseRequest::STATUS_PENDING]);
        $line = MerchandiseRequestLine::factory()->for($order)->create(['requested_pallets' => 3, 'units_per_pallet' => 100]);

        $this->actingAs($operator)->get(route('merchandise-requests.show', $order))
            ->assertOk()->assertSee('El pedido aún no tiene salidas asociadas.');

        $dispatch = $this->dispatch($order, GoodsDispatch::STATUS_DRAFT, 1);
        $this->dispatchLine($dispatch, $line, null);
        $response = $this->get(route('merchandise-requests.show', $order));
        $response->assertOk()->assertSee('Sin registro')->assertDontSee('Confirmación de carga registrada');
        $detail = $response->viewData('detail');
        $this->assertSame(300, $detail['requested_units']);
        $this->assertSame(300, $detail['pending_units']);
        $this->assertNull($detail['prepared']['units']);
        $this->assertNull($detail['shipments']->first()['units']);
    }

    public function test_partial_dispatches_use_physical_units_and_preserve_document_permissions(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $operator = User::factory()->withRole(Role::whereSlug(Role::ALMACEN)->firstOrFail())->create(['name' => 'Operaria de prueba']);
        $order = MerchandiseRequest::factory()->create(['status' => MerchandiseRequest::STATUS_PARTIALLY_FULFILLED]);
        $line = MerchandiseRequestLine::factory()->for($order)->create(['requested_pallets' => 5, 'units_per_pallet' => 100]);
        $first = $this->dispatch($order, GoodsDispatch::STATUS_COMPLETED, 1);
        $second = $this->dispatch($order, GoodsDispatch::STATUS_SENT, 2);
        $current = $this->dispatch($order, GoodsDispatch::STATUS_PREPARING, 3);
        $cancelled = $this->dispatch($order, GoodsDispatch::STATUS_CANCELLED, 4);
        $this->dispatchLine($first, $line, 1);
        $this->dispatchLine($second, $line, 1);
        $warehouse = Warehouse::factory()->create(['client_id' => $order->client_id, 'active' => true]);
        $scope = ['client_id' => $order->client_id, 'warehouse_id' => $warehouse->id];
        $transport = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'service' => 'Reparto ficticio', 'zone' => 'Norte',
            'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00', 'working_days' => [1], 'holidays' => [],
        ]);
        $manifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $transport->id, 'departure_date' => today(), 'cutoff_at' => now(),
            'vehicle_type' => 'rigid', 'vehicle_plate' => '9003ZZZ', 'created_by' => $operator->id,
            'signed_at' => now()->subHours(6),
        ]);
        $manifest->shipments()->create([
            'goods_dispatch_id' => $first->id, 'assigned_by' => $operator->id, 'previous_transport' => [],
            'delivered_at' => now()->subHour(),
        ]);
        OperationalTaskScope::query()->create($scope + ['user_id' => $operator->id, 'enabled' => true]);

        $this->dispatchLine($current, $line, 1)->update(['loaded_partial_units' => 25, 'loading_notes' => 'Nota interna ficticia']);
        $this->dispatchLine($cancelled, $line, 5);
        StockReservation::query()->create([
            'client_id' => $order->client_id, 'merchandise_request_id' => $order->id,
            'merchandise_request_line_id' => $line->id, 'remaining_units' => 150,
        ]);
        $otherOrder = MerchandiseRequest::factory()->create([
            'status' => MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ]);
        $foreign = $this->dispatch($order, GoodsDispatch::STATUS_SENT, 5);
        $foreign->update(['client_id' => $otherOrder->client_id]);
        $this->dispatchLine($foreign, $line, 5);
        app(AuditLogService::class)->record(
            event: 'merchandise_request_status_changed',
            module: 'merchandise_requests',
            description: 'Cambio ficticio',
            auditable: $order,
            user: $operator,
            oldValues: ['status' => MerchandiseRequest::STATUS_PREPARING],
            newValues: ['status' => MerchandiseRequest::STATUS_PARTIALLY_FULFILLED],
        );

        $response = $this->actingAs($operator)->get(route('merchandise-requests.show', $order));
        $response->assertOk()->assertSee(route('dispatches.show', $first))
            ->assertSee(route('dispatch-manifests.show', $manifest))->assertSee('Entrega confirmada')
            ->assertSee(route('dispatches.delivery-note', $first))->assertSee(route('dispatches.delivery-note', $second))
            ->assertDontSee(route('dispatches.delivery-note', $cancelled))
            ->assertSee('Operaria de prueba')->assertSee('Nota interna ficticia');
        $detail = $response->viewData('detail');
        $this->assertSame(500, $detail['requested_units']);
        $this->assertSame(200, $detail['sent']['units']);
        $this->assertSame(125, $detail['prepared']['units']);
        $this->assertSame(25, $detail['prepared']['peak_units']);
        $this->assertSame(300, $detail['pending_units']);
        $this->assertSame(300, $detail['lines']->first()['pending_units']);
        $this->assertSame(2, $detail['progress']['sent_shipments']);
        $this->assertSame(1, $detail['progress']['delivered_shipments']);
        $this->assertSame([
            'requested_units' => 500, 'target_units' => 500, 'reserved_units' => 150,
            'prepared_units' => 125, 'served_units' => 200, 'pending_units' => 300, 'unserved_units' => 0,
        ], $detail['progress']['lines'][$line->id]);
        $filters = ['status' => MerchandiseRequest::STATUS_PARTIALLY_FULFILLED];
        $orderList = route('merchandise-requests.index', $filters);
        $warehouseList = $this->get(route('dispatches.requests.index', $filters));
        $warehouseList->assertOk()->assertSee('Continuar pedido');
        $this->assertEquals($detail['progress'], $warehouseList->viewData('progressByOrder')[$order->id]);
        $this->get(route('dispatches.requests.show', $order))->assertOk()->assertSee('Historial de viajes');
        $this->assertDatabaseCount('inventory_movements', 0);

        $customerRole = Role::whereSlug(Role::CLIENTE)->firstOrFail();
        $customer = User::factory()->withRole($customerRole)->create(['client_id' => $order->client_id]);
        $this->actingAs($customer)->get(route('merchandise-requests.show', $order))->assertOk()
            ->assertSee(route('client-goods-receipts.dispatches.download', $first))->assertSee('Entrega confirmada')
            ->assertSee('200 de 500 uds. expedidas')
            ->assertDontSee(route('dispatch-manifests.show', $manifest))
            ->assertDontSee(route('dispatches.show', $first))->assertDontSee(route('dispatches.delivery-note', $first))
            ->assertDontSee('Operaria de prueba')->assertDontSee('Nota interna ficticia');
        $listing = $this->get($orderList);
        $listing->assertOk()->assertSee('200 uds. expedidas · 300 pendientes')
            ->assertDontSee($otherOrder->referenceCode())->assertDontSee(route('dispatches.requests.show', $order));
        $this->assertEquals($detail['progress'], $listing->viewData('progressByOrder')[$order->id]);
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('200 de 500 uds. expedidas')
            ->assertDontSee($otherOrder->referenceCode())
            ->assertDontSee('Nota interna ficticia');

        $order->update(['status' => MerchandiseRequest::STATUS_COMPLETED, 'remainder_closed_at' => now()]);
        $closed = $this->get(route('merchandise-requests.show', $order));
        $closed->assertOk()->assertSee('Sin servir al cierre');
        $this->assertSame(0, $closed->viewData('detail')['progress']['pending_units']);
        $this->assertSame(300, $closed->viewData('detail')['progress']['unserved_units']);

        $outsider = User::factory()->withRole($customerRole)->for(Client::factory())->create();
        $this->actingAs($outsider)->get(route('merchandise-requests.show', $order))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()
            ->assertDontSee($order->referenceCode())
            ->assertDontSee('200 de 500 uds. expedidas');
    }

    public function test_a_completed_order_displays_the_saved_deca_and_allocated_physical_quantities(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $operator = User::factory()->withRole(Role::whereSlug(Role::ADMINISTRACION)->firstOrFail())->create();
        $order = MerchandiseRequest::factory()->create(['status' => MerchandiseRequest::STATUS_COMPLETED]);
        $line = MerchandiseRequestLine::factory()->for($order)->create(['requested_pallets' => 1, 'units_per_pallet' => 100]);
        $dispatch = $this->dispatch($order, GoodsDispatch::STATUS_COMPLETED, 1);
        $physicalLine = $this->dispatchLine($dispatch, $line, 1);
        $stock = StockPallet::factory()->for($line->item)->create(['location_text' => 'Pasillo de prueba A02']);
        $physicalLine->allocations()->create([
            'stock_pallet_id' => $stock->id,
            'lot' => 'FICTICIO-2401', 'location_text' => 'Pasillo de prueba A02', 'units_per_pallet' => 97,
            'loaded_pallets' => 1, 'loaded_partial_units' => 3, 'selected_peaks' => ['1' => 3],
        ]);
        Storage::fake('local')->put('deca/u024-ficticio.pdf', '%PDF-1.4 fixture U02.4');
        $document = DecaDocument::query()->create([
            'number' => 'DECA-PRUEBA-U024',
            'created_by' => $operator->id,
            'submission_key' => (string) Str::uuid(),
            'carrier_key' => 'propio',
            'transport_date' => now()->toDateString(),
            'snapshot' => [
                'carrier' => ['name' => 'Transportista ficticio'],
                'tractor_plate' => '0000BBB',
                'shipper_name' => 'Empresa ficticia',
                'origin' => 'Muelle de prueba',
                'destination' => 'Destino de prueba',
                'goods' => 'Material ficticio',
                'weight_kg' => 80,
            ],
            'public_token' => 'u024-test-fixture',
            'public_url' => 'https://example.test/deca/u024-test-fixture',
            'pdf_path' => 'deca/u024-ficticio.pdf',
            'pdf_sha256' => hash('sha256', '%PDF-1.4 fixture U02.4'),
            'pdf_size' => strlen('%PDF-1.4 fixture U02.4'),
            'issued_at' => now(),
            'retain_until' => now()->addYear(),
        ]);
        $dispatch->update(['deca_document_id' => $document->id]);
        $detailUrl = route('merchandise-requests.show', $order);
        $response = $this->actingAs($operator)->get($detailUrl);
        $response->assertOk()->assertSee('FICTICIO-2401')->assertSee('Pasillo de prueba A02')
            ->assertSee(route('deca.show', $document))->assertSee(route('deca.download', $document))
            ->assertDontSee('u024-test-fixture');
        $detail = $response->viewData('detail');
        $this->assertSame(100, $detail['sent']['units']);
        $this->assertSame(1, $detail['sent']['pallets']);
        $this->assertSame(3, $detail['sent']['peak_units']);
        $this->assertSame(0, $detail['pending_units']);
        $this->get(route('deca.show', $document))->assertOk()->assertSee($document->number);
        $this->get(route('deca.download', $document))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('dispatches.delivery-note', $dispatch))->assertOk();

        $customer = User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())
            ->create(['client_id' => $order->client_id]);
        $this->actingAs($customer)->get($detailUrl)->assertOk()
            ->assertDontSee('Pasillo de prueba A02')->assertDontSee(route('deca.download', $document));
        $this->get(route('deca.download', $document))->assertForbidden();
        $this->get(route('client-goods-receipts.dispatches.download', $dispatch))->assertOk();
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function dispatch(MerchandiseRequest $order, string $status, int $sequence): GoodsDispatch
    {
        return GoodsDispatch::factory()->create([
            'merchandise_request_id' => $order->id, 'client_id' => $order->client_id,
            'status' => $status, 'shipment_sequence' => $sequence,
            'sent_at' => in_array($status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED]) ? now()->subHours(6 - $sequence) : null,
        ]);
    }

    private function dispatchLine(GoodsDispatch $dispatch, MerchandiseRequestLine $line, ?int $pallets): GoodsDispatchLine
    {
        return GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'source_request_line_id' => $line->id, 'item_id' => $line->item_id,
            'requested_pallets' => $line->requested_pallets, 'units_per_pallet' => $line->units_per_pallet,
            'loaded_pallets' => $pallets, 'confirmed_at' => $pallets === null ? null : now()->subHour(),
        ]);
    }
}
