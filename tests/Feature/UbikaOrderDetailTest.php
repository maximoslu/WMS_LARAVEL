<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
