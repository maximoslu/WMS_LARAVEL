<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileReceiptTaskAssignment;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskCommands;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class MobileReceiptTaskAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.task_supervisor_assignment' => true]);
    }

    public function test_reassignment_reviews_the_current_operator_and_preserves_a_recoverable_receipt(): void
    {
        [$admin, $otherAdmin, $operator, $alternate, $client, $site, $task] = $this->fixture();
        config(['mobile.task_supervisor_reassignment' => true]);
        $adminHeaders = $this->headers($admin);
        $path = $this->path($task);
        app(TaskCommands::class)->execute($admin, $task->id, [
            'operation_key' => (string) Str::uuid(), 'action' => 'assign', 'version' => $task->version, 'assignee_id' => $operator->id,
        ]);
        $operatorHeaders = $this->headers($operator);
        $lease = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => $task->refresh()->version], $operatorHeaders + ['Idempotency-Key' => $lease])->assertOk();
        $version = $task->refresh()->version;
        $before = $this->inventory();
        $context = $this->getJson($path.'/supervisor-reassignment', $adminHeaders)->assertOk()
            ->assertJsonPath('version', $version)->assertJsonPath('reassignable', true)
            ->assertJsonPath('currentOperatorId', (string) $operator->id)->assertJsonPath('currentOperatorName', $operator->name)
            ->assertJsonPath('leaseActive', true)->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $alternate->id);
        $this->getJson($path.'/supervisor-reassignment', $operatorHeaders)->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => MobileReceiptTaskAssignment::REASSIGN_PERMISSION]);

        $key = (string) Str::uuid();
        $write = $path.'/supervisor-reassignment';
        $read = $path.'/supervisor-reassignment-operations/'.$key;
        $input = ['version' => $context->json('version'), 'operatorId' => (string) $alternate->id, 'reason' => 'Relevo del puesto'];
        $this->postJson($write, array_replace($input, ['version' => $version - 1]),
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->postJson($write, array_replace($input, ['operatorId' => (string) $operator->id]),
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($read, $adminHeaders)->assertNotFound();
        $receipt = $this->postJson($write, $input, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operatorId', (string) $alternate->id)->assertJsonPath('previousOperatorId', (string) $operator->id)
            ->assertJsonPath('version', $version + 1)->assertJsonPath('status', OperationalTask::PENDING)->json();
        $this->assertArrayNotHasKey('reason', $receipt);
        $resumed = $this->headers($admin);
        $this->getJson($read, $resumed)->assertOk()->assertExactJson($receipt);
        $this->getJson($read, $this->headers($otherAdmin))->assertNotFound();
        $this->getJson($path.'/supervisor-assignment-operations/'.$key, $resumed)->assertNotFound();
        $this->postJson($write, $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($write, array_replace($input, ['reason' => 'Distinto']),
            $resumed + ['Idempotency-Key' => $key])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->assertDatabaseHas('operational_tasks', [
            'id' => $task->id, 'assignee_id' => $alternate->id, 'status' => OperationalTask::PENDING, 'version' => $version + 1,
            'assignment_id' => null, 'assignment_session_hash' => null, 'assignment_expires_at' => null,
        ]);
        $this->assertCount(1, $task->events()->where('action', 'reassign')->get());
        $this->postJson($path.'/assignment/renew', ['assignmentId' => $lease], $operatorHeaders)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'operational_task_reassign', 'user_id' => $admin->id, 'correlation_id' => $key, 'source' => 'mobile',
        ]);
        $this->assertEquals($before, $this->inventory());
        OperationalTaskScope::query()->where('user_id', $admin->id)->where('client_id', $client->id)
            ->where('warehouse_id', $site->id)->update(['enabled' => false]);
        $this->getJson($read, $resumed)->assertForbidden();
    }

    #[DataProvider('runningReassignmentScenarios')]
    public function test_running_reassignment_requires_an_expired_lease_and_no_physical_step_started(bool $physical): void
    {
        [$admin, , $operator, $alternate, $client, $site, $usual] = $this->fixture();
        $task = $physical ? $this->task($admin, $client, $site, physical: true) : $usual;
        $commands = app(TaskCommands::class);
        $family = hash('sha256', 'familia-sintetica-cambio-operario');
        $lease = (string) Str::uuid();
        $commands->acquire($operator, $task->id, ['version' => $task->version, 'operation_key' => $lease], $family);
        $commands->execute($operator, $task->id, [
            'action' => 'start', 'version' => $task->refresh()->version, 'operation_key' => (string) Str::uuid(), 'assignment_id' => $lease,
        ], $family);
        if ($physical) {
            $commands->execute($operator, $task->id, [
                'action' => 'start_step', 'step_id' => $task->steps()->sole()->id, 'version' => $task->refresh()->version,
                'operation_key' => (string) Str::uuid(), 'assignment_id' => $lease,
            ], $family);
        }
        $task->refresh();
        $this->assertSame(OperationalTask::IN_PROGRESS, $task->status);
        $this->assertTrue($task->hasActiveAssignment());
        $version = $task->version;
        $before = $this->inventory();
        $route = $this->path($task).'/supervisor-reassignment';
        $key = (string) Str::uuid();
        config(['mobile.task_supervisor_reassignment' => true]);
        $session = $this->headers($admin);
        $input = ['version' => $version, 'operatorId' => (string) $alternate->id, 'reason' => 'Cobertura de turno sintética'];
        $this->getJson($route, $session)->assertOk()->assertJsonPath('leaseActive', true)
            ->assertJsonPath('reassignable', false)->assertJsonPath('items', []);
        $this->postJson($route, $input, $session + ['Idempotency-Key' => $key])->assertConflict();

        $this->travelTo($task->assignment_expires_at->addSecond(), function () use ($admin, $task, $alternate, $physical, $route, $input, $key, $lease, $version): void {
            $session = $this->headers($admin);
            $this->getJson($route, $session)->assertOk()->assertJsonPath('leaseActive', false)->assertJsonPath('reassignable', ! $physical);
            if ($physical) {
                $this->postJson($route, $input, $session + ['Idempotency-Key' => $key])->assertConflict();
                $this->assertSame($lease, $task->refresh()->assignment_id);
                $this->assertSame($version, $task->version);
                $this->assertSame(OperationalTask::IN_PROGRESS, $task->steps()->sole()->status);

                return;
            }
            $proof = $this->postJson($route, $input, $session + ['Idempotency-Key' => $key])->assertOk()
                ->assertJsonPath('status', OperationalTask::PAUSED)->assertJsonPath('version', $version + 1)->json();
            $this->getJson($route.'-operations/'.$key, $session)->assertOk()->assertExactJson($proof);
            $this->assertDatabaseHas('operational_tasks', [
                'id' => $task->id, 'assignee_id' => $alternate->id, 'status' => OperationalTask::PAUSED, 'version' => $version + 1,
                'assignment_id' => null, 'assignment_session_hash' => null, 'assignment_expires_at' => null,
            ]);
        });
        $this->assertSame($physical ? 0 : 1, $task->events()->where('action', 'reassign')->count());
        $this->assertEquals($before, $this->inventory());
    }

    public static function runningReassignmentScenarios(): array
    {
        return ['sin paso físico iniciado' => [false], 'con paso físico iniciado' => [true]];
    }

    public function test_assigns_once_without_taking_a_lease_and_recovers_the_original_operator_after_a_web_reassignment(): void
    {
        [$admin, $otherAdmin, $operator, $alternate, $client, $site, $task] = $this->fixture();
        $session = $this->headers($admin);
        $otherSession = $this->headers($otherAdmin);
        $path = $this->path($task);
        $key = (string) Str::uuid();
        $audit = AuditLog::query()->count();
        $before = $this->inventory();
        $context = $this->getJson($path.'/supervisor-assignment', $session)->assertOk()
            ->assertJsonPath('taskId', (string) $task->id)->assertJsonPath('clientId', (string) $client->id)
            ->assertJsonPath('warehouseId', (string) $site->id)->assertJsonPath('version', $task->version)
            ->assertJsonPath('assignable', true)->assertJsonPath('nextPage', null)->json();
        $this->assertSame([
            ['id' => (string) $operator->id, 'name' => $operator->name], ['id' => (string) $alternate->id, 'name' => $alternate->name],
        ], $context['items']);
        $this->getJson($path.'/supervisor-assignment', $otherSession)->assertOk()->assertExactJson($context);
        $capability = collect($this->getJson('/api/mobile/v1/me', $session)->assertOk()->json('capabilities'))->firstWhere('key', MobileReceiptTaskAssignment::PERMISSION);
        $this->assertSame([['clientId' => (string) $client->id, 'clientName' => $client->name, 'warehouseId' => (string) $site->id, 'warehouseName' => $site->name]], $capability['scopes']);

        $input = ['version' => $context['version'], 'operatorId' => (string) $alternate->id];
        $proof = $this->postJson($path.'/supervisor-assignment', $input, $session + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->assertSame([
            'operationKey' => $key, 'taskId' => (string) $task->id, 'clientId' => (string) $client->id, 'warehouseId' => (string) $site->id,
            'operatorId' => (string) $alternate->id, 'version' => $context['version'] + 1, 'recordedAt' => $task->events()->where('action', 'assign')->sole()->created_at->utc()->format('Y-m-d\TH:i:s\Z'), 'correlationId' => $key,
        ], $proof);
        $this->assertDatabaseHas('operational_tasks', [
            'id' => $task->id, 'assignee_id' => $alternate->id, 'status' => OperationalTask::PENDING, 'version' => $context['version'] + 1,
            'assignment_id' => null, 'assignment_session_hash' => null, 'assignment_expires_at' => null, 'started_at' => null,
        ]);
        $this->assertCount(1, $task->events()->where('action', 'assign')->get());
        $this->assertSame($audit + 1, AuditLog::query()->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'operational_task_assign', 'user_id' => $admin->id, 'correlation_id' => $key, 'source' => 'mobile']);
        $this->assertEquals($before, $this->inventory());

        $readback = $path.'/supervisor-assignment-operations/'.$key;
        $newSession = $this->headers($admin);
        $this->getJson($readback, $newSession)->assertOk()->assertExactJson($proof);
        $this->postJson($path.'/supervisor-assignment', $input, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($path.'/supervisor-assignment', array_replace($input, ['operatorId' => (string) $operator->id]), $newSession + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($readback, $otherSession)->assertNotFound();
        $this->postJson($path.'/supervisor-assignment', $input, $otherSession + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($path.'/supervisor-assignment', $input, $otherSession + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($path.'/supervisor-assignment?page=1', $newSession)->assertOk()->assertJsonPath('assignable', false)->assertJsonPath('items', []);
        $this->getJson('/api/mobile/v1/me', $newSession)->assertOk()->assertJsonFragment(['key' => MobileReceiptTaskAssignment::PERMISSION]);

        app(TaskCommands::class)->execute($admin, $task->id, [
            'action' => 'reassign', 'version' => $proof['version'], 'assignee_id' => $operator->id,
            'reason' => 'Reasignación Web sintética', 'operation_key' => (string) Str::uuid(),
        ]);
        $this->assertSame($operator->id, $task->refresh()->assignee_id);
        $this->getJson($readback, $newSession)->assertOk()->assertExactJson($proof);
        $this->scope($admin, $client, Warehouse::factory()->for($client)->create(['active' => true]));
        OperationalTaskScope::query()->where('user_id', $admin->id)->where('warehouse_id', $site->id)->update(['enabled' => false]);
        $this->getJson($readback, $newSession)->assertNotFound();
        $this->assertEquals($before, $this->inventory());
        $this->assertSame(1, $task->events()->where('action', 'assign')->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_paginates_current_operators_for_the_exact_pair_and_rechecks_role_and_scope_on_write(): void
    {
        [$admin, $otherAdmin, $operator, $alternate, $client, $site, $task] = $this->fixture();
        $session = $this->headers($admin);
        $path = $this->path($task).'/supervisor-assignment';
        $key = (string) Str::uuid();
        $headers = $session + ['Idempotency-Key' => $key];
        $input = ['version' => $task->version, 'operatorId' => (string) $operator->id];
        $otherClient = Client::factory()->create(['active' => true]);
        $otherWarehouse = Warehouse::factory()->for($otherClient)->create(['active' => true]);
        $this->scope($otherAdmin, $otherClient, $otherWarehouse);
        $foreign = $this->actor(Role::ALMACEN, 'No habilitado');
        $this->scope($foreign, $otherClient, $otherWarehouse);
        $otherTask = $this->task($otherAdmin, $otherClient, $otherWarehouse);
        $this->getJson($this->path($otherTask).'/supervisor-assignment', $session)->assertNotFound();
        $this->getJson($path, $this->headers($operator))->assertForbidden();

        foreach (range(1, 25) as $position) {
            $candidate = $this->actor(Role::ALMACEN, 'Operario '.sprintf('%02d', $position));
            $this->scope($candidate, $client, $site);
        }
        $first = $this->getJson($path.'?page=1', $session)->assertOk()->assertJsonPath('nextPage', 2)->assertJsonCount(25, 'items')->json('items');
        $second = $this->getJson($path.'?page=2', $session)->assertOk()->assertJsonPath('nextPage', null)->assertJsonCount(2, 'items')->json('items');
        $this->assertCount(27, array_unique(array_column([...$first, ...$second], 'id')));
        $this->assertNotContains((string) $foreign->id, array_column([...$first, ...$second], 'id'));
        $this->getJson($path.'?page=1001', $session)->assertUnprocessable();
        config(['mobile.task_supervisor_assignment' => false]);
        $this->getJson($path, $session)->assertNotFound();
        config(['mobile.task_supervisor_assignment' => true]);

        $this->postJson($path, $input, $session)->assertUnprocessable()->assertJsonPath('code', 'invalid_idempotency_key');
        $this->postJson($path, $input + ['action' => 'reassign'], $headers)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['version' => (string) $task->version]), $headers)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['version' => $task->version + 1]), $headers)->assertConflict();
        $this->postJson($path, array_replace($input, ['operatorId' => (string) $otherAdmin->id]), $headers)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['operatorId' => (string) $foreign->id]), $headers)->assertUnprocessable();
        OperationalTaskScope::query()->where('user_id', $operator->id)->where('warehouse_id', $site->id)->update(['enabled' => false]);
        $this->postJson($path, $input, $headers)->assertUnprocessable();
        $alternate->update(['active' => false]);
        $this->postJson($path, array_replace($input, ['operatorId' => (string) $alternate->id]), $headers)->assertUnprocessable();
        $this->assertSame(0, $task->events()->where('action', 'assign')->count());
        $this->assertNull($task->refresh()->assignee_id);
        GoodsReceipt::query()->whereKey($task->source_id)->update(['status' => GoodsReceipt::STATUS_CANCELLED]);
        $this->getJson($path, $session)->assertOk()->assertJsonPath('assignable', false);
        $this->postJson($path, $input, $headers)->assertUnprocessable();
    }

    public function test_mobile_never_promotes_web_receipts_or_reassigns_a_previously_released_task(): void
    {
        [$admin, , $operator, $alternate, , , $task] = $this->fixture();
        $session = $this->headers($admin);
        $path = $this->path($task);
        $key = (string) Str::uuid();
        $version = $task->version;
        app(TaskCommands::class)->execute($admin, $task->id, [
            'action' => 'assign', 'version' => $version, 'assignee_id' => $operator->id, 'operation_key' => $key,
        ]);
        $this->getJson($path.'/supervisor-assignment-operations/'.$key, $session)->assertNotFound();
        $this->postJson($path.'/supervisor-assignment', ['version' => $version, 'operatorId' => (string) $operator->id],
            $session + ['Idempotency-Key' => $key])->assertNotFound();
        app(TaskCommands::class)->execute($admin, $task->id, [
            'action' => 'release', 'version' => $task->refresh()->version, 'reason' => 'Liberación Web sintética', 'operation_key' => (string) Str::uuid(),
        ]);
        $task->refresh();
        $this->assertNull($task->assignee_id);
        $this->getJson($path.'/supervisor-assignment', $session)->assertOk()->assertJsonPath('assignable', false);
        $this->postJson($path.'/supervisor-assignment', ['version' => $task->version, 'operatorId' => (string) $alternate->id],
            $session + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        app(TaskCommands::class)->execute($admin, $task->id, [
            'action' => 'assign', 'version' => $task->version, 'assignee_id' => $alternate->id, 'operation_key' => (string) Str::uuid(),
        ]);
        $this->assertSame($alternate->id, $task->refresh()->assignee_id);
    }

    public function test_assignment_and_event_roll_back_together_when_audit_fails(): void
    {
        [$admin, , $operator, , , , $task] = $this->fixture();
        $session = $this->headers($admin);
        $key = (string) Str::uuid();
        $path = $this->path($task);
        $input = ['version' => $task->version, 'operatorId' => (string) $operator->id];
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')) {
                throw new RuntimeException('fixture: assignment audit failed');
            }
        });
        $this->postJson($path.'/supervisor-assignment', $input, $session + ['Idempotency-Key' => $key])->assertInternalServerError();
        $this->assertNull($task->refresh()->assignee_id);
        $this->assertSame($input['version'], $task->version);
        $this->assertDatabaseMissing('operational_task_events', ['operation_key' => $key]);
        $this->getJson($path.'/supervisor-assignment-operations/'.$key, $session)->assertNotFound();
        $fail = false;
        $this->postJson($path.'/supervisor-assignment', $input, $session + ['Idempotency-Key' => $key])->assertOk();
    }

    private function fixture(): array
    {
        $client = Client::factory()->create(['active' => true]);
        $site = Warehouse::factory()->for($client)->create(['active' => true]);
        $admin = $this->actor(Role::ADMINISTRACION, 'Supervisor');
        $otherAdmin = $this->actor(Role::ADMINISTRACION, 'Control supervisor');
        $operator = $this->actor(Role::ALMACEN, 'Almacén A');
        $alternate = $this->actor(Role::ALMACEN, 'Almacén B');
        foreach ([$admin, $otherAdmin, $operator, $alternate] as $actor) {
            $this->scope($actor, $client, $site);
        }

        return [$admin, $otherAdmin, $operator, $alternate, $client, $site, $this->task($admin, $client, $site)];
    }

    private function task(User $admin, Client $client, Warehouse $warehouse, bool $physical = false): OperationalTask
    {
        $receipt = GoodsReceipt::factory()->for($client)->create(['notify_on_confirmation' => false]);
        $location = Location::factory()->for($warehouse)->create(['active' => true]);
        $item = Item::factory()->for($client)->create();
        $line = GoodsReceiptLine::factory()->for($receipt)->for($item)->create(['location_id' => $location->id]);
        $created = app(TaskCommands::class)->create($admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'kind' => 'receipt-review',
            'source_type' => 'receipt', 'source_id' => $receipt->id, 'occurrence' => '0', 'priority' => 'normal',
            'operation_key' => (string) Str::uuid(), 'steps' => [[
                'instruction' => 'Cotejar recepción sintética', 'kind' => $physical ? 'physical' : 'check',
                'source_ref' => $physical ? $line->id : null, 'required' => true,
            ]],
        ]);

        return OperationalTask::query()->findOrFail($created['task_id']);
    }

    private function scope(User $actor, Client $client, Warehouse $site): void
    {
        OperationalTaskScope::query()->create(['user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $site->id, 'enabled' => true]);
    }

    private function actor(string $role, string $name): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['name' => $name]);
    }

    private function inventory(): array
    {
        return collect(['goods_receipts', 'goods_receipt_lines', 'stock_pallets', 'stock_reservations', 'inventory_movements'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->all()])->all();
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function path(OperationalTask $task): string
    {
        return '/api/mobile/v1/tasks/'.$task->id;
    }
}
