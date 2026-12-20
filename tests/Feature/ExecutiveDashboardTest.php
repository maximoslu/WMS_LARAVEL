<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DailyOperationDay;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\LogisticsBilling;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_use_madrid_dates_and_distinguish_reversed_stock_from_document_counts(): void
    {
        $this->withoutVite();
        $this->travelTo(now('Europe/Madrid')->setDate(2026, 12, 2)->setTime(8, 0));
        $this->seed(RoleSeeder::class);
        $admin = $this->actor(Role::ADMINISTRACION);
        $client = Client::factory()->create(['name' => 'Norte 3PL · Ensayo']);
        $first = Warehouse::factory()->for($client)->create(['name' => 'Nave A de ensayo', 'code' => 'U13-A']);
        $second = Warehouse::factory()->for($client)->create(['name' => 'Nave B de ensayo', 'code' => 'U13-B']);
        $receipt = (new GoodsReceipt)->getMorphClass();
        $dispatch = (new GoodsDispatch)->getMorphClass();
        $this->movement($client, $first, InventoryMovement::RECEIPT, 100, '2026-10-31 23:30:00', $receipt, 7);
        $this->movement($client, $second, InventoryMovement::RECEIPT, 20, '2026-11-04 10:00:00', $receipt, 7);
        $this->movement($client, $first, InventoryMovement::DISPATCH, -75, '2026-11-07 10:00:00', $dispatch, 11);
        $reversed = $this->movement($client, $first, InventoryMovement::RECEIPT, 10, '2026-11-03 10:00:00', $receipt, 8);
        $this->movement($client, $first, InventoryMovement::REVERSAL, -10, '2026-11-10 10:00:00', $receipt, 8, $reversed);
        $this->movement($client, $first, InventoryMovement::TRANSFER, 999, '2026-11-11 10:00:00', null, null);
        $this->movement($client, $first, InventoryMovement::RECEIPT, 999, '2026-11-30 23:30:00', $receipt, 9);
        DailyOperationDay::query()->create([
            'client_id' => $client->id, 'operation_date' => '2026-11-30', 'opening_pallets' => 12,
            'expected_pallets_tomorrow' => 11, 'created_by' => $admin->id,
        ]);

        OperationalTask::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $first->id, 'created_by' => $admin->id, 'closed_by' => $admin->id,
            'kind' => 'picking', 'source_type' => 'picking', 'source_id' => 42, 'occurrence' => 'base', 'creation_key' => (string) Str::uuid(),
            'priority' => 3, 'status' => OperationalTask::CLOSED, 'version' => 2,
            'started_at' => '2026-11-12 08:00:00', 'closed_at' => '2026-11-12 08:45:00',
        ]);
        $service = DispatchTransportService::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $first->id, 'mode' => 'own', 'service' => 'Ruta ficticia',
            'zone' => 'Norte', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00', 'working_days' => [1, 2, 3], 'holidays' => [],
        ]);
        $manifest = DispatchManifest::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $first->id, 'transport_service_id' => $service->id,
            'departure_date' => '2026-11-15', 'cutoff_at' => '2026-11-15 15:00:00', 'vehicle_type' => 'rigid', 'vehicle_plate' => 'FICTICIO-1', 'created_by' => $admin->id,
        ]);
        $shipment = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => '2026-11-15 14:59:59']);
        $manifest->shipments()->create(['goods_dispatch_id' => $shipment->id, 'assigned_by' => $admin->id, 'previous_transport' => []]);

        $octoberReceipt = $this->movement($client, $first, InventoryMovement::RECEIPT, 16, '2026-10-25 10:00:00', $receipt, 12);
        $this->movement($client, $first, InventoryMovement::REVERSAL, -16, '2026-11-02 10:00:00', $receipt, 12, $octoberReceipt);

        $filters = ['client_id' => $client->id, 'from' => '2026-11', 'to' => '2026-11'];
        $view = $this->actingAs($admin)->get(route('executive.index', $filters))->assertOk()->assertSee('Cuadro de mando de Dirección');
        $data = $view->viewData('data');
        $this->assertSame(['received_units' => 120, 'shipped_units' => 75, 'receipts' => 1, 'dispatches' => 1], $data['totals']);
        $this->assertSame(11, (int) $data['occupancy']['history']['2026-11']->pallets);
        $this->assertSame(2700, $data['tasks']['by_kind'][0]['seconds']);
        $this->assertSame(1, $data['shipments']['on_time']);
        $this->assertSame(1, $data['shipments']['measured']);
        $this->assertSame(16, $view->viewData('previousOps')['received_units']);
        $twoMonths = $this->get(route('executive.index', array_replace($filters, ['from' => '2026-10'])))->assertOk()->viewData('data');
        $this->assertSame(0, $twoMonths['trend'][0]['received_units']);
        $this->assertSame(120, $twoMonths['totals']['received_units']);
        $this->assertNull($data['incidents']['discard_units']);

        $filtered = $this->get(route('executive.index', $filters + ['warehouse_id' => $first->id, 'detail' => 'movements']))->assertOk();
        $this->assertSame(100, $filtered->viewData('data')['totals']['received_units']);
        $this->assertSame([], $filtered->viewData('data')['occupancy']['history']);
        $this->assertFalse($filtered->viewData('finance')['available']);
        $this->assertCount(2, $filtered->viewData('detailRows'));

        $item = Item::factory()->for($client)->create(['sku' => 'PREVISION-U13', 'active' => true]);
        $location = Location::factory()->for($first)->create(['name' => 'Pasillo de prueba']);
        StockPallet::factory()->for($client)->for($item)->create(['location_id' => $location->id, 'quantity_units' => 25]);
        $locations = $this->get(route('executive.index', $filters + ['warehouse_id' => $first->id, 'detail' => 'occupied_locations']))
            ->assertOk()->assertSee('Nave A de ensayo - Pasillo de prueba');
        $this->assertSame(25, $locations->viewData('data')['occupancy']['units']);
        $this->assertSame(25, $locations->viewData('detailRows')->sole()->measure);
        $this->get(route('executive.index', $filters + ['item_id' => $item->id, 'lead_days' => 5]))
            ->assertOk()->assertSee('Confianza Insuficiente')->assertSee('Capital propio de MAXIMO')
            ->assertSee('Consulta a fecha de hoy')->assertDontSee('Consumo medio a 7, 30 y 90 días')
            ->assertSee(route('capacity-planning.index'));
        $this->movement($client, $first, InventoryMovement::DISPATCH, -90, '2026-11-14 08:00:00', $dispatch, 28, itemId: $item->id);
        $this->get(route('executive.index', $filters + ['item_id' => $item->id, 'lead_days' => 5]))
            ->assertOk()->assertSee('Consumo medio a 7, 30 y 90 días')->assertSee('7 días · 0,0')
            ->assertSee('30 días · Histórico insuficiente')->assertSee('90 días · Histórico insuficiente');
    }

    public function test_finance_keeps_stages_distinct_and_permissions_apply_to_dashboard_detail_and_csv(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['name' => 'Norte 3PL · Ensayo']);
        $other = Client::factory()->create(['name' => 'Rival 3PL · Ensayo']);
        $admin = $this->actor(Role::ADMINISTRACION, $client);
        $warehouse = Warehouse::factory()->for($other)->create(['code' => 'U13-OTHER']);
        $this->period($client, '2026-10-01', 10011, $admin, invoice: true);
        $this->period($client, '2026-11-01', 20022, $admin);
        $this->period($other, '2026-11-01', 987654, $admin);
        $serviceId = DB::table('billing_services')->insertGetId(['code' => 'U13-EXTRA', 'name' => 'Extra por conciliar', 'source' => 'extra', 'unit' => 'hour']);
        app(LogisticsBilling::class)->addExtra($client, DB::table('billing_services')->find($serviceId), [
            'performed_on' => '2026-12-05', 'operation_key' => (string) Str::uuid(), 'reference' => 'U13-EX-1',
            'quantity' => '1,25', 'evidence' => 'Parte de laboratorio',
        ], $admin);

        $filter = ['from' => '2026-10', 'to' => '2026-12', 'detail' => 'billing'];
        $page = $this->actingAs($admin)->get(route('executive.index', $filter))->assertOk()->assertSee('200,22')->assertSee('No disponible')
            ->assertDontSee('Rival 3PL');
        $finance = $page->viewData('finance');
        $this->assertSame(10011, $finance['invoiced']);
        $this->assertSame(20022, $finance['unbilled']);
        $this->assertNull($finance['draft']);
        $this->assertSame(5011, $finance['paid']);
        $this->assertSame(1, $finance['issue_count']);
        $this->assertSame(2, $finance['unbilled_services']);
        $this->assertSame(10011, collect($finance['services'])->firstWhere('service', 'Recepción')['invoiced']);
        $this->assertCount(3, $page->viewData('detailRows'));
        $csv = $this->get(route('executive.export', $filter))->assertOk()->streamedContent();
        $this->assertStringContainsString('20022', $csv);
        $this->assertStringNotContainsString('987654', $csv);
        DB::table('billing_external_documents')->where('client_id', $client->id)->update(['net_cents' => 10012]);
        $discrepancy = $this->get(route('executive.index', $filter))->assertOk()->assertSee('Requiere conciliación')->viewData('finance');
        $this->assertSame(1, $discrepancy['mismatches']);
        $this->assertNull($discrepancy['invoiced']);
        $this->assertSame(20022, $discrepancy['unbilled']);

        $this->get(route('executive.index', $filter + ['client_id' => $other->id]))->assertNotFound();
        $this->get(route('executive.export', $filter + ['warehouse_id' => $warehouse->id]))->assertNotFound();
        $this->actingAs($this->actor(Role::ALMACEN))->get(route('executive.index'))->assertForbidden();
        $this->actingAs($this->actor(Role::CLIENTE, $client))->get(route('executive.export', $filter))->assertForbidden();
    }

    public function test_cutoff_indicators_and_detail_exclude_evidence_after_the_selected_madrid_period(): void
    {
        $this->withoutVite();
        $this->travelTo(now('Europe/Madrid')->setDate(2026, 12, 4)->setTime(8, 0));
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $admin = $this->actor(Role::ADMINISTRACION, $client);
        $warehouse = Warehouse::factory()->for($client)->create();
        $manifest = $this->manifest($client, $warehouse, $admin, '2026-11-30', '2026-11-30 20:00:00');
        foreach (['2026-11-30 19:59:59', '2026-11-30 21:00:00', '2026-11-30 23:00:00'] as $timestamp) {
            $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => $timestamp]);
            $manifest->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'assigned_by' => $admin->id, 'previous_transport' => []]);
        }
        $future = $this->manifest($client, $warehouse, $admin, '2026-12-04', '2026-12-04 15:00:00');
        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => '2026-12-04 14:00:00']);
        $future->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'assigned_by' => $admin->id, 'previous_transport' => []]);

        $filters = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'from' => '2026-11', 'to' => '2026-11'];
        $november = $this->actingAs($admin)->get(route('executive.index', $filters + ['detail' => 'cutoffs']))->assertOk();
        $this->assertSame(['scheduled' => 3, 'measured' => 2, 'on_time' => 1, 'overdue' => 1], $november->viewData('data')['shipments']);
        $this->assertCount(3, $november->viewData('detailRows'));
        $unobserved = $november->viewData('detailRows')->firstWhere('measure', 'Corte vencido sin salida');
        $this->assertNotNull($unobserved);
        $this->assertNull($unobserved->concept);
        $november->assertDontSee('2026-11-30 23:00:00')->assertSee('50,0 %');
        $csv = $this->get(route('executive.export', $filters))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Expediciones en plazo";1;"Denominador acreditado";2', $csv);

        $december = $this->get(route('executive.index', array_replace($filters, ['from' => '2026-12', 'to' => '2026-12', 'detail' => 'cutoffs'])))->assertOk();
        $this->assertSame(['scheduled' => 1, 'measured' => 0, 'on_time' => 0, 'overdue' => 0], $december->viewData('data')['shipments']);
        $this->assertSame('Pendiente', $december->viewData('detailRows')->sole()->measure);
        $this->assertNull($december->viewData('detailRows')->sole()->concept);
    }

    public function test_delivery_incidents_count_only_shipments_for_the_same_client_and_selected_warehouse(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $admin = $this->actor(Role::ADMINISTRACION, $client);
        $warehouse = Warehouse::factory()->for($client)->create();
        $otherWarehouse = Warehouse::factory()->for($client)->create();
        $selected = $this->manifest($client, $warehouse, $admin, '2026-11-18', '2026-11-18 17:00:00');
        $outside = $this->manifest($client, $otherWarehouse, $admin, '2026-11-18', '2026-11-18 17:00:00');

        foreach ([[$selected, $client], [$selected, $other], [$outside, $client]] as [$manifest, $owner]) {
            $dispatch = GoodsDispatch::factory()->for($owner)->create();
            $shipment = $manifest->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'assigned_by' => $admin->id, 'previous_transport' => []]);
            $shipment->incidents()->make([
                'reported_by' => $admin->id, 'operation_key' => (string) Str::uuid(), 'category' => 'delay', 'details' => 'Ensayo',
            ])->forceFill(['created_at' => '2026-11-18 18:00:00'])->save();
        }
        $filters = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'from' => '2026-11', 'to' => '2026-11', 'detail' => 'delivery_incidents'];
        $report = $this->actingAs($admin)->get(route('executive.index', $filters))->assertOk();
        $this->assertSame(1, $report->viewData('data')['incidents']['delivery']);
        $this->assertSame($selected->id, $report->viewData('detailRows')->sole()->reference);
    }

    private function manifest(Client $client, Warehouse $warehouse, User $admin, string $date, string $cutoff): DispatchManifest
    {
        $service = DispatchTransportService::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'mode' => 'own', 'service' => 'Ruta ficticia',
            'zone' => 'Norte', 'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00', 'working_days' => [1, 2, 3], 'holidays' => [],
        ]);

        return DispatchManifest::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'transport_service_id' => $service->id,
            'departure_date' => $date, 'cutoff_at' => $cutoff, 'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB-OM017', 'created_by' => $admin->id,
        ]);
    }

    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client?->id]);
    }

    private function movement(Client $client, Warehouse $warehouse, string $kind, int $units, string $date, ?string $source, ?int $sourceId, ?int $reverse = null, ?int $itemId = null): int
    {
        return DB::table('inventory_movements')->insertGetId([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'uuid' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(),
            'movement_type' => $kind, 'source_type' => $source, 'source_id' => $sourceId, 'units_delta' => $units, 'item_id' => $itemId,
            'effective_at' => $date, 'recorded_at' => $date, 'reversal_of_id' => $reverse,
        ]);
    }

    private function period(Client $client, string $month, int $cents, User $admin, bool $invoice = false): void
    {
        $id = DB::table('billing_periods')->insertGetId([
            'client_id' => $client->id, 'month' => $month, 'reviewed_at' => now(), 'reviewed_by' => $admin->id,
            'snapshot' => json_encode(['rows' => [['service' => 'Recepción', 'cents' => $cents]],
                'total' => $cents, 'issues' => 0, 'missing_days' => [], 'verified_days' => 0], JSON_THROW_ON_ERROR),
        ]);
        if ($invoice) {
            DB::table('billing_external_documents')->insert([
                'billing_period_id' => $id, 'client_id' => $client->id, 'public_id' => (string) Str::uuid(), 'issuer' => 'Emisor ficticio',
                'external_key' => 'DOC-1', 'series' => 'U13', 'number' => '1', 'issued_on' => '2026-11-05',
                'net_cents' => $cents, 'tax_cents' => 0, 'total_cents' => $cents, 'paid_cents' => 5011,
                'pdf' => base64_encode('%PDF-1.4'), 'pdf_hash' => hash('sha256', '%PDF-1.4'), 'created_by' => $admin->id, 'created_at' => now(),
            ]);
        }
    }
}
