<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskScope;
use App\Models\PdaDevice;
use App\Models\PdaSession;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\LogisticUnits;
use App\Support\WmsLineType;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class PdaTerminalTest extends TestCase
{
    use RefreshDatabase;

    public function test_shift_board_recommends_an_authorized_task_and_recovers_the_acquisition_receipt(): void
    {
        [$client, $warehouse, $scope, $admin, $operator, $login] = $this->terminalFixture();
        $dispatch = GoodsDispatch::factory()->for($client)->create();
        $makeTask = fn (array $attributes) => OperationalTask::query()->create($attributes + $scope + [
            'assignee_id' => $operator->id, 'created_by' => $admin->id,
            'kind' => 'preparacion', 'source_type' => 'dispatch', 'source_id' => $dispatch->id,
            'occurrence' => (string) Str::uuid(), 'creation_key' => (string) Str::uuid(),
            'priority' => 3, 'status' => OperationalTask::PENDING, 'version' => 1,
        ]);
        $available = $makeTask(['assignee_id' => null, 'priority' => 2]);
        $makeTask(['assignee_id' => null]);
        $makeTask(['assignee_id' => null, 'client_id' => Client::factory()->create()->id, 'priority' => 1]);
        $makeTask(['assignee_id' => null, 'warehouse_id' => Warehouse::factory()->for($client)->create()->id, 'priority' => 1]);
        $makeTask(['assignee_id' => $admin->id, 'priority' => 1]);
        $makeTask([]);
        $running = $makeTask(['status' => OperationalTask::IN_PROGRESS]);
        $makeTask(['status' => OperationalTask::PAUSED]);
        $today = now('Europe/Madrid')->startOfDay();
        $completed = $makeTask(['status' => OperationalTask::CLOSED, 'closed_at' => $today->copy()->utc()]);
        $makeTask(['status' => OperationalTask::CLOSED, 'closed_at' => $today->copy()->subSecond()->utc()]);
        $login();

        $this->getJson(route('pda.tasks.index', ['queue' => 'completed']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $completed->id)
            ->assertJsonPath('shift', ['pending' => 2, 'assigned' => 1, 'running' => 2, 'completed' => 1])
            ->assertJsonPath('next_task.id', $available->id)->assertJsonPath('resume_task.id', $running->id);
        $this->getJson(route('pda.tasks.show', $completed))->assertOk()->assertJsonPath('step', null)
            ->assertJsonPath('warehouse', $warehouse->name)->assertJsonPath('task.source_id', $dispatch->id);

        $key = (string) Str::uuid();
        $payload = ['operation_key' => $key, 'version' => $available->version];
        $receipt = route('pda.tasks.receipt', [$available, $key]);
        $this->getJson($receipt)->assertOk()->assertExactJson(['receipt' => null]);
        $acquire = route('pda.tasks.acquire', $available);
        $reply = $this->postJson($acquire, $payload)->assertOk()->assertJsonPath('assignment.id', $key)->json();
        $this->getJson($receipt)->assertOk()->assertJsonPath('action', 'acquire')
            ->assertJsonPath('receipt.task_id', $available->id)->assertJsonPath('receipt.version', 2);
        $this->postJson($acquire, $payload)->assertOk()->assertExactJson($reply);
        $this->assertDatabaseCount('operational_task_events', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_the_exception_queue_is_read_only_and_respects_the_terminal_scope_and_priority(): void
    {
        [$client, , $scope, $admin, $operator, $login] = $this->terminalFixture();
        $makeTask = fn (array $attributes) => OperationalTask::query()->create($attributes + $scope + [
            'assignee_id' => $operator->id, 'created_by' => $admin->id,
            'kind' => 'preparacion', 'source_type' => 'dispatch', 'source_id' => 1,
            'occurrence' => (string) Str::uuid(), 'creation_key' => (string) Str::uuid(),
            'priority' => OperationalTask::PRIORITIES['normal'], 'status' => OperationalTask::INCIDENT, 'version' => 1,
        ]);
        $incident = $makeTask([]);
        $expiredLease = [
            'assignment_id' => (string) Str::uuid(), 'assignment_session_hash' => hash('sha256', 'pda-expired-test'),
            'assignment_expires_at' => now()->subMinute(),
        ];
        $expired = $makeTask(['status' => OperationalTask::IN_PROGRESS, 'priority' => OperationalTask::PRIORITIES['urgent']] + $expiredLease);
        $makeTask(['status' => OperationalTask::CLOSED] + $expiredLease);
        $makeTask(['status' => OperationalTask::IN_PROGRESS]);
        $makeTask(['status' => OperationalTask::PENDING, 'assignee_id' => null]);
        $otherWarehouse = Warehouse::factory()->for($client)->create();
        $foreign = $makeTask(['warehouse_id' => $otherWarehouse->id]);
        $makeTask(['client_id' => Client::factory()->create()->id]);
        $makeTask(['assignee_id' => $admin->id]);
        $login();

        $this->get(route('pda.terminal'))->assertOk()->assertSee('data-pda-queue-exceptions', false);
        $this->getJson(route('pda.tasks.index', ['queue' => 'exceptions', 'warehouse_id' => $otherWarehouse->id]))
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $expired->id)->assertJsonPath('data.0.assignment_expired', 1)
            ->assertJsonPath('data.1.id', $incident->id)->assertJsonPath('data.1.status', OperationalTask::INCIDENT);
        $this->getJson(route('pda.tasks.index'))->assertOk()->assertJsonCount(4, 'data');
        $this->getJson(route('pda.tasks.show', $foreign))->assertNotFound();
        $this->assertSame(1, $expired->fresh()->version);
        $this->assertDatabaseCount('operational_task_events', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_terminal_reconnects_confirms_and_reports_incidents_without_duplicating_stock(): void
    {
        [$client, $warehouse, $scope, $admin, $operator, $login] = $this->terminalFixture();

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
        $unit = app(LogisticUnits::class)->issue($stock, 0, [], (string) Str::uuid(), $operator);
        $line->allocations()->create([
            'stock_pallet_id' => $stock->id, 'lot' => $stock->lot, 'units_per_pallet' => 100,
            'loaded_pallets' => 1, 'logistic_unit_codes' => [$unit->code],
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
        $foreignItem = Item::factory()->for(Client::factory())->create();
        $foreignItem->codes()->create(['client_id' => $foreignItem->client_id, 'value' => '0999999999999', 'kind' => 'barcode']);
        foreach (['article' => '0999999999999', 'location' => 'A-02', 'lot' => 'OTRO-LOTE', 'logistic_unit' => 'WMS-00000000000000000001', 'quantity_units' => 101] as $field => $value) {
            $this->postJson($command, $confirm + ['observations' => [$field => $value]])->assertUnprocessable()
                ->assertJsonValidationErrors('observations.'.$field);
        }
        $this->postJson($command, array_replace($confirm, ['code' => null]))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame($confirm['version'], $task->fresh()->version);
        $receiptUrl = route('pda.tasks.receipt', [$task, $confirm['operation_key']]);
        $this->getJson($receiptUrl)->assertOk()->assertExactJson(['receipt' => null]);
        $this->getJson(route('pda.tasks.receipt', [$foreign, $confirm['operation_key']]))->assertNotFound();
        $confirm['observations'] = ['article' => '0012398765431', 'lot' => 'LOTE-PDA', 'quantity_units' => '100', 'location' => 'A-01'];
        $ack = $this->postJson($command, $confirm)->assertOk()->assertJsonPath('next_step_id', $physical->id)
            ->assertJsonPath('confirmation.operation_key', $confirm['operation_key'])->assertJsonPath('confirmation.observations.quantity_units', 100)->json();
        $this->getJson($receiptUrl)->assertOk()->assertExactJson(['receipt' => $ack]);
        $this->postJson($command, array_replace($confirm, ['observations' => ['location' => 'A-02']]))->assertConflict();
        $this->postJson($command, $confirm)->assertOk()->assertExactJson($ack);
        $original = $check->fresh()->getRawOriginal();
        $this->travel(61)->seconds();
        $this->putJson(route('pda.tasks.renew', $task), ['assignment_id' => $assignment])->assertOk();
        PdaSession::query()->update(['expires_at' => now()->subSecond()]);
        $this->getJson($receiptUrl)->assertUnauthorized();
        $this->postJson($command, $confirm)->assertUnauthorized();
        $login();
        $this->getJson($receiptUrl)->assertOk()->assertExactJson(['receipt' => $ack]);
        $this->postJson($command, $payload(['action' => 'start_step', 'step_id' => $physical->id, 'assignment_id' => $assignment]))->assertConflict();
        $this->travel(5)->minutes();
        $new = $this->postJson(route('pda.tasks.acquire', $task), $payload())
            ->assertOk()->assertJsonPath('next_step_id', $physical->id)->json('assignment.id');
        $this->assertNotSame($assignment, $new);
        $this->postJson($command, $payload(['action' => 'start_step', 'step_id' => $physical->id, 'assignment_id' => $new]))->assertOk();
        $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('physical_uncertain', true)->assertJsonCount(0, 'step.evidence');
        $this->postJson($command, $payload(['action' => 'confirm_step', 'step_id' => $physical->id, 'assignment_id' => $new]))->assertUnprocessable();
        $this->postJson($command, $payload(['action' => 'start_step', 'step_id' => $physical->id, 'assignment_id' => $new]))->assertConflict();
        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $this->assertTrue(app(GoodsDispatchWorkflowService::class)->applyMissingStock($dispatch));
        $movement = InventoryMovement::query()->sole();
        $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('step.evidence.0.id', $movement->id);
        $confirm = $payload(['action' => 'confirm_step', 'step_id' => $physical->id, 'assignment_id' => $new, 'evidence_id' => $movement->id]);
        $this->postJson($command, $confirm + ['observations' => ['logistic_unit' => 'WMS-00000000000000000001']])
            ->assertUnprocessable()->assertJsonValidationErrors('observations.logistic_unit');
        $confirm['observations'] = ['logistic_unit' => $unit->code, 'quantity_units' => 100];
        $ack = $this->postJson($command, $confirm)->assertOk()->assertJsonPath('confirmation.observations.logistic_unit', $unit->code)->json();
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

    public function test_automatic_unit_line_uses_one_receipt_across_two_batches_without_manual_selection(): void
    {
        [$client, $warehouse, $scope, $admin, , $login] = $this->terminalFixture();
        $item = Item::factory()->for($client)->create(['sku' => 'PMBE0004ABF73', 'units_per_pallet' => 0]);
        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'sku' => $item->sku, 'item_id' => $item->id, 'line_type' => WmsLineType::UNIT, 'requested_units' => 1800,
            'lot' => null, 'units_per_pallet' => 0, 'pallets' => 0, 'requested_pallets' => 0,
        ]);
        foreach (['A' => 1000, 'B' => 800] as $lot => $quantity) {
            $location = Location::factory()->for($warehouse)->create(['code' => 'HUECO-'.$lot]);
            StockPallet::factory()->for($item)->for($client)->for($location)->create([
                'lot' => 'LOTE-'.$lot, 'units_per_pallet' => 0, 'full_pallets' => 0, 'quantity_units' => $quantity, 'peak_1' => 0,
            ]);
        }
        app(GoodsDispatchWorkflowService::class)->confirmLoading($dispatch, ['line_'.$line->id => [
            'line_id' => $line->id, 'line_type' => WmsLineType::UNIT, 'automatic_unit_allocation' => true, 'loaded_pallets' => 0, 'loaded_partial_units' => 1800,
        ]], $admin);
        $this->assertSame(2, $line->allocations()->count());
        $taskId = app(TaskCommands::class)->create($admin, $scope + [
            'operation_key' => (string) Str::uuid(), 'source_type' => 'dispatch', 'source_id' => $dispatch->id,
            'kind' => 'preparacion', 'occurrence' => 'unidades', 'priority' => 'normal', 'steps' => [
                ['instruction' => 'Comprueba la carga automática', 'kind' => 'physical', 'required' => true, 'source_ref' => $line->id],
            ],
        ])['task_id'];
        $task = OperationalTask::query()->findOrFail($taskId);
        $step = $task->steps()->sole();
        $payload = fn (array $fields = []) => $fields + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
        $command = route('pda.tasks.command', $task);

        $login();
        $assignment = $this->postJson(route('pda.tasks.acquire', $task), $payload())->assertOk()->json('assignment.id');
        $this->postJson($command, $payload(['action' => 'start', 'assignment_id' => $assignment]))->assertOk();
        $this->postJson($command, $payload(['action' => 'start_step', 'assignment_id' => $assignment, 'step_id' => $step->id]))->assertOk();
        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $this->assertTrue(app(GoodsDispatchWorkflowService::class)->applyMissingStock($dispatch));
        $ids = InventoryMovement::query()->orderBy('id')->pluck('id')->all();
        $this->assertCount(2, $ids);
        $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('step.automatic_evidence', true)
            ->assertJsonCount(1, 'step.evidence');
        $confirm = $payload(['action' => 'confirm_step', 'assignment_id' => $assignment, 'step_id' => $step->id]);
        $this->postJson($command, $confirm + ['observations' => ['location' => 'HUECO-A', 'lot' => 'LOTE-B']])
            ->assertUnprocessable()->assertJsonValidationErrors('observations.lot');
        $this->postJson($command, $confirm + ['observations' => ['location' => 'HUECO-A', 'quantity_units' => 1800]])
            ->assertUnprocessable()->assertJsonValidationErrors('observations.quantity_units');
        $submit = $confirm + ['observations' => ['article' => $item->sku, 'quantity_units' => 1800]];
        $receiptUrl = route('pda.tasks.receipt', [$task, $confirm['operation_key']]);
        $this->getJson($receiptUrl)->assertOk()->assertExactJson(['receipt' => null]);

        // Fail after inserting the event: the step, task version and receipt must roll back together.
        $interrupt = true;
        Event::listen('eloquent.created: '.OperationalTaskEvent::class, function (OperationalTaskEvent $event) use (&$interrupt, $confirm): void {
            abort_if($interrupt && $event->operation_key === $confirm['operation_key'], 503, 'Interrupción ficticia al confirmar.');
        });
        $this->postJson($command, $submit)->assertServiceUnavailable();
        $this->assertSame($confirm['version'], $task->fresh()->version);
        $this->assertNull($step->fresh()->confirmed_at);
        $this->assertDatabaseMissing('operational_task_events', ['operation_key' => $confirm['operation_key']]);
        $this->getJson($receiptUrl)->assertOk()->assertExactJson(['receipt' => null]);

        $interrupt = false;
        $receipt = $this->postJson($command, $submit)->assertOk()
            ->assertJsonPath('confirmation.quantity_units', 1800)->assertJsonPath('confirmation.movement_ids', $ids)->json();
        $this->getJson($receiptUrl)->assertOk()->assertExactJson(['receipt' => $receipt]);
        $this->postJson($command, $submit)->assertOk()->assertExactJson($receipt);
        $this->assertSame(1, $task->events()->where('action', 'confirm_step')->count());
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_receipt_requires_the_device_client_even_for_the_same_operator_in_a_shared_warehouse(): void
    {
        [, $warehouse, , $admin, $operator, $login] = $this->terminalFixture();
        $warehouse->update(['client_id' => null]);
        $otherClient = Client::factory()->create();
        $otherScope = ['client_id' => $otherClient->id, 'warehouse_id' => $warehouse->id];
        foreach ([$admin, $operator] as $user) {
            OperationalTaskScope::query()->create($otherScope + ['user_id' => $user->id, 'enabled' => true]);
        }

        $dispatch = GoodsDispatch::factory()->for($otherClient)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $commands = app(TaskCommands::class);
        $key = fn () => (string) Str::uuid();
        $id = $commands->create($admin, $otherScope + [
            'operation_key' => $key(), 'source_type' => 'dispatch', 'source_id' => $dispatch->id,
            'kind' => 'preparacion', 'occurrence' => 'otro-cliente', 'priority' => 'normal', 'steps' => [
                ['instruction' => 'Comprueba la documentación', 'kind' => 'check', 'required' => true],
            ],
        ])['task_id'];
        $task = OperationalTask::query()->findOrFail($id);
        $step = $task->steps()->sole();
        $session = hash('sha256', Str::random(40));
        $assignment = $commands->acquire($operator, $task->id, ['version' => $task->version, 'operation_key' => $key()], $session);
        $start = $commands->execute($operator, $task->id, [
            'action' => 'start', 'assignment_id' => $assignment['assignment']['id'], 'operation_key' => $key(), 'version' => $assignment['version'],
        ], $session);
        $confirm = [
            'action' => 'confirm_step', 'assignment_id' => $assignment['assignment']['id'], 'operation_key' => $key(),
            'version' => $start['version'], 'step_id' => $step->id,
        ];
        $commands->execute($operator, $task->id, $confirm, $session);

        $login();
        $this->getJson(route('pda.tasks.receipt', [$task, $confirm['operation_key']]))->assertNotFound();
        $this->getJson(route('pda.tasks.show', $task))->assertNotFound();
        $this->postJson(route('pda.tasks.command', $task), $confirm)->assertNotFound();
        $this->assertSame(1, $task->events()->where('action', 'confirm_step')->count());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    private function terminalFixture(): array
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

        return [$client, $warehouse, $scope, $admin, $operator, $login];
    }
}
