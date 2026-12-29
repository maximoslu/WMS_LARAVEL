<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ExecutiveOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_counts_detail_and_csv_distinguish_warehouse_evidence_from_missing_attribution(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $this->travelTo(now('Europe/Madrid')->setDate(2026, 12, 4)->setTime(8, 30, 0));
        $atlas = Client::factory()->create(['name' => 'Atlas H1']);
        $litoral = Client::factory()->create(['name' => 'Litoral H1']);
        $north = Warehouse::factory()->create(['name' => 'Nave Norte H1', 'code' => 'H1-NORTE', 'client_id' => null]);
        $south = Warehouse::factory()->for($atlas)->create(['name' => 'Nave Sur H1', 'code' => 'H1-SUR']);
        $empty = Warehouse::factory()->for($atlas)->create(['name' => 'Nave sin trazas H1', 'code' => 'H1-SIN-TRAZAS']);
        $foreignWarehouse = Warehouse::factory()->for($litoral)->create(['code' => 'H1-LITORAL']);
        $director = $this->staff(Role::ADMINISTRACION, $atlas);
        $global = $this->staff(Role::SUPERADMIN);
        $northManifest = $this->manifest($atlas, $north, $global);
        $southManifest = $this->manifest($atlas, $south, $global);
        $litoralManifest = $this->manifest($litoral, $north, $global);
        $incompatibleManifest = $this->manifest($atlas, $foreignWarehouse, $global);
        $orders = collect(MerchandiseRequest::statuses())->mapWithKeys(fn (string $status) => [$status => MerchandiseRequest::factory()->for($atlas)->create(['status' => $status, 'created_at' => '2026-09-10 07:00:00'])]);
        $sent = $orders[MerchandiseRequest::STATUS_SENT];
        $partial = $orders[MerchandiseRequest::STATUS_PARTIALLY_FULFILLED];
        $pending = $orders[MerchandiseRequest::STATUS_PENDING];
        $preparing = $orders[MerchandiseRequest::STATUS_PREPARING];
        $completed = $orders[MerchandiseRequest::STATUS_COMPLETED];
        $this->dispatch($sent, $atlas, $global, $northManifest);
        $this->dispatch($sent, $atlas, $global, $northManifest);
        $this->dispatch($partial, $atlas, $global, $northManifest);
        $this->dispatch($partial, $atlas, $global, $southManifest);
        $this->dispatch($preparing, $atlas, $global, $northManifest);
        $this->dispatch($preparing, $atlas, $global);
        $this->dispatch($pending, $litoral, $global, $litoralManifest);
        $this->dispatch($pending, $atlas, $global, $litoralManifest);
        $this->dispatch($pending, $atlas, $global, $incompatibleManifest);
        $this->dispatch($completed, $atlas, $global, $southManifest);
        $this->dispatch($completed, $atlas, $global, $northManifest, GoodsDispatch::STATUS_CANCELLED);
        $litoralOrder = MerchandiseRequest::factory()->for($litoral)->create(['status' => MerchandiseRequest::STATUS_SENT]);
        $this->dispatch($litoralOrder, $litoral, $global, $litoralManifest);

        $period = ['from' => '2026-11', 'to' => '2026-11'];
        $page = $this->actingAs($director)->get(route('executive.index', $period))->assertOk()
            ->assertSee('Pedidos por estado actual')->assertSee('5 pedidos sin nave única acreditada')
            ->assertSee('En preparación')->assertSee('Parcial pendiente')->assertDontSee('Litoral H1');
        $summary = $page->viewData('orders');
        $this->assertSame(7, $summary['total']);
        $this->assertSame(5, $summary['unattributed']);
        $this->assertSame([1, 1, 1, 1, 1, 1, 1], array_values($summary['counts']));
        $this->get(route('executive.index', $period + ['detail' => 'orders', 'order_attribution' => 'unattributed']))
            ->assertOk()->assertSee($partial->referenceCode())->assertSee($pending->referenceCode())->assertSee($preparing->referenceCode())
            ->assertDontSee(route('merchandise-requests.show', $sent))->assertDontSee(route('merchandise-requests.show', $litoralOrder));

        $northFilter = $period + ['warehouse_id' => $north->id];
        $page = $this->get(route('executive.index', $northFilter + ['detail' => 'orders', 'order_state' => 'sent']))
            ->assertOk()->assertSee($sent->referenceCode())->assertSee(route('merchandise-requests.show', $sent))
            ->assertDontSee(route('merchandise-requests.show', $partial))->assertDontSee(route('merchandise-requests.show', $litoralOrder));
        $this->assertSame(1, $page->viewData('orders')['total']);
        $this->assertSame(1, $page->viewData('detailRows')->total());
        $this->get(route('merchandise-requests.show', $sent))->assertOk();
        $csv = $this->get(route('executive.export', $northFilter))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Total pedidos del ámbito";0;0;0;1;0;0;0;1', $csv);
        $this->assertStringContainsString('"Pedidos sin nave única acreditada en el ámbito de clientes";5', $csv);
        $this->assertStringNotContainsString('Litoral H1', $csv);

        $emptyFilter = $period + ['warehouse_id' => $empty->id];
        $page = $this->get(route('executive.index', $emptyFilter))->assertOk()->assertSee('La nave seleccionada carece de pedidos con atribución acreditada.');
        $this->assertNull($page->viewData('orders')['total']);
        $this->assertStringContainsString('"Pedidos atribuidos a la nave";"No disponible"',
            $this->get(route('executive.export', $emptyFilter))->assertOk()->streamedContent());
        $this->get(route('executive.index', $period + ['client_id' => $litoral->id, 'detail' => 'orders']))->assertNotFound();
        $this->get(route('executive.export', $period + ['warehouse_id' => $foreignWarehouse->id]))->assertNotFound();
        $this->getJson(route('executive.index', $period + ['detail' => 'orders', 'order_state' => 'prepared']))->assertUnprocessable();
        $this->actingAs($global)->get(route('executive.index', $northFilter + ['detail' => 'orders']))->assertOk()
            ->assertViewHas('orders', fn (array $data) => $data['total'] === 2)
            ->assertSee(route('merchandise-requests.show', $sent))->assertSee(route('merchandise-requests.show', $litoralOrder));
        $this->actingAs($this->staff(Role::CLIENTE, $atlas))->get(route('executive.index', $period + ['detail' => 'orders']))->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('operational_tasks', 0);
    }

    public function test_stage_and_coverage_filters_are_retained_during_pagination(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        MerchandiseRequest::factory()->for($client)->count(42)->create(['status' => MerchandiseRequest::STATUS_PENDING]);
        MerchandiseRequest::factory()->for($client)->create(['status' => MerchandiseRequest::STATUS_DRAFT]);
        $filters = ['detail' => 'orders', 'order_state' => 'pending', 'order_attribution' => 'unattributed'];
        $page = $this->actingAs($this->staff(Role::ADMINISTRACION, $client))->get(route('executive.index', $filters))->assertOk();
        $rows = $page->viewData('detailRows');
        $this->assertCount(40, $rows);
        $this->assertSame(42, $rows->total());
        $this->assertStringContainsString('order_state=pending', $rows->nextPageUrl());
        $this->assertStringContainsString('order_attribution=unattributed', $rows->nextPageUrl());
        $this->assertCount(2, $this->get(route('executive.index', $filters + ['orders_page' => 2]))->assertOk()->viewData('detailRows'));
    }

    private function staff(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client?->id]);
    }

    private function manifest(Client $client, Warehouse $warehouse, User $actor): DispatchManifest
    {
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $service = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Transportista ficticio', 'carrier_tax_id' => 'QA001',
            'service' => 'H1', 'zone' => 'Ensayo', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00', 'working_days' => [1], 'holidays' => [],
        ]);

        return DispatchManifest::query()->create($scope + [
            'transport_service_id' => $service->id, 'departure_date' => '2026-10-19', 'cutoff_at' => '2026-10-19 15:00:00',
            'vehicle_plate' => '0000AAA', 'vehicle_type' => 'rigid', 'created_by' => $actor->id,
        ]);
    }

    private function dispatch(
        MerchandiseRequest $order,
        Client $client,
        User $actor,
        ?DispatchManifest $manifest = null,
        string $status = GoodsDispatch::STATUS_PREPARING,
    ): void {
        $previousSequence = GoodsDispatch::query()->where('merchandise_request_id', $order->id)->max('shipment_sequence');
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'merchandise_request_id' => $order->id, 'status' => $status,
            'shipment_sequence' => (int) $previousSequence + 1,
        ]);
        $manifest?->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'assigned_by' => $actor->id, 'previous_transport' => []]);
    }
}
