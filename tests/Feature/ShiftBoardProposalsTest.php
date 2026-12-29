<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ShiftBoardProposalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_proposals_are_scoped_by_client_and_warehouse_even_on_shared_premises(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true, 'name' => 'Cliente fuera de ámbito']);
        $shared = Warehouse::factory()->create(['active' => true, 'client_id' => null]);
        $unassigned = Warehouse::factory()->for($client)->create(['active' => true, 'name' => 'Nave fuera de ámbito']);
        $admin = $this->staff(Role::ADMINISTRACION);
        $unscoped = $this->staff(Role::ADMINISTRACION);
        OperationalTaskScope::query()->create(['user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $shared->id, 'enabled' => true]);

        $receipt = $this->receipt($client, $shared, 'ENT-VISIBLE', $admin);
        $this->receipt($other, $shared, 'ENT-CLIENTE-AJENO', $admin);
        $this->receipt($client, $unassigned, 'ENT-NAVE-AJENA', $admin);
        $this->manifest($other, $shared, 'CARGA-AJENA', $admin);

        $url = route('shift-board.proposals');
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->staff(Role::ALMACEN))->get($url)->assertForbidden();
        $this->actingAs($this->staff(Role::CLIENTE))->get($url)->assertForbidden();
        $this->actingAs($unscoped)->get($url)->assertOk()->assertSee('No hay propuestas pendientes');
        $this->actingAs($admin)->get(route('shift-board.index', ['client_id' => $client->id]))
            ->assertOk()->assertSee(route('shift-board.proposals', ['client_id' => $client->id]));
        $this->get($url)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('ENT-VISIBLE')->assertSee(route('goods-receipts.show', $receipt))
            ->assertDontSee('ENT-CLIENTE-AJENO')->assertDontSee('ENT-NAVE-AJENA')->assertDontSee('CARGA-AJENA')
            ->assertDontSee('Cliente fuera de ámbito')->assertDontSee('Nave fuera de ámbito');
        $this->get(route('shift-board.proposals', ['client_id' => $other->id, 'warehouse_id' => $shared->id]))
            ->assertOk()->assertSee('No hay propuestas pendientes')->assertDontSee('ENT-CLIENTE-AJENO');
        $this->getJson(route('shift-board.proposals', ['type' => 'inventado']))->assertUnprocessable();
        $this->post($url)->assertMethodNotAllowed();
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('operational_tasks', 0);
    }

    public function test_sources_are_deduplicated_reclassified_and_removed_as_work_advances(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $admin = $this->staff(Role::SUPERADMIN);
        $receipt = $this->receipt($client, $warehouse, 'ENT-PENDIENTE', $admin);
        $manifest = $this->manifest($client, $warehouse, 'QA001-CARGA', $admin);
        $count = $this->openCount($client, $warehouse, $admin);
        $this->receipt($client, $warehouse, 'ENT-YA-ASIGNADA', $admin, withTask: true);
        $url = route('shift-board.proposals');
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertViewHas('proposals', fn (Paginator $page) => $page->getCollection()->pluck('type')->all() === ['carga', 'recepcion', 'recuento'])
            ->assertSee('QA001-CARGA')->assertSee('Recuento #'.$count->id)
            ->assertSee(route('dispatch-manifests.show', $manifest))
            ->assertSee(route('stock.counts.show', $count))
            ->assertDontSee('ENT-YA-ASIGNADA');
        $this->get($url)->assertOk()->assertViewHas('proposals', fn (Paginator $page) => $page->count() === 3);
        $this->assertDatabaseCount('operational_tasks', 1);
        $this->assertDatabaseCount('operational_task_events', 0);
        $this->assertDatabaseCount('inventory_movements', 0);

        config(['shift_board.proposal_priorities.recuento' => -5]);
        $this->get($url)->assertOk()->assertViewHas('proposals',
            fn (Paginator $page) => $page->getCollection()->pluck('type')->all() === ['recuento', 'carga', 'recepcion']);

        $manifest->update(['signed_at' => now()]);
        $this->get(route('shift-board.proposals', ['type' => 'carga']))->assertOk()->assertSee('No hay propuestas pendientes');
        $this->get(route('shift-board.proposals', ['type' => 'expedicion']))->assertOk()
            ->assertViewHas('proposals', fn (Paginator $page) => $page->count() === 1)->assertSee('QA001-CARGA');
        GoodsDispatch::query()->whereIn('id', $manifest->shipments()->pluck('goods_dispatch_id'))
            ->update(['status' => GoodsDispatch::STATUS_SENT]);
        $receipt->update(['status' => GoodsReceipt::STATUS_CONFIRMED, 'stock_applied_at' => now()]);
        $count->countLines()->update(['state' => 'matched']);
        $this->get($url)->assertOk()->assertSee('No hay propuestas pendientes');
    }

    private function staff(string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create();
    }

    private function receipt(Client $client, Warehouse $warehouse, string $reference, User $admin, bool $withTask = false): GoodsReceipt
    {
        $notice = InboundNotice::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $admin->id,
            'expected_on' => '2026-12-29',
        ]);
        $receipt = GoodsReceipt::factory()->for($client)->create([
            'inbound_notice_id' => $notice->id, 'status' => GoodsReceipt::STATUS_PENDING_REVIEW,
            'stock_applied_at' => null, 'receipt_number' => $reference,
        ]);
        GoodsReceiptLine::factory()->for($receipt)->create();

        if ($withTask) {
            OperationalTask::query()->create([
                'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $admin->id,
                'kind' => 'recepcion', 'source_type' => 'receipt', 'source_id' => $receipt->id,
                'occurrence' => 'qa-propuesta', 'creation_key' => (string) Str::uuid(),
                'priority' => 3, 'status' => OperationalTask::PENDING, 'version' => 1,
            ]);
        }

        return $receipt;
    }

    private function manifest(Client $client, Warehouse $warehouse, string $plate, User $admin): DispatchManifest
    {
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $service = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Transportista ficticio', 'carrier_tax_id' => 'QA001',
            'service' => 'Servicio ficticio', 'zone' => 'Muelle QA001',
            'timezone' => 'Europe/Madrid', 'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $manifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $service->id, 'departure_date' => '2026-12-28',
            'cutoff_at' => '2026-12-28 15:00:00', 'vehicle_plate' => $plate, 'vehicle_type' => 'rigid', 'created_by' => $admin->id,
        ]);
        foreach (GoodsDispatch::factory()->count(2)->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]) as $dispatch) {
            $manifest->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'assigned_by' => $admin->id, 'previous_transport' => []]);
        }

        return $manifest;
    }

    private function openCount(Client $client, Warehouse $warehouse, User $admin): StockInventorySession
    {
        $count = StockInventorySession::query()->create([
            'uuid' => (string) Str::uuid(), 'client_id' => $client->id, 'mode' => StockInventorySession::MODE_BLIND,
            'status' => StockInventorySession::STATUS_IN_PROGRESS, 'scope_filters' => [], 'started_by' => $admin->id, 'started_at' => now(),
        ]);
        foreach (Location::factory()->count(2)->for($warehouse)->create() as $location) {
            $counted = $count->locations()->create([
                'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'location_id' => $location->id,
                'scope_key' => 'location:'.$location->id, 'warehouse_code' => $warehouse->code,
                'warehouse_name' => $warehouse->name, 'location_code' => $location->code, 'location_label' => $location->code,
                'check_state' => 'pending',
            ]);
            $count->countLines()->create([
                'stock_inventory_location_id' => $counted->id, 'identity' => [], 'expected_units' => 1,
                'stock_signature' => str_repeat('0', 64), 'state' => 'first',
            ]);
        }

        return $count;
    }
}
