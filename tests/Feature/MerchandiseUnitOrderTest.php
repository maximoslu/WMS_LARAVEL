<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\OperationalTasks\TaskCommands;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\TestCase;

class MerchandiseUnitOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_and_administration_request_1800_units_once_and_prepare_two_lots_partially(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Bus::fake();
        $client = Client::factory()->create(['id' => 4, 'code' => 'TIAUTO', 'allow_unit_stock_deficit' => true]);
        $item = Item::factory()->for($client)->create(['sku' => 'PMBE0004ABF73', 'merchandise_management_mode' => 'units']);
        $warehouse = Warehouse::factory()->for($client)->create();
        $first = $this->batch($item, Location::factory()->for($warehouse)->create(['code' => 'A1-01']), 'LOTE-A', 700);
        $second = $this->batch($item, Location::factory()->for($warehouse)->create(['code' => 'A1-02']), 'LOTE-B', 600);
        $admin = $this->actor(Role::ADMINISTRACION);
        $portal = $this->actor(Role::CLIENTE, $client);
        $foreign = $this->actor(Role::CLIENTE, Client::factory()->create());
        $search = route('merchandise-requests.items.search', ['client_id' => $client->id, 'q' => $item->sku]);

        foreach ([$admin, $portal] as $operator) {
            $this->actingAs($operator)->getJson($search)->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.sku', $item->sku)
                ->assertJsonPath('data.0.stock_pallet_id', null)
                ->assertJsonPath('data.0.lot', null)
                ->assertJsonPath('data.0.available_units', 1300)
                ->assertJsonPath('data.0.quantity_max', null);
        }
        $this->actingAs($foreign)->getJson($search)->assertOk()->assertJsonCount(0, 'data');

        $payload = ['client_id' => $client->id, 'submit_action' => 'draft', 'service_level' => 'standard_24h', 'lines' => [
            ['item_id' => $item->id, 'line_type' => 'unit', 'quantity' => 1800],
        ]];
        $this->actingAs($portal)->post(route('merchandise-requests.store'), $payload)->assertSessionHasNoErrors();
        $order = MerchandiseRequest::query()->sole();
        $this->assertSame(1800, $order->lines()->sole()->requestedUnitsTotal());
        $this->assertNull($order->lines()->sole()->stock_pallet_id);

        $this->actingAs($foreign)->get(route('merchandise-requests.draft.edit', $order))->assertForbidden();
        $this->patch(route('merchandise-requests.draft.update', $order), ['submit_action' => 'draft'])->assertForbidden();
        $this->actingAs($admin)->get(route('merchandise-requests.draft.edit', $order))
            ->assertOk()->assertSeeText('EDITAR BORRADOR')->assertSee($item->sku);
        $payload['lines'][0]['quantity'] = 1750;
        $this->patch(route('merchandise-requests.draft.update', $order), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1750, $order->lines()->sole()->requestedUnitsTotal());
        $payload['lines'][0]['quantity'] = 1800;
        $payload['submit_action'] = 'submit';
        $this->actingAs($portal)->patch(route('merchandise-requests.draft.update', $order), $payload)->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('dispatches.requests.generate', $order))->assertSessionHasNoErrors();
        $dispatch = GoodsDispatch::query()->sole();
        $line = $dispatch->lines()->sole();
        $this->assertSame(1800, $line->requestedUnitsTotal());
        $this->assertNull($line->stock_pallet_id);
        $this->get(route('dispatches.requests.show', $order))->assertOk()->assertSeeText('Cantidad a cargar (uds)')->assertSee('value="1800"', false)
            ->assertDontSeeText('LOTE-A')->assertDontSeeText('LOTE-B');

        $operator = $this->actor(Role::ALMACEN);
        $replacement = $this->actor(Role::ALMACEN);
        foreach ([$admin, $operator, $replacement] as $user) {
            OperationalTaskScope::query()->create([
                'user_id' => $user->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
        }
        $commands = app(TaskCommands::class);
        $created = $commands->create($admin, [
            'operation_key' => (string) Str::uuid(), 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'source_type' => 'dispatch', 'source_id' => $dispatch->id, 'kind' => 'preparacion',
            'occurrence' => 'parcial-1', 'priority' => 'normal',
            'steps' => [
                ['kind' => 'physical', 'instruction' => 'Comprobar lote A', 'required' => true, 'source_ref' => $line->id],
                ['kind' => 'physical', 'instruction' => 'Comprobar lote B', 'required' => true, 'source_ref' => $line->id],
            ],
        ]);
        $task = OperationalTask::query()->findOrFail($created['task_id']);
        [$firstStep, $secondStep] = $task->steps;
        $session = static fn (User $user) => hash('sha256', 'lab-'.$user->id);
        $take = fn (User $actor) => $commands->acquire($actor, $task->id, [
            'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
        ], $session($actor));
        $run = fn (User $actor, string $action, array $fields = []) => $commands->execute($actor, $task->id, $fields + [
            'action' => $action, 'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
            'assignment_id' => $task->fresh()->assignment_id,
        ], $session($actor));
        $run($admin, 'assign', ['assignee_id' => $operator->id]);
        $take($operator);
        $run($operator, 'start');
        $run($operator, 'start_step', ['step_id' => $firstStep->id]);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->patch(route('dispatches.confirm-loading', $dispatch), ['lines' => [[
            'line_id' => $line->id,
            'allocations' => [
                ['stock_pallet_id' => $first->id, 'loaded_partial_units' => 650],
                ['stock_pallet_id' => $second->id, 'loaded_partial_units' => 450],
            ],
        ]]])->assertSessionHasNoErrors();

        $this->assertSame(1100, $line->fresh()->loadedUnitsTotal());
        $this->assertSame(['LOTE-A', 'LOTE-B'], $line->allocations()->orderBy('id')->pluck('lot')->all());
        $this->assertSame(1800, $order->lines()->sole()->requestedUnitsTotal());
        config(['deca.dispatch.enabled' => false]);
        $dispatch->update([
            'vehicle_type' => 'rigid', 'transport_mode' => 'client',
            'transport_data' => ['tractor_plate' => '1234ABC', 'carrier_name' => 'Transportista ficticio', 'carrier_tax_id' => 'X1234567X'],
        ]);
        $workflow = app(GoodsDispatchWorkflowService::class);
        $workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $operator, 'leave_pending');
        $workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $operator, 'leave_pending');
        $movements = InventoryMovement::query()->where('source_type', $dispatch->getMorphClass())
            ->where('source_id', $dispatch->id)->where('movement_type', InventoryMovement::DISPATCH)->get()->keyBy('stock_pallet_id');
        $this->assertCount(2, $movements);
        $this->assertSame(700, $order->lines()->sole()->requestedUnitsTotal() + (int) $movements->sum('units_delta'));
        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $order->fresh()->status);

        $firstProof = $movements->get($first->id);
        $confirmation = [
            'action' => 'confirm_step', 'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
            'step_id' => $firstStep->id, 'evidence_id' => $firstProof->id, 'assignment_id' => $task->fresh()->assignment_id,
        ];
        $receipt = $commands->execute($operator, $task->id, $confirmation, $session($operator));
        $this->assertSame($secondStep->id, $receipt['next_step_id']);
        $this->assertJsonStringEqualsJsonString(
            json_encode($receipt, JSON_THROW_ON_ERROR),
            json_encode($commands->execute($operator, $task->id, $confirmation, $session($operator)), JSON_THROW_ON_ERROR),
        );
        $original = $firstStep->fresh()->getRawOriginal();
        $this->travel(6)->minutes();
        $recovered = $take($operator);
        $this->assertSame($secondStep->id, $recovered['next_step_id']);
        $this->assertNotSame($confirmation['assignment_id'], $recovered['assignment']['id']);
        $run($operator, 'pause', ['reason' => 'Fin de turno']);
        $run($admin, 'reassign', ['reason' => 'Relevo', 'assignee_id' => $replacement->id]);
        $this->assertSame($secondStep->id, $take($replacement)['next_step_id']);
        $this->assertSame($secondStep->id, $run($replacement, 'resume')['next_step_id']);
        $run($replacement, 'confirm_step', ['step_id' => $secondStep->id, 'evidence_id' => $movements->get($second->id)->id]);
        $this->assertSame(OperationalTask::CLOSED, $run($replacement, 'close')['status']);

        $this->assertSame($original, $firstStep->fresh()->getRawOriginal());
        $this->assertSame($operator->id, $firstStep->fresh()->confirmed_by);
        $this->assertSame($replacement->id, $secondStep->fresh()->confirmed_by);
        $this->assertSame(2, $task->events()->where('action', 'confirm_step')->count());
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertSame(50, $first->fresh()->quantity_units);
        $this->assertSame(150, $second->fresh()->quantity_units);
        $this->assertSame(0.0, (float) $first->fresh()->warehouse_pallets);
        $this->assertSame(0.0, (float) $second->fresh()->warehouse_pallets);
    }

    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->sole()->id, 'client_id' => $client?->id]);
    }

    private function batch(Item $item, Location $location, string $lot, int $quantity): StockPallet
    {
        return StockPallet::factory()->for($item)->for($location)->create([
            'client_id' => $item->client_id, 'lot' => $lot, 'quantity_units' => $quantity,
            'units_per_pallet' => 0, 'peak_1' => 0, 'warehouse_pallets' => 0,
        ]);
    }
}
