<?php

namespace Tests\Feature;

use App\Enums\MerchandiseManagementMode;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\OperationalTasks\TaskOrigin;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class OperationalTasksTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Warehouse $warehouse;

    private User $admin;

    private User $operator;

    private User $replacement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->client = Client::factory()->create();
        $this->warehouse = Warehouse::factory()->for($this->client)->create(['code' => 'TAREA-MAIN']);
        $this->admin = $this->user(Role::ADMINISTRACION);
        $this->operator = $this->user(Role::ALMACEN);
        $this->replacement = $this->user(Role::ALMACEN);
        foreach ([$this->admin, $this->operator, $this->replacement] as $user) {
            $this->allow($user);
        }
    }

    public function test_t01_creation_replays_and_distinguishes_two_partial_dispatches(): void
    {
        $order = MerchandiseRequest::factory()->for($this->client)->create();
        $first = $this->dispatch(['merchandise_request_id' => $order->id]);
        $second = $this->dispatch(['merchandise_request_id' => $order->id]);
        $payload = $this->taskPayload($first);
        $taskId = $this->actingAs($this->admin)->postJson(route('operational-tasks.store'), $payload)->assertCreated()->json('task_id');
        $this->postJson(route('operational-tasks.store'), $payload)->assertCreated()->assertJsonPath('task_id', $taskId);
        $this->postJson(route('operational-tasks.store'), array_replace($payload, ['source_id' => $second->id]))->assertConflict();
        $this->postJson(route('operational-tasks.store'), array_replace($payload, ['operation_key' => $this->key()]))->assertConflict();
        $this->postJson(route('operational-tasks.store'), array_replace($payload, ['operation_key' => $this->key(), 'source_id' => $second->id]))->assertCreated();
        $this->assertSame([$first->id, $second->id], OperationalTask::query()->orderBy('id')->pluck('source_id')->all());
        $this->assertDatabaseCount('operational_task_events', 2);
        $this->assertDatabaseHas('operational_tasks', ['id' => $taskId, 'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id]);
    }

    public function test_t02_scope_covers_clients_warehouses_and_active_users(): void
    {
        $dispatch = $this->dispatch();
        $task = $this->newTask($dispatch);
        $foreign = Client::factory()->create();
        $shared = Warehouse::factory()->create(['client_id' => null]);
        $otherNave = Warehouse::factory()->for($this->client)->create(['code' => 'TAREA-OTHER']);
        $foreignNave = Warehouse::factory()->for($foreign)->create();
        $super = $this->user(Role::SUPERADMIN);
        $foreignAdmin = $this->user(Role::ADMINISTRACION, $foreign);
        $this->allow($foreignAdmin, $foreign, $shared);
        $this->actingAs($foreignAdmin)->getJson(route('operational-tasks.show', $task))->assertNotFound();
        $this->getJson(route('operational-tasks.index'))->assertJsonCount(0, 'data');
        $this->postJson(route('operational-tasks.store'), array_replace($this->taskPayload($dispatch), [
            'client_id' => $foreign->id, 'warehouse_id' => $shared->id,
        ]))->assertUnprocessable();
        $this->actingAs($super)->postJson(route('operational-tasks.store'), array_replace($this->taskPayload($dispatch), [
            'warehouse_id' => $foreignNave->id,
        ]))->assertForbidden();
        $portal = $this->user(Role::CLIENTE, $this->client);
        $this->command($portal, $task, 'start')->assertForbidden();
        $this->actingAs($portal)->getJson(route('operational-tasks.index'))->assertForbidden();

        $unscoped = $this->user(Role::ALMACEN);
        $this->allow($unscoped, $this->client, $otherNave);
        $this->command($this->admin, $task, 'assign', ['assignee_id' => $unscoped->id])->assertUnprocessable();
        $this->command($this->admin, $task, 'assign', ['assignee_id' => $this->operator->id])->assertOk();
        $path = route('operational-tasks.scope', $this->operator);
        $scope = ['client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id, 'enabled' => false];
        $this->actingAs($this->admin)->putJson($path, $scope)->assertForbidden();
        $this->actingAs($super)->putJson($path, $scope)->assertOk();
        $this->command($this->operator, $task, 'start')->assertNotFound();
        $this->actingAs($super)->putJson($path, array_replace($scope, ['enabled' => true]))->assertOk();
        $this->operator->update(['active' => false]);
        $this->command($this->operator, $task, 'start')->assertForbidden();
        $this->assertDatabaseCount('operational_task_events', 2);
        $this->assertSame(OperationalTask::PENDING, $task->fresh()->status);
    }

    public function test_t03_transitions_and_confirmation_order(): void
    {
        $task = $this->newTask($this->dispatch());
        $steps = $task->steps;
        $this->command($this->operator, $task, 'start')->assertNotFound();
        $this->assignAndStart($task);
        $firstStart = $task->fresh()->started_at;
        $this->command($this->operator, $task, 'pause')->assertUnprocessable();
        $this->command($this->operator, $task, 'pause', ['reason' => 'Cambio de turno'])->assertOk()->assertJsonPath('status', OperationalTask::PAUSED);
        $this->command($this->operator, $task, 'resume')->assertOk();
        $this->command($this->operator, $task, 'incident', ['reason' => 'Embalaje en revisión'])->assertOk()->assertJsonPath('status', OperationalTask::INCIDENT);
        $this->command($this->operator, $task, 'close')->assertConflict();
        $this->command($this->operator, $task, 'confirm_step', ['step_id' => $steps[0]->id])->assertConflict();
        $this->command($this->admin, $task, 'resolve', ['reason' => 'Revisión realizada'])->assertOk()->assertJsonPath('status', OperationalTask::PAUSED);
        $this->command($this->operator, $task, 'resume')->assertOk();
        $this->command($this->operator, $task, 'confirm_step', ['step_id' => $steps[1]->id])->assertConflict();
        $this->command($this->operator, $task, 'close')->assertConflict();
        foreach ($steps->take(2) as $step) {
            $this->command($this->operator, $task, 'confirm_step', ['step_id' => $step->id])->assertOk();
        }
        $this->command($this->operator, $task, 'close')->assertOk()->assertJsonPath('status', OperationalTask::CLOSED);
        $this->assertEquals($firstStart, $task->fresh()->started_at);
        $this->assertEquals($this->operator->id, $task->fresh()->closed_by);
        $this->assertNotNull($task->fresh()->closed_at);
        $this->assertDatabaseHas('operational_task_events', ['action' => 'resolve', 'reason' => 'Revisión realizada', 'actor_id' => $this->admin->id]);
        $this->assertSame(OperationalTask::PENDING, $steps[2]->fresh()->status);
    }

    #[DataProvider('palletBearingModes')]
    public function test_t04_shift_handover_keeps_original_proof_and_rejects_uncertain_physical_work(MerchandiseManagementMode $mode): void
    {
        [$dispatch, $line, $stock] = $this->physicalDispatch($mode);
        $task = $this->newTask($dispatch, [
            $this->step('physical', $line->id), $this->step(), $this->step(required: false),
        ]);
        [$first, $second] = $task->steps;
        $this->assignAndStart($task);
        $this->command($this->operator, $task, 'start_step', ['step_id' => $first->id])->assertOk();
        $this->command($this->operator, $task, 'pause', ['reason' => 'Cambio de turno'])->assertOk();
        $this->command($this->admin, $task, 'release', ['reason' => 'Cambio de turno'])->assertConflict();
        $this->command($this->admin, $task, 'reassign', ['reason' => 'Cambio de turno', 'assignee_id' => $this->replacement->id])->assertConflict();
        $this->command($this->operator, $task, 'resume')->assertOk();
        $movement = $this->send($dispatch);
        $this->command($this->operator, $task, 'confirm_step', ['step_id' => $first->id, 'evidence_id' => $movement->id])
            ->assertOk()->assertJsonPath('next_step_id', $second->id);
        $proof = $first->fresh()->getRawOriginal();
        $this->command($this->operator, $task, 'pause', ['reason' => 'Fin de turno'])->assertOk();
        $this->command($this->admin, $task, 'reassign', ['reason' => 'Relevo', 'assignee_id' => $this->replacement->id])->assertOk();
        $this->acquire($this->replacement, $task);
        $this->command($this->replacement, $task, 'release', ['reason' => 'Pausa de recursos'])->assertOk();
        $this->command($this->admin, $task, 'assign', ['assignee_id' => $this->replacement->id])->assertOk();
        $this->acquire($this->replacement, $task);
        $this->command($this->replacement, $task, 'start')->assertOk()->assertJsonPath('next_step_id', $second->id);
        $this->command($this->operator, $task, 'confirm_step', ['step_id' => $second->id])->assertNotFound();
        $this->command($this->replacement, $task, 'confirm_step', ['step_id' => $first->id, 'evidence_id' => $movement->id])->assertConflict();
        $this->command($this->replacement, $task, 'confirm_step', ['step_id' => $second->id])->assertOk();
        $this->assertSame($proof, $first->fresh()->getRawOriginal());
        $this->assertSame($this->operator->id, $first->fresh()->confirmed_by);
        $this->assertSame($this->replacement->id, $second->fresh()->confirmed_by);
        $this->assertDatabaseCount('inventory_movements', 1);
        $loose = $mode === MerchandiseManagementMode::UnitsAndPallets ? 25 : 0;
        $this->assertSame(100 + $loose, $stock->fresh()->quantity_units);
        $this->assertSame($loose, $stock->fresh()->peak_1);
    }

    public function test_ac09_administration_must_use_existing_proof_to_reconcile_an_expired_physical_step(): void
    {
        [$dispatch, $line, $stock] = $this->physicalDispatch();
        $task = $this->newTask($dispatch, [$this->step('physical', $line->id)]);
        $step = $task->steps()->sole();
        $this->assignAndStart($task);
        $this->command($this->operator, $task, 'start_step', ['step_id' => $step->id])->assertOk();
        $movement = $this->send($dispatch);
        $this->travel(5)->minutes();
        $this->command($this->admin, $task, 'reconcile_step', [
            'step_id' => $step->id, 'resolution' => 'not_executed', 'reason' => 'Intento de repetir un movimiento existente',
        ])->assertUnprocessable();
        $this->command($this->admin, $task, 'reconcile_step', [
            'step_id' => $step->id, 'resolution' => 'confirmed', 'evidence_id' => $movement->id, 'reason' => 'Comprobado contra expedición',
        ])->assertOk()->assertJsonPath('evidence.id', $movement->id)->assertJsonPath('evidence.actor_id', $this->operator->id);
        $this->assertSame($this->admin->id, $step->fresh()->confirmed_by);
        $this->assertSame(100, $stock->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public static function palletBearingModes(): array
    {
        return [
            'palés' => [MerchandiseManagementMode::Pallets],
            'mixta con unidades sueltas' => [MerchandiseManagementMode::UnitsAndPallets],
        ];
    }

    public function test_t05_event_replays_return_original_result_and_reject_altered_input(): void
    {
        $task = $this->newTask($this->dispatch(), [$this->step()]);
        $assign = $this->commandData($task, 'assign', ['assignee_id' => $this->operator->id]);
        $this->sendCommand($this->admin, $task, $assign)->assertOk();
        $another = $this->user(Role::ADMINISTRACION);
        $this->allow($another);
        $this->sendCommand($another, $task, $assign)->assertConflict();
        $this->acquire($this->operator, $task);
        $this->command($this->operator, $task, 'start')->assertOk();
        $confirm = $this->commandData($task, 'confirm_step', ['step_id' => $task->steps()->sole()->id]);
        $receipt = $this->sendCommand($this->operator, $task, $confirm)->assertOk()->json();
        $this->sendCommand($this->operator, $task, $confirm)->assertExactJson($receipt);
        $this->sendCommand($this->operator, $task, array_replace($confirm, ['reason' => 'Otro dato']))->assertConflict();
        $close = $this->commandData($task, 'close');
        $closed = $this->sendCommand($this->operator, $task, $close)->assertOk()->json();
        $this->sendCommand($this->operator, $task, $close)->assertExactJson($closed);
        $this->assertDatabaseCount('operational_task_events', 6);
        $this->assertSame(6, AuditLog::query()->where('module', 'operational_tasks')->count());
    }

    public function test_t06_stale_writers_cannot_add_a_second_transition(): void
    {
        $task = $this->newTask($this->dispatch());
        $this->command($this->admin, $task, 'assign', ['assignee_id' => $this->operator->id])->assertOk();
        $this->acquire($this->operator, $task);
        $start = $this->commandData($task, 'start');
        $competingStart = array_replace($start, ['operation_key' => $this->key()]);
        $this->sendCommand($this->operator, $task, $start)->assertOk();
        $this->sendCommand($this->operator, $task, $competingStart)->assertConflict();
        $this->assertSame(1, $task->events()->where('action', 'start')->count());
        $this->assertSame(4, $task->fresh()->version);
    }

    public function test_t07_task_commands_preserve_stock_and_rollback_when_audit_fails(): void
    {
        [$dispatch, $line, $stock] = $this->physicalDispatch();
        $otherOrder = MerchandiseRequest::factory()->for($this->client)->create();
        $otherLine = MerchandiseRequestLine::factory()->for($otherOrder)->create(['item_id' => $stock->item_id]);
        $reservation = StockReservation::query()->create([
            'client_id' => $this->client->id, 'merchandise_request_id' => $otherOrder->id,
            'merchandise_request_line_id' => $otherLine->id, 'stock_pallet_id' => $stock->id,
            'remaining_units' => 25,
        ]);
        $heldForOtherOrder = $reservation->fresh()->getRawOriginal();
        $task = $this->newTask($dispatch, [$this->step('physical', $line->id)]);
        $initial = $stock->fresh()->getRawOriginal();
        $this->assignAndStart($task);
        $this->command($this->operator, $task, 'pause', ['reason' => 'Preparación'])->assertOk();
        $this->command($this->admin, $task, 'reassign', ['assignee_id' => $this->replacement->id, 'reason' => 'Relevo'])->assertOk();
        $this->acquire($this->replacement, $task);
        $this->command($this->replacement, $task, 'resume')->assertOk();
        $this->assertSame($initial, $stock->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame($heldForOtherOrder, $reservation->fresh()->getRawOriginal());
        $movement = $this->send($dispatch);
        $this->assertSame(100, $stock->fresh()->quantity_units);
        $confirmedStock = $stock->fresh()->getRawOriginal();
        $step = $task->steps()->sole();
        $data = $this->commandData($task, 'confirm_step', ['step_id' => $step->id, 'evidence_id' => $movement->id]);
        $audit = Mockery::mock(AuditLogService::class);
        $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('forced-audit-error'));
        try {
            (new TaskCommands(app(TaskAccess::class), app(TaskOrigin::class), $audit))->execute($this->replacement, $task->id, $data, hash('sha256', $this->app['session.store']->getId()));
            $this->fail('Se esperaba el fallo de la auditoría.');
        } catch (RuntimeException $exception) {
            $this->assertSame('forced-audit-error', $exception->getMessage());
        }
        $this->assertSame(OperationalTask::PENDING, $step->fresh()->status);
        $this->assertSame($data['version'], $task->fresh()->version);
        $this->assertFalse($task->events()->where('operation_key', $data['operation_key'])->exists());
        $this->sendCommand($this->replacement, $task, $data)->assertOk()->assertJsonPath('evidence.id', $movement->id);
        $this->assertSame($confirmedStock, $stock->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertSame($heldForOtherOrder, $reservation->fresh()->getRawOriginal());
    }

    public function test_t08_historic_deca_stays_untouched_and_cancelled_origin_blocks_confirmation(): void
    {
        Storage::fake('local');
        config([
            'deca.dispatch.enabled' => true, 'deca.dispatch.shipper_tax_id' => 'B00000000',
            'deca.carriers.monge.tax_id' => '00000000T', 'deca.public_base_url' => 'https://wms.example.test',
        ]);
        [$dispatch, $line] = $this->physicalDispatch();
        $task = $this->newTask($dispatch, [$this->step('physical', $line->id)]);
        $this->assignAndStart($task);
        $movement = $this->send($dispatch);
        $deca = $dispatch->fresh()->decaDocument;
        $this->assertNotNull($deca);
        $document = $deca->getRawOriginal();
        $pdf = Storage::disk('local')->get($deca->pdf_path);
        $this->command($this->operator, $task, 'confirm_step', ['step_id' => $task->steps()->sole()->id, 'evidence_id' => $movement->id])->assertOk();
        $this->command($this->operator, $task, 'close')->assertOk();
        $this->assertSame($document, $deca->fresh()->getRawOriginal());
        $this->assertSame($pdf, Storage::disk('local')->get($deca->pdf_path));
        $this->assertSame(GoodsDispatch::STATUS_SENT, $dispatch->fresh()->status);
        $other = $this->dispatch();
        $pending = $this->newTask($other);
        $this->assignAndStart($pending);
        app(GoodsDispatchWorkflowService::class)->changeStatus($other, GoodsDispatch::STATUS_CANCELLED, $this->operator);
        $this->command($this->operator, $pending, 'confirm_step', ['step_id' => $pending->steps()->first()->id])->assertUnprocessable();
        $this->assertSame(OperationalTask::IN_PROGRESS, $pending->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    private function physicalDispatch(MerchandiseManagementMode $mode = MerchandiseManagementMode::Pallets): array
    {
        $dispatch = $this->dispatch([
            'status' => GoodsDispatch::STATUS_PREPARING, 'delivery_address_override' => true, 'delivery_address_text' => 'Destino ficticio',
            'transport_data' => [
                'carrier_key' => 'monge', 'weight_kg' => '1500.250', 'tractor_plate' => '1234ABC', 'transport_date' => now('Europe/Madrid')->toDateString(),
                'articulated' => '0', 'special_authorization' => '0',
            ],
        ]);
        $item = Item::factory()->for($this->client)->create(['units_per_pallet' => 100, 'merchandise_management_mode' => $mode]);
        $loose = $mode === MerchandiseManagementMode::UnitsAndPallets ? 25 : 0;
        $location = Location::factory()->for($this->warehouse)->create();
        $stock = StockPallet::factory()->for($item)->for($this->client)->for($location)->create([
            'units_per_pallet' => 100, 'quantity_units' => 200 + $loose, 'peak_1' => $loose,
        ]);
        $line = GoodsDispatchLine::factory()->create([
            'goods_dispatch_id' => $dispatch->id, 'stock_pallet_id' => $stock->id, 'item_id' => $item->id, 'units_per_pallet' => 100,
            'loaded_pallets' => 1, 'requested_pallets' => 1, 'requested_units' => 100, 'pallets' => 1,
            'confirmed_at' => now(), 'confirmed_by' => $this->operator->id,
        ]);

        return [$dispatch, $line, $stock];
    }

    private function send(GoodsDispatch $dispatch): InventoryMovement
    {
        app(GoodsDispatchWorkflowService::class)->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $this->operator);

        return InventoryMovement::query()->where('source_id', $dispatch->id)->where('source_type', $dispatch->getMorphClass())
            ->where('movement_type', InventoryMovement::DISPATCH)->sole();
    }

    private function dispatch(array $attributes = []): GoodsDispatch
    {
        return GoodsDispatch::factory()->for($this->client)->create($attributes);
    }

    private function step(string $kind = 'check', ?int $ref = null, bool $required = true): array
    {
        return ['kind' => $kind, 'source_ref' => $ref, 'instruction' => 'Comprobación de prueba', 'required' => $required];
    }

    private function taskPayload(GoodsDispatch $dispatch, ?array $steps = null): array
    {
        return [
            'operation_key' => $this->key(), 'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id,
            'source_type' => 'dispatch', 'source_id' => $dispatch->id, 'kind' => 'preparacion', 'occurrence' => 'carga', 'priority' => 'normal',
            'steps' => $steps ?? [$this->step(), $this->step(), $this->step(required: false)],
        ];
    }

    private function newTask(GoodsDispatch $dispatch, ?array $steps = null): OperationalTask
    {
        $id = $this->actingAs($this->admin)->postJson(route('operational-tasks.store'), $this->taskPayload($dispatch, $steps))
            ->assertCreated()->json('task_id');

        return OperationalTask::query()->findOrFail($id);
    }

    private function assignAndStart(OperationalTask $task): void
    {
        $this->command($this->admin, $task, 'assign', ['assignee_id' => $this->operator->id])->assertOk();
        $this->acquire($this->operator, $task);
        $this->command($this->operator, $task, 'start')->assertOk();
    }

    private function acquire(User $actor, OperationalTask $task): void
    {
        $this->actingAs($actor)->postJson(route('operational-tasks.acquire', $task), [
            'operation_key' => $this->key(), 'version' => $task->fresh()->version,
        ])->assertOk()->assertJsonPath('assignment.status', 'current');
        $this->withCredentials()->withCookie(config('session.cookie'), $this->app['session.store']->getId());
    }

    private function command(User $actor, OperationalTask $task, string $action, array $fields = []): TestResponse
    {
        return $this->sendCommand($actor, $task, $this->commandData($task, $action, $fields));
    }

    private function commandData(OperationalTask $task, string $action, array $fields = []): array
    {
        $current = $task->fresh();

        return $fields + ['operation_key' => $this->key(), 'action' => $action, 'version' => $current->version, 'assignment_id' => $current->assignment_id];
    }

    private function sendCommand(User $actor, OperationalTask $task, array $data): TestResponse
    {
        return $this->actingAs($actor)->postJson(route('operational-tasks.execute', $task->id), $data);
    }

    private function user(string $role, ?Client $client = null): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id'), 'client_id' => $client?->id, 'active' => true]);
    }

    private function allow(User $user, ?Client $client = null, ?Warehouse $warehouse = null): void
    {
        OperationalTaskScope::query()->create([
            'user_id' => $user->id, 'client_id' => ($client ?? $this->client)->id,
            'warehouse_id' => ($warehouse ?? $this->warehouse)->id, 'enabled' => true,
        ]);
    }

    private function key(): string
    {
        return (string) Str::uuid();
    }
}
