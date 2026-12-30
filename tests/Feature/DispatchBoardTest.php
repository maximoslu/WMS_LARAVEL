<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DispatchBoardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->seed(RoleSeeder::class);
    }

    public function test_superadministration_can_select_clients_and_warehouses_without_pending_dispatches(): void
    {
        $root = $this->user(Role::SUPERADMIN);
        $first = Client::factory()->create(['name' => 'INC006 Alfa sin pendientes']);
        $second = Client::factory()->create(['name' => 'INC006 Beta sin pendientes']);
        Client::factory()->create(['name' => 'INC006 Inactiva', 'active' => false]);
        $private = Warehouse::factory()->for($first)->create(['name' => 'INC006 Nave propia']);
        $shared = Warehouse::factory()->create(['name' => 'INC006 Nave compartida', 'client_id' => null]);
        $this->assertDatabaseCount('operational_task_scopes', 0);

        $this->actingAs($root)->get(route('dispatch-manifests.index'))->assertOk()
            ->assertSee($first->name)->assertSee($second->name)->assertDontSee('INC006 Inactiva')
            ->assertSee($private->name)->assertSee($shared->name)
            ->assertSee('Histórico de salidas y expediciones')->assertSee('Sin datos');
        $this->get(route('dispatch-manifests.index', ['client_id' => $second->id, 'warehouse_id' => $shared->id]))
            ->assertOk()->assertViewHas('scope', fn (array $scope): bool => $scope['client_id'] === $second->id && $scope['warehouse_id'] === $shared->id)
            ->assertSee('Configuración de transporte');
        $this->get(route('dispatch-manifests.index', ['client_id' => $second->id, 'warehouse_id' => $private->id]))
            ->assertOk()->assertViewHas('scope', null)->assertDontSee('Guardar servicio');

        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('dispatch_manifests', 0);
        $this->assertDatabaseCount('dispatch_transport_services', 0);
    }

    public function test_history_shows_recent_classic_departures_with_modes_and_combined_filters_without_writing(): void
    {
        $root = $this->user(Role::SUPERADMIN);
        $first = Client::factory()->create(['name' => 'INC006 Alfa']);
        $second = Client::factory()->create(['name' => 'INC006 Beta']);
        $north = Warehouse::factory()->for($first)->create(['code' => 'LAB-NORTE', 'name' => 'Nave Norte']);
        $south = Warehouse::factory()->for($first)->create(['code' => 'LAB-SUR', 'name' => 'Nave Sur']);
        $beta = Warehouse::factory()->for($second)->create(['name' => 'Nave Beta']);
        $mostRecent = $this->confirmed($first, $north, 'LAB-006-MAXIMO', 'monge', '2026-12-30 18:51:00', 400);
        $pickup = $this->confirmed($first, $south, 'LAB-006-CLIENTE', 'client', '2026-12-29 17:00:00', 45);
        $agency = $this->confirmed($second, $beta, 'LAB-006-AGENCIA', 'agency', '2025-01-03 14:15:00', 25);
        $order = MerchandiseRequest::factory()->for($first)->create(['portal_reference' => 'PEDIDO-006-231']);
        $mostRecent->update(['merchandise_request_id' => $order->id, 'shipment_sequence' => 1]);
        $movements = InventoryMovement::query()->orderBy('id')->get()->toArray();

        $this->actingAs($root)->get(route('dispatch-manifests.index'))->assertOk()
            ->assertViewHas('history', fn ($list): bool => $list->modelKeys() === [$mostRecent->id, $pickup->id, $agency->id])
            ->assertSee('MAXIMO · Transportes Monge')->assertSee('Transporte del cliente')->assertSee('Transportista de agencia')
            ->assertSee('400 uds.')->assertSee($order->referenceCode())->assertSee('Destino LAB-006-MAXIMO')
            ->assertSee(route('dispatches.show', $mostRecent), false);
        $this->get(route('dispatch-manifests.index', ['client_id' => $first->id]))
            ->assertOk()->assertSee($mostRecent->dispatchNumber())->assertSee($pickup->dispatchNumber())->assertDontSee($agency->dispatchNumber());
        $this->get(route('dispatch-manifests.index', [
            'client_id' => $first->id, 'warehouse_id' => $north->id, 'stage' => 'sent',
            'date_from' => '2026-12-30', 'date_to' => '2026-12-30', 'referencia' => 'PEDIDO-006-231',
        ]))->assertOk()->assertSee($mostRecent->dispatchNumber())->assertDontSee($pickup->dispatchNumber())->assertDontSee($agency->dispatchNumber());
        $this->get(route('dispatch-manifests.index', ['date_from' => '2025-01-01', 'date_to' => '2025-01-31', 'referencia' => '006-AGEN']))
            ->assertOk()->assertSee($agency->dispatchNumber())->assertDontSee($mostRecent->dispatchNumber());

        $this->assertSame($movements, InventoryMovement::query()->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('goods_dispatches', 3);
        $this->assertDatabaseCount('dispatch_manifest_shipments', 0);
        $this->assertDatabaseCount('dispatch_transport_services', 0);
    }

    public function test_limited_history_proves_same_client_and_warehouse_and_does_not_infer_ambiguous_origins(): void
    {
        $root = $this->user(Role::SUPERADMIN);
        $first = Client::factory()->create(['name' => 'INC006 Cliente permitido']);
        $second = Client::factory()->create(['name' => 'INC006 Cliente ajeno']);
        $allowed = Warehouse::factory()->for($first)->create(['code' => 'PERMITIDA', 'name' => 'INC006 Nave permitida']);
        $other = Warehouse::factory()->for($first)->create(['code' => 'SIN-AMBITO', 'name' => 'INC006 Otra nave']);
        $foreign = Warehouse::factory()->for($second)->create(['name' => 'INC006 Nave ajena']);
        $operator = $this->user(Role::ALMACEN, $first);
        OperationalTaskScope::query()->create(['user_id' => $operator->id, 'client_id' => $first->id, 'warehouse_id' => $allowed->id, 'enabled' => true]);

        $own = $this->confirmed($first, $allowed, 'LAB-006-PERMITIDA', 'client', '2026-12-30 12:00:00', 30);
        $outOfScope = $this->confirmed($first, $other, 'LAB-006-SIN-AMBITO', 'client', '2026-12-30 11:00:00', 20);
        $otherCustomer = $this->confirmed($second, $foreign, 'LAB-006-AJENA', 'agency', '2026-12-30 10:00:00', 10);
        $unknown = $this->confirmed($first, null, 'LAB-006-SIN-ORIGEN', 'monge', '2026-12-30 09:00:00', 15);
        $mixed = $this->confirmed($first, $allowed, 'LAB-006-MIXTA', 'monge', '2026-12-30 08:00:00', 15);
        $mislinked = $this->confirmed($first, $foreign, 'LAB-006-CRUZADA', 'monge', '2026-12-30 07:00:00', 10);
        $movement = $this->record($mixed, $other, 20);

        $this->actingAs($operator)->get(route('dispatch-manifests.index'))->assertOk()
            ->assertSee($own->dispatchNumber())->assertDontSee($outOfScope->dispatchNumber())->assertDontSee($otherCustomer->dispatchNumber())
            ->assertDontSee($mixed->dispatchNumber())->assertDontSee($unknown->dispatchNumber())->assertDontSee($mislinked->dispatchNumber())
            ->assertDontSee($second->name)->assertDontSee($other->name);
        $this->get(route('dispatch-manifests.index', ['warehouse_id' => $other->id]))->assertNotFound();
        $this->get(route('dispatch-manifests.index', ['scope' => 'all']))->assertNotFound();
        $this->get(route('dispatch-manifests.index', ['client_id' => $second->id]))->assertNotFound();

        $this->actingAs($root)->get(route('dispatch-manifests.index'))->assertOk()
            ->assertSee($mixed->dispatchNumber())->assertSee('Varias naves')->assertSee($unknown->dispatchNumber())->assertSee('Nave sin acreditar');
        $this->get(route('dispatch-manifests.index', ['client_id' => $first->id, 'warehouse_id' => $foreign->id]))
            ->assertOk()->assertDontSee($mislinked->dispatchNumber());

        $admin = $this->user(Role::ADMINISTRACION);
        $this->actingAs($admin)->get(route('dispatch-manifests.index'))->assertOk()->assertDontSee($unknown->dispatchNumber());
        $this->get(route('dispatch-manifests.index', ['scope' => 'all']))->assertOk()
            ->assertSee($unknown->dispatchNumber())->assertSee($mixed->dispatchNumber())
            ->assertDontSee(route('dispatches.show', $unknown), false);

        $movement->replicate()->fill([
            'uuid' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(),
            'movement_type' => InventoryMovement::REVERSAL, 'units_delta' => 20, 'reversal_of_id' => $movement->id,
        ])->save();
        $this->actingAs($operator)->get(route('dispatch-manifests.index'))->assertOk()->assertSee($mixed->dispatchNumber());
    }

    public function test_history_filters_the_displayed_local_departure_date_and_paginates(): void
    {
        $root = $this->user(Role::SUPERADMIN);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $boundary = $this->confirmed($client, $warehouse, 'LAB-006-MEDIANOCHE', 'monge', '2026-12-29 23:50:00', 1);
        foreach (range(1, 21) as $minute) {
            $this->confirmed($client, $warehouse, "LAB-006-PAGINA-$minute", 'agency', sprintf('2026-12-30 12:%02d:00', $minute), 1);
        }

        $filters = ['date_from' => '2026-12-30', 'date_to' => '2026-12-30'];
        $this->actingAs($root)->get(route('dispatch-manifests.index', $filters))->assertOk()
            ->assertViewHas('history', fn ($list): bool => $list->total() === 22 && $list->count() === 20)
            ->assertDontSee($boundary->dispatchNumber());
        $this->get(route('dispatch-manifests.index', $filters + ['historico' => 2]))->assertOk()
            ->assertSee($boundary->dispatchNumber())->assertSee('30/12/2026 00:50');
        $this->get(route('dispatch-manifests.index', ['date_from' => '2026-12-29', 'date_to' => '2026-12-29']))->assertOk()
            ->assertDontSee($boundary->dispatchNumber());
    }

    private function user(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'active' => true, 'client_id' => $client?->id,
        ]);
    }

    private function confirmed(Client $client, ?Warehouse $warehouse, string $ref, string $mode, string $date, int $units): GoodsDispatch
    {
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'dispatch_number' => $ref, 'status' => GoodsDispatch::STATUS_COMPLETED, 'sent_at' => $date, 'stock_applied_at' => $date,
            'transport_mode' => $mode, 'transport_data' => ['tractor_plate' => $ref], 'camion_propio' => $mode === 'monge',
            'delivery_address_override' => true, 'delivery_address_text' => 'Destino '.$ref,
        ]);
        if ($warehouse !== null) {
            $this->record($dispatch, $warehouse, $units);
        }

        return $dispatch;
    }

    private function record(GoodsDispatch $dispatch, Warehouse $warehouse, int $units): InventoryMovement
    {
        return InventoryMovement::query()->create([
            'uuid' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(),
            'client_id' => $dispatch->client_id, 'warehouse_id' => $warehouse->id, 'from_warehouse_id' => $warehouse->id,
            'units_delta' => -$units, 'movement_type' => InventoryMovement::DISPATCH,
            'source_type' => $dispatch->getMorphClass(), 'source_id' => $dispatch->id,
            'effective_at' => $dispatch->sent_at, 'recorded_at' => $dispatch->sent_at,
        ]);
    }
}
