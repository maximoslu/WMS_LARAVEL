<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockPutaway;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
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

    public function test_unlocated_stock_proposals_require_physical_available_stock_and_an_authorized_warehouse(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $shared = Warehouse::factory()->create(['client_id' => null]);
        $elsewhere = Warehouse::factory()->for($client)->create();
        $otherWarehouse = Warehouse::factory()->for($other)->create();
        $inactive = Warehouse::factory()->for($client)->create(['active' => false]);
        $item = Item::factory()->for($client)->create(['sku' => 'SKU-SIN-UBICAR']);
        $otherItem = Item::factory()->for($other)->create(['sku' => 'SKU-OTRO-TITULAR']);
        $blockedItem = Item::factory()->for($client)->create(['status' => Item::STATUS_BLOCKED]);
        $admin = $this->staff(Role::ADMINISTRACION);
        OperationalTaskScope::query()->create(['user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $shared->id, 'enabled' => true]);

        $visible = $this->unlocatedBatch($item, $shared, ['lot' => 'LOTE-VISIBLE']);
        $otherClient = $this->unlocatedBatch($otherItem, $shared);
        $otherNave = $this->unlocatedBatch($item, $elsewhere, ['lot' => null]);
        $located = $this->unlocatedBatch($item, $shared, ['location_id' => Location::factory()->for($shared)->create()->id]);
        DB::table('stock_pallets')->where('id', $located->id)->update(['unlocated_warehouse_id' => $shared->id]);
        $this->unlocatedBatch($item, $shared, ['unlocated_warehouse_id' => null]);
        $this->unlocatedBatch($item, $otherWarehouse);
        $this->unlocatedBatch($item, $inactive);
        $this->unlocatedBatch($item, $shared, ['active' => false]);
        $this->unlocatedBatch($item, $shared, ['status' => StockPallet::STATUS_BLOCKED]);
        $this->unlocatedBatch($item, $shared, ['stock_category' => StockPallet::CATEGORY_OBSOLETE]);
        $this->unlocatedBatch($item, $shared, ['quantity_units' => 0]);
        $this->unlocatedBatch($item, $shared, ['quantity_units' => -5]);
        $this->unlocatedBatch($blockedItem, $shared);
        $inconsistentItem = $this->unlocatedBatch($otherItem, $shared);
        DB::table('stock_pallets')->where('id', $inconsistentItem->id)->update(['client_id' => $client->id]);

        $url = route('shift-board.proposals', ['type' => 'ubicacion']);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertViewHas('proposals', fn (Paginator $page) => $page->getCollection()->pluck('source_id')->map(intval(...))->all() === [$visible->id])
            ->assertSee('Ubicación pendiente')->assertSee('SKU-SIN-UBICAR')->assertSee('Partida #'.$visible->id)
            ->assertSee('Lote LOTE-VISIBLE')->assertSee('40 unidades registradas')->assertSee($shared->name)
            ->assertSee('responsable con acceso a Reubicar stock')->assertDontSee('Abrir Reubicar stock');
        $this->get(route('shift-board.proposals', ['type' => 'ubicacion', 'warehouse_id' => $elsewhere->id]))
            ->assertOk()->assertSee('No hay propuestas pendientes');
        $this->actingAs($this->staff(Role::SUPERADMIN))->get($url)->assertOk()
            ->assertViewHas('proposals', fn (Paginator $page) => $page->getCollection()->pluck('source_id')->map(intval(...))->sort()->values()->all()
                === [$visible->id, $otherClient->id, $otherNave->id])
            ->assertDontSee('Lote NO LOTE');
        $scopedSuperadmin = $this->staff(Role::SUPERADMIN);
        $scopedSuperadmin->forceFill(['client_id' => $client->id])->save();
        $this->actingAs($scopedSuperadmin)->get($url)->assertOk()->assertSee('SKU-SIN-UBICAR')->assertDontSee('SKU-OTRO-TITULAR')
            ->assertDontSee('Abrir Reubicar stock');
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('operational_tasks', 0);
        $this->assertDatabaseCount('stock_putaways', 0);
    }

    public function test_proposal_disappears_after_the_existing_whole_stock_relocation(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $destination = Location::factory()->for($warehouse)->create();
        $inactiveDestination = Location::factory()->for($warehouse)->create(['active' => false]);
        $stock = $this->unlocatedBatch(Item::factory()->for($client)->create(), $warehouse, ['lot' => 'UBICA-QA']);
        $identifiers = ['client_id' => $client->id, 'item_id' => $stock->item_id, 'stock_pallet_id' => $stock->id];
        $url = route('shift-board.proposals', ['type' => 'ubicacion']);
        $origin = route('stock.relocations.create', $identifiers);
        $admin = $this->staff(Role::SUPERADMIN);

        $this->actingAs($admin)->get($url)->assertOk()->assertSee($origin)->assertSee('40 unidades registradas');
        $this->get($origin)->assertOk()->assertSee('UBICA-QA');
        $this->assertNull($stock->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->post(route('stock.relocations.store'), $identifiers + ['destination_location_id' => $inactiveDestination->id])
            ->assertSessionHasErrors('destination_location_id');
        $this->get($url)->assertOk()->assertSee($origin);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->post(route('stock.relocations.store'), $identifiers + ['destination_location_id' => $destination->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('No hay propuestas pendientes');
        $this->assertSame($destination->id, $stock->fresh()->location_id);
        $this->assertNull($stock->fresh()->unlocated_warehouse_id);
        $this->assertSame(40, $stock->fresh()->quantity_units);
        $this->assertDatabaseHas('inventory_movements', [
            'movement_type' => InventoryMovement::TRANSFER, 'from_location_id' => null,
            'from_warehouse_id' => $warehouse->id, 'to_location_id' => $destination->id, 'units_delta' => 0,
        ]);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('operational_tasks', 0);
    }

    public function test_a_proposed_batch_without_origin_cannot_enter_guided_putaway(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $stock = $this->unlocatedBatch(Item::factory()->for($client)->create(), $warehouse);
        $admin = $this->staff(Role::SUPERADMIN);
        $ledger = app(InventoryMovementService::class);
        $receipt = $ledger->record([], $ledger->snapshot($stock), InventoryMovement::RECEIPT, 'qa-receipt-no-loc', (string) Str::uuid());
        $unit = app(LogisticUnits::class)->issue($stock, 0, [], (string) Str::uuid(), $admin);
        $task = new OperationalTask(['client_id' => $client->id, 'warehouse_id' => $warehouse->id]);

        $this->actingAs($admin)->get(route('shift-board.proposals', ['type' => 'ubicacion']))
            ->assertOk()->assertSee('Partida #'.$stock->id);
        try {
            app(StockPutaway::class)->register($task, $receipt->id, $unit->id);
            $this->fail('El piloto guiado exige una ubicación física de origen.');
        } catch (HttpException $error) {
            $this->assertSame(422, $error->getStatusCode());
            $this->assertSame('El movimiento debe identificar una ubicación de origen.', $error->getMessage());
        }
        $this->assertDatabaseCount('stock_putaways', 0);
        $this->assertDatabaseCount('operational_tasks', 0);
    }

    private function unlocatedBatch(Item $item, Warehouse $warehouse, array $overrides = []): StockPallet
    {
        return StockPallet::factory()->for($item)->create($overrides + [
            'location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $warehouse->id,
            'quantity_units' => 40, 'units_per_pallet' => 20, 'full_pallets' => 0, 'warehouse_pallets' => 0, 'peak_1' => 0,
        ]);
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
