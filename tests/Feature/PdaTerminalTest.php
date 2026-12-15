<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\PdaDevice;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaIdentity;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PdaTerminalTest extends TestCase
{
    use RefreshDatabase;

    public function test_terminal_reconnects_confirms_and_reports_incidents_without_duplicating_stock(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'NAVE-PDA']);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $admin = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ADMINISTRACION)->valueOrFail('id')]);
        $operator = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ALMACEN)->valueOrFail('id')]);
        foreach ([$admin, $operator] as $user) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $user->id, 'enabled' => true]);
        }

        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->actingAs($admin)->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA Almacén'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $operator->id, 'pin' => '029513', 'pin_confirmation' => '029513'])->assertOk();
        $login = function () use ($operator, $device): void {
            $this->app['auth']->forgetGuards();
            $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
                ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '029513'])
                ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
            $this->withCookie(PdaIdentity::SESSION_COOKIE, $session);
        };

        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $item = Item::factory()->for($client)->create(['sku' => 'PMBE0004ABF73', 'units_per_pallet' => 100]);
        $item->codes()->create(['client_id' => $client->id, 'value' => '0012398765431', 'kind' => 'barcode']);
        $location = Location::factory()->for($warehouse)->create(['code' => 'A-01']);
        $stock = StockPallet::factory()->for($item)->for($client)->for($location)->create([
            'lot' => 'LOTE-PDA', 'units_per_pallet' => 100, 'quantity_units' => 200, 'peak_1' => 0,
        ]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'item_id' => $item->id, 'stock_pallet_id' => $stock->id, 'sku' => $item->sku, 'lot' => 'LOTE-PDA',
            'pallets' => 1, 'requested_pallets' => 1, 'requested_units' => 100, 'units_per_pallet' => 100, 'loaded_pallets' => 1,
            'confirmed_at' => now(), 'confirmed_by' => $operator->id,
        ]);
        $taskId = app(TaskCommands::class)->create($admin, $scope + [
            'operation_key' => (string) Str::uuid(), 'source_type' => 'dispatch', 'source_id' => $dispatch->id,
            'kind' => 'preparacion', 'occurrence' => 'pda', 'priority' => 'normal', 'steps' => [
                ['instruction' => 'Coteja la referencia en la ubicación', 'kind' => 'check', 'required' => true, 'source_ref' => $line->id],
                ['instruction' => 'Confirma la retirada del soporte', 'kind' => 'physical', 'required' => true, 'source_ref' => $line->id],
            ],
        ])['task_id'];
        $task = OperationalTask::query()->findOrFail($taskId);
        [$check, $physical] = $task->steps;
        $otherWarehouse = Warehouse::factory()->for($client)->create(['code' => 'NAVE-OTRA']);
        $foreign = $task->replicate();
        $foreign->forceFill(['warehouse_id' => $otherWarehouse->id, 'creation_key' => (string) Str::uuid()])->save();
        $payload = fn (array $fields = []) => $fields + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
        $command = route('pda.tasks.command', $task);

        $login();
        $this->get(route('pda.terminal'))->assertOk()->assertSee('Terminal PDA');
        $this->getJson(route('pda.session'))->assertOk()->assertJsonPath('operator_id', $operator->id);
        $this->getJson(route('pda.tasks.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $taskId);
        $this->getJson(route('operational-tasks.index'))->assertUnauthorized();
        $this->postJson(route('pda.tasks.acquire', $foreign), $payload())->assertNotFound();
        $assignment = $this->postJson(route('pda.tasks.acquire', $task), $payload())->assertOk()->json('assignment.id');
        $this->postJson($command, $payload(['action' => 'start', 'assignment_id' => $assignment]))->assertOk();
        $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('step.sku', 'PMBE0004ABF73')
            ->assertJsonPath('step.quantity', '1 pallet')->assertJsonPath('step.locations.0.lot', 'LOTE-PDA')
            ->assertJsonPath('step.codes.1', '0012398765431')->assertJsonPath('step.codes.2', 'A-01');
        $confirm = $payload(['action' => 'confirm_step', 'assignment_id' => $assignment, 'step_id' => $check->id, 'code' => '0012398765431']);
        $this->postJson($command, array_replace($confirm, ['code' => '12398765431']))->assertUnprocessable()->assertJsonValidationErrors('code');
        $ack = $this->postJson($command, $confirm)->assertOk()->assertJsonPath('next_step_id', $physical->id)->json();
        $this->postJson($command, $confirm)->assertOk()->assertExactJson($ack);
        $original = $check->fresh()->getRawOriginal();
        $this->travel(61)->seconds();
        $this->putJson(route('pda.tasks.renew', $task), ['assignment_id' => $assignment])->assertOk();
        $login();
        $this->postJson($command, $payload(['action' => 'start_step', 'step_id' => $physical->id, 'assignment_id' => $assignment]))->assertConflict();
        $this->travel(5)->minutes();
        $new = $this->postJson(route('pda.tasks.acquire', $task), $payload())
            ->assertOk()->assertJsonPath('next_step_id', $physical->id)->json('assignment.id');
        $this->assertNotSame($assignment, $new);
        $this->postJson($command, $payload(['action' => 'start_step', 'step_id' => $physical->id, 'assignment_id' => $new]))->assertOk();
        $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('physical_uncertain', true)->assertJsonCount(0, 'step.evidence');
        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $this->assertTrue(app(GoodsDispatchWorkflowService::class)->applyMissingStock($dispatch));
        $movement = InventoryMovement::query()->sole();
        $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('step.evidence.0.id', $movement->id);
        $confirm = $payload(['action' => 'confirm_step', 'step_id' => $physical->id, 'assignment_id' => $new, 'evidence_id' => $movement->id]);
        $ack = $this->postJson($command, $confirm)->assertOk()->json();
        $this->postJson($command, $confirm)->assertOk()->assertExactJson($ack);
        $this->postJson($command, $payload(['action' => 'incident', 'assignment_id' => $new, 'reason' => 'Etiqueta ilegible']))
            ->assertOk()->assertJsonPath('status', 'incident');
        $this->assertDatabaseHas('operational_task_events', ['action' => 'incident', 'reason' => 'Etiqueta ilegible']);
        $this->actingAs($admin)->getJson(route('operational-tasks.show', $task))->assertOk()->assertJsonPath('task.status', 'incident');
        $this->deleteJson(route('pda.devices.destroy', PdaDevice::query()->sole()))->assertOk();
        $this->app['auth']->forgetGuards();
        $this->putJson(route('pda.tasks.renew', $task), ['assignment_id' => $new])->assertForbidden();
        $this->postJson($command, $payload(['action' => 'close', 'assignment_id' => $new]))->assertForbidden();
        $this->assertSame($original, $check->fresh()->getRawOriginal());
        $this->assertSame(100, $stock->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 1);
    }
}
