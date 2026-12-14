<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DecaDocument;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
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
        $this->dispatchLine($current, $line, 1)->update(['loaded_partial_units' => 25, 'loading_notes' => 'Nota interna ficticia']);
        $this->dispatchLine($cancelled, $line, 5);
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
        $this->assertDatabaseCount('inventory_movements', 0);

        $customerRole = Role::whereSlug(Role::CLIENTE)->firstOrFail();
        $customer = User::factory()->withRole($customerRole)->create(['client_id' => $order->client_id]);
        $this->actingAs($customer)->get(route('merchandise-requests.show', $order))->assertOk()
            ->assertSee(route('client-goods-receipts.dispatches.download', $first))
            ->assertDontSee(route('dispatches.show', $first))->assertDontSee(route('dispatches.delivery-note', $first))
            ->assertDontSee('Operaria de prueba')->assertDontSee('Nota interna ficticia');
        $outsider = User::factory()->withRole($customerRole)->for(Client::factory())->create();
        $this->actingAs($outsider)->get(route('merchandise-requests.show', $order))->assertForbidden();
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
