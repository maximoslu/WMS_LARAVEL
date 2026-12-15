<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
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
use App\Services\OperationalTasks\TaskCommands;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OperationalTaskAssignmentTest extends TestCase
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
        $this->seed(RoleSeeder::class);
        $this->client = Client::factory()->create();
        $this->warehouse = Warehouse::factory()->for($this->client)->create(['code' => 'LEASE-MAIN']);
        $this->admin = $this->actor(Role::ADMINISTRACION);
        $this->operator = $this->actor(Role::ALMACEN);
        $this->replacement = $this->actor(Role::ALMACEN);
        $this->freezeSecond();
        $this->withCredentials();
    }

    public function test_ac01_ac02_ac03_single_session_can_take_and_renew_the_task(): void
    {
        $task = $this->task();
        $first = Str::random(40);
        $second = Str::random(40);
        $key = (string) Str::uuid();

        $this->connect($this->operator, $first)->getJson(route('operational-tasks.index', ['available' => 1]))
            ->assertOk()->assertJsonPath('data.0.id', $task->id);
        $claimed = $this->take($task, $key)->assertOk()->assertJsonPath('assignment.id', $key)->json();
        $this->take($task, $key, 1)->assertExactJson($claimed);
        $this->assertSame(1, $task->events()->where('action', 'acquire')->count());
        $this->connect($this->replacement, $second)->take($task)->assertConflict();
        $this->connect($this->operator, $second)->take($task)->assertConflict();
        $this->getJson(route('operational-tasks.show', $task))->assertOk()->assertJsonPath('assignment.id', null)
            ->assertJsonPath('assignment.status', 'busy')->assertJsonMissingPath('task.assignment_session_hash');
        $this->send($task, 'start', $key)->assertConflict();
        $this->putJson(route('operational-tasks.renew', $task), ['assignment_id' => $key])->assertConflict();

        $this->travel(61)->seconds();
        $expires = $this->connect($this->operator, $first)->putJson(route('operational-tasks.renew', $task), ['assignment_id' => $key])
            ->assertOk()->assertJsonPath('assignment.status', 'current')->json('assignment.expires_at');
        $this->assertNotSame($claimed['assignment']['expires_at'], $expires);
        $this->putJson(route('operational-tasks.renew', $task), ['assignment_id' => $key])->assertJsonPath('assignment.expires_at', $expires);
        $this->assertSame($claimed['version'], $task->fresh()->version);
        $this->send($task, 'start', $key)->assertOk();
    }

    public function test_ac04_ac05_ac06_ac08_ac12_reconnection_restores_the_first_pending_step(): void
    {
        $task = $this->task();
        [$firstStep, $next] = $task->steps;
        $firstSession = Str::random(40);
        $nextSession = Str::random(40);
        $old = $this->connect($this->operator, $firstSession)->take($task)->assertOk()->json('assignment.id');
        $this->send($task, 'start', $old)->assertOk();
        $request = $this->payload($task, 'confirm_step', $old, ['step_id' => $firstStep->id]);
        $route = route('operational-tasks.execute', $task);
        $response = $this->postJson($route, $request)->assertOk()->assertJsonPath('next_step_id', $next->id)->json();
        $proof = $firstStep->fresh()->getRawOriginal();
        $this->travel(5)->minutes();

        $this->getJson(route('operational-tasks.show', $task))->assertOk()->assertJsonPath('assignment.status', 'expired')
            ->assertJsonPath('next_step_id', $next->id)->assertJsonPath('task.steps.0.confirmed_by', $this->operator->id);
        $this->postJson($route, $request)->assertOk()->assertExactJson($response);
        $this->send($task, 'confirm_step', $old, ['step_id' => $next->id])->assertConflict();
        $this->putJson(route('operational-tasks.renew', $task), ['assignment_id' => $old])->assertConflict();

        $replacement = $this->connect($this->operator, $nextSession)->take($task)->assertOk()->assertJsonPath('next_step_id', $next->id)
            ->json('assignment.id');
        $this->assertNotSame($old, $replacement);
        $this->connect($this->operator, $firstSession)->send($task, 'confirm_step', $old, ['step_id' => $next->id])->assertConflict();
        $this->postJson($route, $request)->assertConflict();
        $this->connect($this->operator, $nextSession)->send($task, 'confirm_step', $replacement, ['step_id' => $firstStep->id])->assertConflict();
        $this->send($task, 'confirm_step', $replacement, ['step_id' => $next->id])->assertOk();
        $this->send($task, 'close', $replacement)->assertOk()->assertJsonPath('status', OperationalTask::CLOSED);
        $this->take($task)->assertConflict();
        $this->send($task, 'start', $replacement)->assertConflict();
        $this->assertSame($proof, $firstStep->fresh()->getRawOriginal());
        $this->assertSame(2, $task->events()->where('action', 'confirm_step')->count());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_ac07_ac10_administrative_reassignment_and_pair_isolation(): void
    {
        $task = $this->task();
        $foreign = $this->actor(Role::ALMACEN, Client::factory()->create(), Warehouse::factory()->create(['client_id' => null]));
        $wrongWarehouse = $this->actor(Role::ALMACEN, $this->client, Warehouse::factory()->for($this->client)->create(['code' => 'LEASE-OTHER']));
        foreach ([$foreign, $wrongWarehouse] as $operator) {
            $this->connect($operator, Str::random(40))->take($task)->assertNotFound();
            $this->getJson(route('operational-tasks.index', ['available' => 1]))->assertOk()->assertJsonCount(0, 'data');
        }
        $oldSession = Str::random(40);
        $old = $this->connect($this->operator, $oldSession)->take($task)->assertOk()->json('assignment.id');
        $this->send($task, 'start', $old)->assertOk();
        $this->connect($this->admin, Str::random(40))->send($task, 'reassign', null, ['assignee_id' => $this->replacement->id, 'reason' => 'Cambio de turno'])->assertConflict();
        $this->travel(5)->minutes();
        $this->send($task, 'reassign', null, ['assignee_id' => $this->replacement->id, 'reason' => 'Conexión perdida'])
            ->assertOk()->assertJsonPath('status', OperationalTask::PAUSED);
        $new = $this->connect($this->replacement, Str::random(40))->take($task)->assertOk()->json('assignment.id');
        $this->assertNotSame($old, $new);
        $this->send($task, 'resume', $new)->assertOk();
        $this->connect($this->operator, $oldSession)->take($task)->assertConflict();
        $this->send($task, 'pause', $old, ['reason' => 'Reconexión tardía'])->assertNotFound();
        $this->putJson(route('operational-tasks.renew', $task), ['assignment_id' => $old])->assertNotFound();
    }

    public function test_ac09_ac13_expiry_cannot_repeat_an_uncertain_physical_step_or_release_reserves(): void
    {
        $stock = StockPallet::factory()->for($this->client)->for(Item::factory()->for($this->client))
            ->for(Location::factory()->for($this->warehouse))->create(['quantity_units' => 100]);
        $order = MerchandiseRequest::factory()->for($this->client)->create();
        $orderLine = MerchandiseRequestLine::factory()->for($order)->create(['item_id' => $stock->item_id]);
        $reserve = StockReservation::query()->create([
            'client_id' => $this->client->id, 'merchandise_request_id' => $order->id, 'merchandise_request_line_id' => $orderLine->id,
            'stock_pallet_id' => $stock->id, 'remaining_units' => 20,
        ]);
        $source = GoodsDispatch::factory()->for($this->client)->create();
        $line = GoodsDispatchLine::factory()->for($source, 'dispatch')->create(['stock_pallet_id' => $stock->id, 'item_id' => $stock->item_id]);
        $task = $this->task($source, [['kind' => 'physical', 'instruction' => 'Mover soporte', 'required' => true, 'source_ref' => $line->id]]);
        $step = $task->steps()->sole();
        $stockBefore = $stock->fresh()->getRawOriginal();
        $reserveBefore = $reserve->fresh()->getRawOriginal();
        $key = $this->connect($this->operator, Str::random(40))->take($task)->assertOk()->json('assignment.id');
        $this->send($task, 'start', $key)->assertOk();
        $this->send($task, 'start_step', $key, ['step_id' => $step->id])->assertOk();

        $this->travel(5)->minutes();
        $this->assertSame(OperationalTask::IN_PROGRESS, $step->fresh()->status);
        $lastSession = Str::random(40);
        $recovered = $this->connect($this->operator, $lastSession)->take($task)->assertOk()
            ->assertJsonPath('next_step_id', $step->id)->json('assignment.id');
        $this->send($task, 'start_step', $recovered, ['step_id' => $step->id])->assertConflict();
        $this->send($task, 'reconcile_step', $recovered, [
            'step_id' => $step->id, 'resolution' => 'not_executed', 'reason' => 'Comprobación de inventario',
        ])->assertForbidden();
        $this->travel(5)->minutes();

        $this->connect($this->admin, Str::random(40))->send($task, 'reassign', null, [
            'assignee_id' => $this->replacement->id, 'reason' => 'Cambio de turno',
        ])->assertConflict();
        $this->send($task, 'release', null, ['reason' => 'Cambio de turno'])->assertConflict();
        $this->send($task, 'reconcile_step', null, [
            'step_id' => $step->id, 'resolution' => 'confirmed', 'reason' => 'Resultado sin comprobante',
        ])->assertUnprocessable();
        $this->send($task, 'reconcile_step', null, [
            'step_id' => $step->id, 'resolution' => 'not_executed', 'reason' => 'Soporte comprobado en posición original',
        ])->assertOk()->assertJsonPath('step_status', OperationalTask::PENDING);
        $this->send($task, 'reassign', null, ['assignee_id' => $this->replacement->id, 'reason' => 'Relevo confirmado'])->assertOk();
        $this->connect($this->replacement, Str::random(40))->take($task)->assertOk()->assertJsonPath('next_step_id', $step->id);

        $this->assertSame($stockBefore, $stock->fresh()->getRawOriginal());
        $this->assertSame($reserveBefore, $reserve->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('operational_task_events', ['action' => 'reconcile_step', 'actor_id' => $this->admin->id]);
    }

    private function actor(string $role, ?Client $client = null, ?Warehouse $warehouse = null): User
    {
        $user = User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id')]);
        OperationalTaskScope::query()->create([
            'user_id' => $user->id, 'client_id' => ($client ?? $this->client)->id,
            'warehouse_id' => ($warehouse ?? $this->warehouse)->id, 'enabled' => true,
        ]);

        return $user;
    }

    private function task(?GoodsDispatch $source = null, ?array $steps = null): OperationalTask
    {
        $source ??= GoodsDispatch::factory()->for($this->client)->create();
        $check = ['kind' => 'check', 'instruction' => 'Comprobar', 'required' => true];
        $result = app(TaskCommands::class)->create($this->admin, [
            'operation_key' => (string) Str::uuid(), 'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id,
            'source_type' => 'dispatch', 'source_id' => $source->id, 'kind' => 'preparacion', 'occurrence' => 'lab',
            'priority' => 'normal', 'steps' => $steps ?? [$check, $check],
        ]);

        return OperationalTask::query()->findOrFail($result['task_id']);
    }

    private function connect(User $user, string $session): self
    {
        return $this->actingAs($user)->withCookie(config('session.cookie'), $session);
    }

    private function take(OperationalTask $task, ?string $key = null, ?int $version = null): TestResponse
    {
        return $this->postJson(route('operational-tasks.acquire', $task), [
            'operation_key' => $key ?? (string) Str::uuid(), 'version' => $version ?? $task->fresh()->version,
        ]);
    }

    private function send(OperationalTask $task, string $action, ?string $assignmentId, array $fields = []): TestResponse
    {
        return $this->postJson(route('operational-tasks.execute', $task), $this->payload($task, $action, $assignmentId, $fields));
    }

    private function payload(OperationalTask $task, string $action, ?string $assignmentId, array $fields): array
    {
        return $fields + [
            'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version, 'action' => $action, 'assignment_id' => $assignmentId,
        ];
    }
}
