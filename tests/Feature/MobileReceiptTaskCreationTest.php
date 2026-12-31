<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaIdentity;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobileReceiptTaskCreationTest extends TestCase
{
    private const API = '/api/mobile/v1';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.task_supervisor_creation' => true, 'wms.pda_guided_receipts' => true]);
        Queue::fake();
    }

    public function test_supervisor_creates_one_scoped_documentary_check_and_the_operator_finishes_it_in_the_pda(): void
    {
        [$client, $warehouse, $admin] = $this->pair();
        [$otherClient, $otherWarehouse, $otherAdmin] = $this->pair();
        $peer = $this->actor(Role::ADMINISTRACION, $client, $warehouse);
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $siteB = Warehouse::factory()->for($client)->create(['active' => true]);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-COTEJO-51');
        $draft = $this->entry($client, $warehouse, $admin, 'ENT-COTEJO-52', ['status' => GoodsReceipt::STATUS_DRAFT]);
        $foreign = $this->entry($otherClient, $otherWarehouse, $otherAdmin, 'ENT-AJENA-51');
        $this->entry($client, $siteB, $admin, 'ENT-OTRA-NAVE');
        $this->entry($client, $warehouse, $admin, 'ENT-SIN-AVISO', ['inbound_notice_id' => null]);
        $this->entry($client, $warehouse, $admin, 'ENT-CANCELADA', ['status' => GoodsReceipt::STATUS_CANCELLED]);
        $this->entry($client, $warehouse, $admin, 'ENT-SIN-LINEAS')->lines()->delete();
        $ambiguous = $this->entry($client, $warehouse, $admin, 'ENT-DESTINO-CRUZADO');
        $ambiguous->lines()->update(['location_id' => Location::factory()->for($siteB)->create()->id]);
        $open = $this->entry($client, $warehouse, $admin, 'ENT-CON-TAREA');
        $old = app(TaskCommands::class)->create($admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'source_type' => 'receipt', 'source_id' => $open->id,
            'kind' => 'recepcion', 'occurrence' => 'previa-web', 'priority' => 'normal', 'operation_key' => (string) Str::uuid(),
            'steps' => [['kind' => 'check', 'required' => true, 'instruction' => 'Comprobación de una entrada en Web.']],
        ]);
        $path = self::API.'/tasks/receipt-checks';
        $queue = self::API.'/tasks/receipt-check-options?'.http_build_query(['clientId' => $client->id, 'warehouseId' => $warehouse->id]);
        $adminHeaders = $this->headers($admin);
        $peerHeaders = $this->headers($peer);
        $operatorHeaders = $this->headers($operator);
        $foreignHeaders = $this->headers($otherAdmin);
        $key = (string) Str::uuid();
        $operation = self::API.'/tasks/receipt-check-operations/'.$key;
        $input = ['clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id, 'receiptId' => 'entrada-'.$entry->id, 'priority' => 'urgent'];
        $write = $adminHeaders + ['Idempotency-Key' => $key];
        $scope = collect($this->getJson(self::API.'/me', $adminHeaders)->assertOk()->json('capabilities'))->firstWhere('key', 'tasks.supervisor.create');
        $this->assertSame([(string) $client->id], array_column($scope['scopes'], 'clientId'));
        $this->assertSame([(string) $warehouse->id], array_column($scope['scopes'], 'warehouseId'));
        $this->getJson($queue, $operatorHeaders)->assertForbidden();
        $this->getJson($queue, $foreignHeaders)->assertNotFound();
        $this->getJson($queue.'&limit=1', $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.receiptId', 'entrada-'.$draft->id)->assertJsonPath('nextPage', 2);
        $this->getJson($queue.'&query=COTEJO-51', $adminHeaders)->assertOk()->assertExactJson([
            'clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id,
            'items' => [['receiptId' => 'entrada-'.$entry->id, 'reference' => 'ENT-COTEJO-51', 'receiptStatus' => 'pending_review']],
            'page' => 1, 'nextPage' => null,
        ]);
        $this->getJson($queue.'&query=COTEJO-51', $peerHeaders)->assertOk()->assertJsonPath('items.0.receiptId', $input['receiptId']);
        $this->getJson($queue, $adminHeaders)->assertOk()->assertJsonCount(2, 'items');
        $this->getJson($operation, $adminHeaders)->assertNotFound();
        $this->postJson($path, $input + ['steps' => []], $write)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['priority' => 'unknown']), $write)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['receiptId' => 'entrada-'.$foreign->id]), $write)->assertNotFound();
        $this->postJson($path, array_replace($input, ['receiptId' => 'entrada-'.$ambiguous->id]), $write)->assertUnprocessable();
        $this->postJson($path, array_replace($input, ['receiptId' => 'entrada-'.$open->id]), $write)->assertConflict();
        $this->assertDatabaseCount('operational_tasks', 1);
        $this->assertDatabaseCount('operational_task_events', 1);
        $stock = $this->stockSnapshot();

        $proof = $this->postJson($path, $input, $write)->assertCreated()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->assertJsonPath('receiptId', $input['receiptId'])
            ->assertJsonPath('priority', 'urgent')->assertJsonPath('taskStatus', 'pending')->assertJsonPath('version', 1)
            ->assertJsonMissingPath('fingerprint')->assertJsonMissingPath('receiptLines')->json();
        $task = OperationalTask::query()->findOrFail($proof['taskId']);
        $step = $task->steps()->sole();
        $this->assertSame('recepcion', $task->kind);
        $this->assertSame('comprobacion', $task->occurrence);
        $this->assertSame(OperationalTask::PRIORITIES['urgent'], $task->priority);
        $this->assertSame($entry->id, $task->source_id);
        $this->assertNull($task->assignee_id);
        $this->assertNull($task->assignment_id);
        $this->assertEquals($step->id, $proof['nextStepId']);
        $this->assertSame('check', $step->kind);
        $this->assertTrue($step->required);
        $this->assertNull($step->source_ref);
        $this->assertSame('Coteja la documentación de la entrada.', $step->instruction);
        $this->assertDatabaseHas('audit_logs', ['event' => 'operational_task_create', 'source' => 'mobile', 'correlation_id' => $key, 'user_id' => $admin->id]);
        $this->postJson($path, $input, $peerHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($path, $input, $peerHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($path, array_replace($input, ['priority' => 'high']), $write)->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path, $input, $write)->assertCreated()->assertExactJson($proof);
        $this->getJson($operation, $peerHeaders)->assertNotFound();
        $this->getJson(self::API.'/tasks/receipt-check-operations/'.OperationalTask::query()->findOrFail($old['task_id'])->creation_key, $adminHeaders)
            ->assertNotFound();
        $this->getJson($queue.'&query=COTEJO-51', $adminHeaders)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/tasks?available=1', $operatorHeaders)->assertOk()->assertJsonPath('items.0.id', (string) $task->id);
        $this->assertSame(1, $task->events()->where('action', 'create')->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 0);

        $this->finishInPda($task, $admin, $operator);
        $this->assertSame('closed', $task->refresh()->status);
        $this->assertNull($task->assignment_id);
        $this->assertSame($operator->id, $task->closed_by);
        $this->assertNull($step->refresh()->evidence_id);
        $this->assertEquals($stock, $this->stockSnapshot());
        Queue::assertNothingPushed();

        $this->deleteJson(self::API.'/auth/sessions/current', [], $adminHeaders)->assertNoContent();
        $resumed = $this->headers($admin);
        $this->getJson($operation, $resumed)->assertOk()->assertExactJson($proof);
        $this->postJson($path, $input, $resumed + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($proof);
        $this->postJson($path, $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($operation, $resumed)->assertForbidden();
    }

    public function test_create_rolls_back_if_its_event_fails_and_can_retry_with_the_same_key(): void
    {
        [$client, $warehouse, $admin] = $this->pair();
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-REINTENTO-51');
        $input = ['clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id, 'receiptId' => 'entrada-'.$entry->id, 'priority' => 'low'];
        $key = (string) Str::uuid();
        $request = $this->headers($admin) + ['Idempotency-Key' => $key];
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: falló el evento de alta');
            }
        });
        $stock = $this->stockSnapshot();
        $this->postJson(self::API.'/tasks/receipt-checks', $input, $request)->assertInternalServerError();
        $this->assertDatabaseCount('operational_tasks', 0);
        $this->assertDatabaseCount('operational_task_steps', 0);
        $this->assertDatabaseCount('operational_task_events', 0);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'operational_task_create', 'correlation_id' => $key]);
        $fail = false;
        $this->postJson(self::API.'/tasks/receipt-checks', $input, $request)->assertCreated()->assertJsonPath('priority', 'low');
        $this->assertDatabaseCount('operational_tasks', 1);
        $this->assertDatabaseCount('operational_task_events', 1);
        $this->assertEquals($stock, $this->stockSnapshot());
    }

    public function test_mobile_completes_the_held_documentary_check_atomically_and_recovers_it_with_current_scope(): void
    {
        config(['mobile.receipt_check_completion' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $peer = $this->actor(Role::ALMACEN, $client, $warehouse);
        [$otherClient, $otherWarehouse] = $this->pair();
        $foreign = $this->actor(Role::ALMACEN, $otherClient, $otherWarehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-COTEJO-58');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $step = $task->steps()->sole();
        $path = self::API.'/tasks/'.$task->id;
        $contextPath = $path.'/receipt-check-context';
        $operatorHeaders = $this->headers($operator);
        $foreignHeaders = $this->headers($foreign);
        $peerHeaders = $this->headers($peer);
        $adminHeaders = $this->headers($admin);
        $this->getJson(self::API.'/me', $operatorHeaders)->assertOk()
            ->assertJsonFragment(['key' => 'tasks.receipt-check.complete']);
        $this->getJson(self::API.'/me', $adminHeaders)->assertOk()
            ->assertJsonMissing(['key' => 'tasks.receipt-check.complete']);
        $this->getJson($contextPath, $operatorHeaders)->assertNotFound();
        $assignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 1], $operatorHeaders + ['Idempotency-Key' => $assignment])->assertOk()
            ->assertJsonPath('assignment.id', $assignment)->assertJsonPath('version', 2);
        $context = $this->getJson($contextPath, $operatorHeaders)->assertOk()
            ->assertJsonPath('taskId', (string) $task->id)->assertJsonPath('receiptId', 'entrada-'.$entry->id)
            ->assertJsonPath('receiptReference', 'ENT-COTEJO-58')->assertJsonPath('receiptStatus', 'pending_review')
            ->assertJsonPath('stepId', (string) $step->id)->assertJsonPath('instruction', 'Coteja la documentación de la entrada.')
            ->assertJsonPath('assignmentId', $assignment)->assertJsonPath('version', 2)->assertJsonPath('taskStatus', 'pending')->json();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $context['precondition']);
        foreach ([$foreignHeaders, $peerHeaders] as $headers) {
            $this->getJson($contextPath, $headers)->assertNotFound();
        }
        $this->getJson($contextPath, $adminHeaders)->assertForbidden();
        $this->getJson($contextPath)->assertUnauthorized();

        $key = (string) Str::uuid();
        $write = $operatorHeaders + ['Idempotency-Key' => $key];
        $action = $path.'/complete-receipt-check';
        $proofPath = $path.'/receipt-check-completion-operations/'.$key;
        $input = ['assignmentId' => $assignment, 'version' => 2, 'stepId' => (string) $step->id, 'precondition' => $context['precondition']];
        $newFamily = $this->headers($operator);
        $this->getJson($contextPath, $newFamily)->assertConflict()->assertJsonPath('code', 'conflict');
        $this->postJson($action, $input, $newFamily + ['Idempotency-Key' => $key])->assertConflict()->assertJsonPath('code', 'conflict');
        $this->postJson($action, $input + ['quantityUnits' => 4], $write)->assertUnprocessable();
        $this->postJson($action, array_replace($input, ['stepId' => (string) ($step->id + 1)]), $write)->assertConflict();
        $this->postJson($action, array_replace($input, ['version' => 1]), $write)->assertConflict();
        $entry->forceFill(['receipt_number' => 'ENT-COTEJO-58-B'])->save();
        $this->postJson($action, $input, $write)->assertConflict()->assertJsonPath('code', 'conflict');
        $input['precondition'] = $this->getJson($contextPath, $operatorHeaders)->assertOk()
            ->assertJsonPath('receiptReference', 'ENT-COTEJO-58-B')->json('precondition');
        $this->getJson($proofPath, $operatorHeaders)->assertNotFound();
        $this->assertSame(['create', 'acquire'], $task->events()->orderBy('id')->pluck('action')->all());
        $stock = $this->stockSnapshot();
        $notice = $entry->inboundNotice()->firstOrFail()->getAttributes();

        $receipt = $this->postJson($action, $input, $write)->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)
            ->assertJsonPath('taskId', (string) $task->id)->assertJsonPath('stepId', (string) $step->id)
            ->assertJsonPath('receiptId', 'entrada-'.$entry->id)
            ->assertJsonPath('clientId', (string) $client->id)->assertJsonPath('warehouseId', (string) $warehouse->id)
            ->assertJsonPath('taskStatus', 'closed')->assertJsonPath('stepStatus', 'confirmed')->assertJsonPath('version', 5)
            ->assertJsonMissingPath('fingerprint')->assertJsonMissingPath('assignmentId')->json();
        $this->postJson($action, $input, $write)->assertOk()->assertExactJson($receipt);
        $this->postJson($action, array_replace($input, ['version' => 3]), $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($action, $input, $newFamily + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($contextPath, $operatorHeaders)->assertConflict();
        $this->getJson($path.'/operations/'.$assignment, $operatorHeaders)->assertNotFound();
        $this->getJson($proofPath, $newFamily)->assertOk()->assertExactJson($receipt);
        $this->getJson($proofPath, $peerHeaders)->assertNotFound();
        $this->getJson($proofPath, $foreignHeaders)->assertNotFound();
        $this->getJson($proofPath, $adminHeaders)->assertForbidden();
        OperationalTaskScope::query()->where('user_id', $operator->id)->update(['enabled' => false]);
        $this->getJson($proofPath, $newFamily)->assertNotFound();

        $this->assertSame(['create', 'acquire', 'start', 'confirm_step', 'close'], $task->events()->orderBy('id')->pluck('action')->all());
        $this->assertSame($operator->id, $task->refresh()->closed_by);
        $this->assertNull($task->assignment_id);
        $this->assertNull($task->assignment_session_hash);
        $this->assertNull($task->assignment_expires_at);
        $this->assertSame($operator->id, $step->refresh()->confirmed_by);
        $this->assertNull($step->evidence_id);
        $this->assertNull($step->evidence);
        $confirm = $task->events()->where('action', 'confirm_step')->sole();
        $this->assertSame('receipt_documentary', $confirm->result['confirmation']['mode']);
        $this->assertSame($key, $confirm->result['confirmation']['closure_key']);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'operational_task_close', 'source' => 'mobile', 'correlation_id' => $key, 'user_id' => $operator->id,
        ]);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertEquals($stock, $this->stockSnapshot());
        $this->assertEquals($notice, $entry->inboundNotice()->firstOrFail()->getAttributes());
        Queue::assertNothingPushed();
    }

    public function test_mobile_rejects_a_web_lease_and_non_mobile_provenance_then_closes_an_already_started_check(): void
    {
        config(['mobile.receipt_check_completion' => true, 'operational_tasks.assignment_ttl_seconds' => 30]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-TOMA-WEB-58');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $contextPath = $path.'/receipt-check-context';
        $headers = $this->headers($operator);
        $commands = app(TaskCommands::class);
        $webFamily = hash('sha256', 'web-session-test');
        $webKey = (string) Str::uuid();
        $commands->acquire($operator, $task->id, ['version' => 1, 'operation_key' => $webKey], $webFamily);
        $commands->execute($operator, $task->id, [
            'action' => 'start', 'version' => 2, 'operation_key' => (string) Str::uuid(), 'assignment_id' => $webKey,
        ], $webFamily);
        $this->getJson($contextPath, $headers)->assertConflict()->assertJsonPath('code', 'conflict');
        $this->assertSame(3, $task->refresh()->version);

        $this->travel(31)->seconds();
        $this->getJson($contextPath, $headers)->assertConflict();
        $assignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 3], $headers + ['Idempotency-Key' => $assignment])->assertOk()
            ->assertJsonPath('assignment.id', $assignment);
        $input = $this->getJson($contextPath, $headers)->assertOk()
            ->assertJsonPath('taskStatus', 'in_progress')->assertJsonPath('version', 4)
            ->json();
        $this->postJson($path.'/complete-receipt-check', array_intersect_key($input, array_flip(['assignmentId', 'version', 'stepId', 'precondition'])),
            $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJsonPath('version', 6);
        $this->assertSame(1, $task->events()->where('action', 'start')->count());

        $webEntry = $this->entry($client, $warehouse, $admin, 'ENT-ORIGEN-WEB-58');
        $webTask = $commands->create($admin, [
            'operation_key' => (string) Str::uuid(), 'source_type' => 'receipt', 'source_id' => $webEntry->id,
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'kind' => 'recepcion', 'occurrence' => 'comprobacion',
            'priority' => 'normal', 'steps' => [['kind' => 'check', 'required' => true, 'instruction' => 'Coteja la documentación de la entrada.']],
        ]);
        $webPath = self::API.'/tasks/'.$webTask['task_id'];
        $this->postJson($webPath.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->getJson($webPath.'/receipt-check-context', $headers)->assertNotFound();
        config(['mobile.receipt_check_completion' => false]);
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'tasks.receipt-check.complete']);
        $this->getJson($contextPath, $headers)->assertNotFound();
    }

    public function test_mobile_rolls_back_start_confirmation_and_close_if_the_close_audit_fails(): void
    {
        config(['mobile.receipt_check_completion' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-ROLLBACK-COTEJO-58');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $headers = $this->headers($operator);
        $assignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $assignment])->assertOk();
        $context = $this->getJson($path.'/receipt-check-context', $headers)->assertOk()->json();
        $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']));
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $proof = $path.'/receipt-check-completion-operations/'.$key;
        $stock = $this->stockSnapshot();
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array('operational_task_close', $query->bindings, true)) {
                throw new RuntimeException('fixture: falló la auditoría de cierre');
            }
        });

        $this->postJson($path.'/complete-receipt-check', $input, $write)->assertInternalServerError();
        $this->assertSame(['create', 'acquire'], $task->events()->orderBy('id')->pluck('action')->all());
        $this->assertSame('pending', $task->refresh()->status);
        $this->assertSame(2, $task->version);
        $this->assertSame($assignment, $task->assignment_id);
        $this->assertSame('pending', $task->steps()->sole()->status);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'operational_task_start', 'source' => 'mobile']);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'operational_task_confirm_step', 'source' => 'mobile']);
        $this->getJson($proof, $headers)->assertNotFound();
        $this->assertEquals($stock, $this->stockSnapshot());

        $fail = false;
        $receipt = $this->postJson($path.'/complete-receipt-check', $input, $write)->assertOk()->assertJsonPath('taskStatus', 'closed')->json();
        $this->getJson($proof, $headers)->assertOk()->assertExactJson($receipt);
        $this->assertEquals($stock, $this->stockSnapshot());
    }

    public function test_mobile_releases_a_pending_documentary_take_once_and_recovers_it_after_another_operator_takes_it(): void
    {
        config(['mobile.receipt_check_release' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $peer = $this->actor(Role::ALMACEN, $client, $warehouse);
        [$outsideClient, $outsideWarehouse] = $this->pair();
        $foreign = $this->actor(Role::ALMACEN, $outsideClient, $outsideWarehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-LIBERAR-60');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $step = $task->steps()->sole();
        $path = self::API.'/tasks/'.$task->id;
        $contextPath = $path.'/receipt-check-release-context';
        $action = $path.'/release-receipt-check';
        $headers = $this->headers($operator);
        $peerHeaders = $this->headers($peer);
        $foreignHeaders = $this->headers($foreign);
        $otherFamily = $this->headers($operator);

        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonFragment(['key' => 'tasks.receipt-check.release'])
            ->assertJsonMissing(['key' => 'tasks.receipt-check.complete']);
        $this->getJson(self::API.'/me', $this->headers($admin))->assertOk()->assertJsonMissing(['key' => 'tasks.receipt-check.release']);
        $this->getJson($contextPath, $headers)->assertNotFound();
        $assignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $assignment])->assertOk()
            ->assertJsonPath('assignment.id', $assignment)->assertJsonPath('version', 2);
        $this->getJson($contextPath, $headers)->assertOk()->assertExactJson([
            'taskId' => (string) $task->id, 'receiptId' => 'entrada-'.$entry->id, 'stepId' => (string) $step->id,
            'clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id,
            'receiptReference' => 'ENT-LIBERAR-60', 'receiptStatus' => 'pending_review',
            'instruction' => $step->instruction, 'taskStatus' => 'pending', 'stepStatus' => 'pending',
            'version' => 2, 'assignmentId' => $assignment,
        ]);
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $proof = $path.'/receipt-check-release-operations/'.$key;
        $input = ['assignmentId' => $assignment, 'version' => 2, 'reason' => 'Entrego la comprobación al siguiente operario.'];
        $this->getJson($contextPath, $otherFamily)->assertConflict();
        $this->postJson($action, $input, $otherFamily + ['Idempotency-Key' => $key])->assertConflict();
        foreach ([$peerHeaders, $foreignHeaders] as $stranger) {
            $this->getJson($contextPath, $stranger)->assertNotFound();
            $this->postJson($action, $input, $stranger + ['Idempotency-Key' => $key])->assertNotFound();
        }
        $this->postJson($action, ['version' => 1] + $input, $write)->assertConflict();
        $this->postJson($action, ['assignmentId' => (string) Str::uuid()] + $input, $write)->assertConflict();
        $this->postJson($action, ['reason' => ' '] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['reason' => str_repeat('a', 1001)] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['version' => '2'] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['stepId' => (string) $step->id] + $input, $write)->assertUnprocessable();
        $this->getJson($proof, $headers)->assertNotFound();
        $this->assertSame(['create', 'acquire'], $task->events()->orderBy('id')->pluck('action')->all());
        $stock = $this->stockSnapshot();
        $notice = $entry->inboundNotice()->firstOrFail()->getAttributes();
        $beforeStep = $step->getAttributes();

        $receipt = $this->postJson($action, $input, $write)->assertOk()->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('taskId', (string) $task->id)
            ->assertJsonPath('receiptId', 'entrada-'.$entry->id)->assertJsonPath('stepId', (string) $step->id)
            ->assertJsonPath('clientId', (string) $client->id)->assertJsonPath('warehouseId', (string) $warehouse->id)
            ->assertJsonPath('taskStatus', 'pending')->assertJsonPath('stepStatus', 'pending')->assertJsonPath('version', 3)
            ->assertJsonMissingPath('reason')->assertJsonMissingPath('assignmentId')->json();
        $this->assertNull($task->refresh()->assignee_id);
        $this->assertNull($task->assignment_id);
        $this->assertNull($task->assignment_session_hash);
        $this->assertNull($task->assignment_expires_at);
        $this->assertSame('pending', $task->status);
        $event = $task->events()->where('action', 'release')->sole();
        $this->assertSame($input['reason'], $event->reason);
        $this->assertSame($event->created_at->utc()->toIso8601ZuluString(), $receipt['recordedAt']);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'operational_task_release', 'source' => 'mobile', 'correlation_id' => $key, 'user_id' => $operator->id,
        ]);
        $this->postJson($action, $input, $write)->assertOk()->assertExactJson($receipt);
        $this->postJson($action, ['reason' => 'Cambio de intención.'] + $input, $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($action, $input, $otherFamily + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson(self::API.'/tasks?available=true', $peerHeaders)->assertOk()
            ->assertJsonPath('items.0.id', (string) $task->id)->assertJsonPath('items.0.version', 3);
        $this->postJson($path.'/assignment', ['version' => 3], $peerHeaders + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('version', 4);
        $this->getJson($proof, $otherFamily)->assertOk()->assertExactJson($receipt);
        $this->postJson($action, $input, $write)->assertOk()->assertExactJson($receipt);
        $this->getJson($proof, $peerHeaders)->assertNotFound();
        $this->getJson($proof, $foreignHeaders)->assertNotFound();
        $this->getJson($proof)->assertUnauthorized();
        $this->assertSame($peer->id, $task->refresh()->assignee_id);
        $this->assertSame(4, $task->version);
        $this->assertSame(['create', 'acquire', 'release', 'acquire'], $task->events()->orderBy('id')->pluck('action')->all());
        $warehouse->update(['active' => false]);
        $this->getJson($proof, $otherFamily)->assertNotFound();
        $warehouse->update(['active' => true]);
        $this->getJson($proof, $otherFamily)->assertOk()->assertExactJson($receipt);
        OperationalTaskScope::query()->where('user_id', $operator->id)->update(['enabled' => false]);
        $this->getJson($proof, $otherFamily)->assertNotFound();
        $this->assertEquals($beforeStep, $step->fresh()->getAttributes());
        $this->assertEquals($stock, $this->stockSnapshot());
        $this->assertEquals($notice, $entry->inboundNotice()->firstOrFail()->getAttributes());
        Queue::assertNothingPushed();
    }

    public function test_mobile_release_preserves_a_web_lease_and_an_already_started_web_step(): void
    {
        config(['mobile.receipt_check_release' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-PASO-WEB-60');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $step = $task->steps()->sole();
        $headers = $this->headers($operator);
        $path = self::API.'/tasks/'.$task->id;
        $action = $path.'/release-receipt-check';
        $contextPath = $path.'/receipt-check-release-context';
        $commands = app(TaskCommands::class);
        $family = hash('sha256', 'web-release-control');
        $webAssignment = (string) Str::uuid();
        $commands->acquire($operator, $task->id, ['version' => 1, 'operation_key' => $webAssignment], $family);
        $mobileKey = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $mobileKey];
        $this->getJson($contextPath, $headers)->assertConflict();
        $this->postJson($action, ['assignmentId' => $webAssignment, 'version' => 2, 'reason' => 'Otro canal.'], $write)->assertConflict();
        $this->assertSame($webAssignment, $task->refresh()->assignment_id);

        $webCommand = static fn (string $command, int $version, array $data = [], ?string $key = null): array => $commands->execute(
            $operator, $task->id, ['action' => $command, 'version' => $version, 'operation_key' => $key ?? (string) Str::uuid(),
                'assignment_id' => $webAssignment] + $data, $family,
        );
        $webCommand('start', 2);
        $webCommand('start_step', 3, ['step_id' => $step->id]);
        $webRelease = (string) Str::uuid();
        $webCommand('release', 4, ['reason' => 'El paso iniciado se conserva en WMS.'], $webRelease);
        $this->getJson($path.'/receipt-check-release-operations/'.$webRelease, $headers)->assertNotFound();
        $this->assertSame('in_progress', $step->refresh()->status);
        $before = $step->getAttributes();
        $mobileAssignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 5], $headers + ['Idempotency-Key' => $mobileAssignment])->assertOk();
        $this->getJson($contextPath, $headers)->assertConflict();
        $this->postJson($action, ['assignmentId' => $mobileAssignment, 'version' => 6, 'reason' => 'Paso iniciado.'], $write)->assertConflict();
        $this->getJson($path.'/receipt-check-release-operations/'.$mobileKey, $headers)->assertNotFound();
        $this->assertEquals($before, $step->fresh()->getAttributes());
        $this->assertSame($mobileAssignment, $task->refresh()->assignment_id);
        $this->assertSame(1, $task->events()->where('action', 'release')->count());
        $this->assertDatabaseMissing('audit_logs', ['event' => 'operational_task_release', 'source' => 'mobile']);
        config(['mobile.receipt_check_release' => false]);
        $this->getJson($contextPath, $headers)->assertNotFound();
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'tasks.receipt-check.release']);
    }

    public function test_a_failed_mobile_release_audit_rolls_back_the_event_version_and_live_assignment(): void
    {
        config(['mobile.receipt_check_release' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-ROLLBACK-60');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $headers = $this->headers($operator);
        $path = self::API.'/tasks/'.$task->id;
        $assignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $assignment])->assertOk();
        $before = $task->fresh()->getAttributes();
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $input = ['assignmentId' => $assignment, 'version' => 2, 'reason' => 'Prueba de reversión.'];
        $proof = $path.'/receipt-check-release-operations/'.$key;
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array('operational_task_release', $query->bindings, true)) {
                throw new RuntimeException('fixture: falló la auditoría de liberación');
            }
        });

        $this->postJson($path.'/release-receipt-check', $input, $write)->assertInternalServerError();
        $this->assertEquals($before, $task->fresh()->getAttributes());
        $this->assertSame(['create', 'acquire'], $task->events()->orderBy('id')->pluck('action')->all());
        $this->getJson($proof, $headers)->assertNotFound();
        $fail = false;
        $receipt = $this->postJson($path.'/release-receipt-check', $input, $write)->assertOk()->assertJsonPath('version', 3)->json();
        $this->getJson($proof, $headers)->assertOk()->assertExactJson($receipt);
        $this->assertSame(1, $task->events()->where('action', 'release')->count());
    }

    public function test_a_pending_documentary_incident_starts_and_reports_once_and_is_recoverable_after_web_resolution(): void
    {
        config(['mobile.receipt_check_incident' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $peer = $this->actor(Role::ALMACEN, $client, $warehouse);
        [$outside, $outsideWarehouse] = $this->pair();
        $foreign = $this->actor(Role::ALMACEN, $outside, $outsideWarehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-INCIDENCIA-64');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $step = $task->steps()->sole();
        $path = self::API.'/tasks/'.$task->id;
        $headers = $this->headers($operator);
        $newFamily = $this->headers($operator);
        $peerHeaders = $this->headers($peer);
        $foreignHeaders = $this->headers($foreign);
        $contextPath = $path.'/receipt-check-incident-context';
        $action = $path.'/report-receipt-check-incident';
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonFragment(['key' => 'tasks.receipt-check.incident'])
            ->assertJsonMissing(['key' => 'tasks.receipt-check.complete'])->assertJsonMissing(['key' => 'tasks.receipt-check.release']);
        $this->getJson(self::API.'/me', $this->headers($admin))->assertOk()->assertJsonMissing(['key' => 'tasks.receipt-check.incident']);
        $this->getJson($contextPath, $headers)->assertNotFound();
        $assignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $assignment])->assertOk()
            ->assertJsonPath('assignment.id', $assignment)->assertJsonPath('version', 2);
        $context = $this->getJson($contextPath, $headers)->assertOk()->assertJsonPath('assignmentId', $assignment)
            ->assertJsonPath('stepId', (string) $step->id)->assertJsonPath('taskStatus', 'pending')->assertJsonPath('stepStatus', 'pending')
            ->assertJsonPath('receiptReference', 'ENT-INCIDENCIA-64')->assertJsonPath('version', 2)->json();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $context['precondition']);

        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $proof = $path.'/receipt-check-incident-operations/'.$key;
        $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']))
            + ['reason' => 'No se localiza el albarán en la documentación entregada.'];
        foreach ([$peerHeaders, $foreignHeaders] as $stranger) {
            $this->getJson($contextPath, $stranger)->assertNotFound();
            $this->postJson($action, $input, $stranger + ['Idempotency-Key' => $key])->assertNotFound();
        }
        $this->getJson($contextPath, $newFamily)->assertConflict();
        $this->postJson($action, $input, $newFamily + ['Idempotency-Key' => $key])->assertConflict();
        $this->postJson($action, ['reason' => str_repeat('a', 1001)] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['reason' => ' '] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['version' => 1] + $input, $write)->assertConflict();
        $entry->forceFill(['receipt_number' => 'ENT-INCIDENCIA-64-A'])->save();
        $this->postJson($action, $input, $write)->assertConflict();
        $input['precondition'] = $this->getJson($contextPath, $headers)->assertOk()->json('precondition');
        $this->getJson($proof, $headers)->assertNotFound();
        $this->assertSame(['create', 'acquire'], $task->events()->orderBy('id')->pluck('action')->all());
        $stock = $this->stockSnapshot();
        $beforeStep = $step->getAttributes();
        $notice = $entry->inboundNotice()->firstOrFail()->getAttributes();

        $receipt = $this->postJson($action, $input, $write)->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)
            ->assertJsonPath('taskId', (string) $task->id)->assertJsonPath('stepId', (string) $step->id)
            ->assertJsonPath('receiptId', 'entrada-'.$entry->id)->assertJsonPath('clientId', (string) $client->id)
            ->assertJsonPath('warehouseId', (string) $warehouse->id)->assertJsonPath('previousTaskStatus', 'pending')
            ->assertJsonPath('taskStatus', 'incident')->assertJsonPath('stepStatus', 'pending')->assertJsonPath('version', 4)
            ->assertJsonMissingPath('reason')->assertJsonMissingPath('assignmentId')->json();
        $this->assertSame(['create', 'acquire', 'start', 'incident'], $task->events()->orderBy('id')->pluck('action')->all());
        $incident = $task->events()->where('action', 'incident')->sole();
        $start = $task->events()->where('action', 'start')->sole();
        $this->assertSame('in_progress', $incident->previous_status);
        $this->assertSame($input['reason'], $incident->reason);
        $this->assertSame($start->operation_key, $incident->result['documentary_incident']['start_key']);
        $this->assertSame($incident->created_at->utc()->toIso8601ZuluString(), $receipt['recordedAt']);
        $this->assertSame($assignment, $task->refresh()->assignment_id);
        $this->assertSame($operator->id, $task->assignee_id);
        $this->assertNull($task->closed_at);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'operational_task_incident', 'source' => 'mobile', 'correlation_id' => $key, 'user_id' => $operator->id,
        ]);
        $this->postJson($action, $input, $write)->assertOk()->assertExactJson($receipt);
        $this->postJson($action, ['reason' => 'Otra intención.'] + $input, $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($action, ['precondition' => str_repeat('a', 64)] + $input, $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($action, $input, $newFamily + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($proof, $peerHeaders)->assertNotFound();
        $this->getJson($proof, $foreignHeaders)->assertNotFound();
        $this->getJson($proof, $this->headers($admin))->assertForbidden();

        app(TaskCommands::class)->execute($admin, $task->id, [
            'action' => 'resolve', 'version' => 4, 'operation_key' => (string) Str::uuid(), 'reason' => 'Documento localizado en el circuito Web.',
        ]);
        $this->assertSame('paused', $task->refresh()->status);
        $this->getJson($proof, $newFamily)->assertOk()->assertExactJson($receipt);
        $this->postJson($action, $input, $write)->assertOk()->assertExactJson($receipt);
        OperationalTaskScope::query()->where('user_id', $operator->id)->update(['enabled' => false]);
        $this->getJson($proof, $newFamily)->assertNotFound();
        $this->assertEquals($beforeStep, $step->fresh()->getAttributes());
        $this->assertEquals($stock, $this->stockSnapshot());
        $this->assertEquals($notice, $entry->inboundNotice()->firstOrFail()->getAttributes());
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNothingPushed();
    }

    public function test_mobile_can_report_from_running_or_paused_only_after_own_take_and_preserves_a_started_web_step(): void
    {
        config(['mobile.receipt_check_incident' => true, 'operational_tasks.assignment_ttl_seconds' => 30]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $commands = app(TaskCommands::class);
        $headers = $this->headers($operator);

        foreach (['in_progress', 'paused', 'started_step'] as $branch) {
            $entry = $this->entry($client, $warehouse, $admin, 'ENT-INCIDENCIA-WEB-'.$branch);
            $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
            $step = $task->steps()->sole();
            $path = self::API.'/tasks/'.$task->id;
            $context = $path.'/receipt-check-incident-context';
            $webFamily = hash('sha256', 'web-incident-control');
            $webAssignment = (string) Str::uuid();
            $commands->acquire($operator, $task->id, ['version' => 1, 'operation_key' => $webAssignment], $webFamily);
            $webCommand = static fn (string $command, int $version, array $data = []): array => $commands->execute(
                $operator, $task->id, ['action' => $command, 'version' => $version, 'operation_key' => (string) Str::uuid(),
                    'assignment_id' => $webAssignment] + $data, $webFamily,
            );
            $webCommand('start', 2);
            if ($branch === 'paused') {
                $webCommand('pause', 3, ['reason' => 'Pausa de cotejo en Web.']);
            }
            if ($branch === 'started_step') {
                $webCommand('start_step', 3, ['step_id' => $step->id]);
            }
            $this->getJson($context, $headers)->assertConflict();
            $webVersion = $task->fresh()->version;
            $take = (string) Str::uuid();
            $this->postJson($path.'/assignment', ['version' => $webVersion], $headers + ['Idempotency-Key' => $take])->assertConflict();
            $this->travel(31)->seconds();
            $this->postJson($path.'/assignment', ['version' => $webVersion], $headers + ['Idempotency-Key' => $take])->assertOk();
            $key = (string) Str::uuid();
            $action = $path.'/report-receipt-check-incident';
            $write = $headers + ['Idempotency-Key' => $key];
            $beforeStep = $step->fresh()->getAttributes();
            $input = ['assignmentId' => $take, 'version' => $webVersion + 1, 'stepId' => (string) $step->id,
                'reason' => 'Comprobación de incidencia tras recuperar la toma.'];

            if ($branch === 'started_step') {
                $this->getJson($context, $headers)->assertConflict();
                $this->postJson($action, $input + ['precondition' => str_repeat('a', 64)], $write)->assertConflict();
                $this->assertSame(0, $task->events()->where('action', 'incident')->count());
            } else {
                $precondition = $this->getJson($context, $headers)->assertOk()->assertJsonPath('taskStatus', $branch)->json('precondition');
                $this->postJson($action, $input + ['precondition' => $precondition], $write)->assertOk()
                    ->assertJsonPath('previousTaskStatus', $branch)->assertJsonPath('taskStatus', 'incident')->assertJsonPath('version', $webVersion + 2);
                $this->assertSame(1, $task->events()->where('action', 'start')->count());
                $incident = $task->events()->where('action', 'incident')->sole();
                $this->assertNull($incident->result['documentary_incident']['start_key']);
            }
            $this->assertEquals($beforeStep, $step->fresh()->getAttributes());
            $this->assertSame($take, $task->fresh()->assignment_id);
        }
        $this->assertDatabaseCount('inventory_movements', 0);
        Queue::assertNothingPushed();
    }

    public function test_incident_audit_failure_rolls_back_the_previous_start_and_same_key_can_retry(): void
    {
        config(['mobile.receipt_check_incident' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-INCIDENCIA-ROLLBACK-64');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $headers = $this->headers($operator);
        $assignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $assignment])->assertOk();
        $context = $this->getJson($path.'/receipt-check-incident-context', $headers)->assertOk()->json();
        $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']))
            + ['reason' => 'Prueba de reversión de la incidencia.'];
        $key = (string) Str::uuid();
        $write = $headers + ['Idempotency-Key' => $key];
        $proof = $path.'/receipt-check-incident-operations/'.$key;
        $before = $task->fresh()->getAttributes();
        $stock = $this->stockSnapshot();
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array('operational_task_incident', $query->bindings, true)) {
                throw new RuntimeException('fixture: falló la auditoría de la incidencia');
            }
        });

        $this->postJson($path.'/report-receipt-check-incident', $input, $write)->assertInternalServerError();
        $this->assertSame(['create', 'acquire'], $task->events()->orderBy('id')->pluck('action')->all());
        $this->assertEquals($before, $task->fresh()->getAttributes());
        $this->assertDatabaseMissing('audit_logs', ['event' => 'operational_task_start', 'source' => 'mobile']);
        $this->getJson($proof, $headers)->assertNotFound();
        $fail = false;
        $receipt = $this->postJson($path.'/report-receipt-check-incident', $input, $write)->assertOk()->assertJsonPath('version', 4)->json();
        $this->getJson($proof, $headers)->assertOk()->assertExactJson($receipt);
        $this->assertEquals($stock, $this->stockSnapshot());
        $this->assertSame('pending', $task->steps()->sole()->status);
        config(['mobile.receipt_check_incident' => false]);
        $this->getJson($proof, $headers)->assertNotFound();
    }

    public function test_administration_resolves_the_documentary_incident_once_without_extending_or_changing_custody(): void
    {
        config(['mobile.receipt_check_incident_resolution' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        [, , $foreignAdmin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $peer = $this->actor(Role::ADMINISTRACION, $client, $warehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-RESOLUCION-65');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $contextPath = $path.'/receipt-check-incident-resolution-context';
        $action = $path.'/resolve-receipt-check-incident';
        $adminHeaders = $this->headers($admin);
        $newSession = $this->headers($admin);
        $operatorHeaders = $this->headers($operator);
        $peerHeaders = $this->headers($peer);
        $foreignHeaders = $this->headers($foreignAdmin);
        $incident = $this->reportDocumentaryIncident($task, $operatorHeaders, take: true);
        config(['mobile.receipt_check_incident' => false]);

        $capability = collect($this->getJson(self::API.'/me', $adminHeaders)->assertOk()->json('capabilities'))
            ->firstWhere('key', 'tasks.receipt-check.incident.resolve');
        $this->assertSame([(string) $client->id], array_column($capability['scopes'], 'clientId'));
        $this->assertSame([(string) $warehouse->id], array_column($capability['scopes'], 'warehouseId'));
        $this->getJson(self::API.'/me', $operatorHeaders)->assertOk()
            ->assertJsonMissing(['key' => 'tasks.receipt-check.incident.resolve']);
        $this->getJson($contextPath, $operatorHeaders)->assertForbidden();
        $this->getJson($contextPath, $foreignHeaders)->assertNotFound();
        $this->getJson($contextPath)->assertUnauthorized();
        $this->getJson($contextPath.'?warehouseId='.$warehouse->id, $adminHeaders)->assertUnprocessable();
        $context = $this->getJson($contextPath, $adminHeaders)->assertOk()
            ->assertJsonPath('version', 4)->assertJsonPath('taskStatus', 'incident')->assertJsonPath('stepStatus', 'pending')
            ->assertJsonPath('incidentRecordedAt', $incident['recordedAt'])->assertJsonPath('receiptReference', $entry->receipt_number)
            ->assertJsonMissingPath('reason')->assertJsonMissingPath('assignmentId')->json();

        $key = (string) Str::uuid();
        $proof = $path.'/receipt-check-incident-resolution-operations/'.$key;
        $write = $adminHeaders + ['Idempotency-Key' => $key];
        $input = ['version' => $context['version'], 'precondition' => $context['precondition'], 'reason' => 'Albarán original cotejado por Administración.'];
        $this->postJson($action, $input, $foreignHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($action, $input, $operatorHeaders + ['Idempotency-Key' => $key])->assertForbidden();
        $this->postJson($action, ['reason' => ' '] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['reason' => str_repeat('á', 1001)] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['version' => '4'] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['assignmentId' => (string) Str::uuid()] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['version' => 3] + $input, $write)->assertConflict();
        $this->postJson($action, ['precondition' => str_repeat('b', 64)] + $input, $write)->assertConflict();
        $this->getJson($proof, $newSession)->assertNotFound();
        $this->assertSame(['create', 'acquire', 'start', 'incident'], $task->events()->orderBy('id')->pluck('action')->all());

        $before = $task->fresh()->only(['assignee_id', 'assignment_id', 'assignment_session_hash', 'assignment_expires_at', 'started_at', 'closed_at']);
        $beforeStep = $task->steps()->sole()->getAttributes();
        $beforeReceipt = $entry->fresh()->getAttributes();
        $beforeNotice = $entry->inboundNotice()->sole()->getAttributes();
        $stock = $this->stockSnapshot();
        $this->travel(10)->seconds();
        $receipt = $this->postJson($action, $input, $write)->assertOk()
            ->assertJsonPath('previousTaskStatus', 'incident')->assertJsonPath('taskStatus', 'paused')
            ->assertJsonPath('stepStatus', 'pending')->assertJsonPath('version', 5)
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)
            ->assertJsonPath('taskId', (string) $task->id)->assertJsonPath('receiptId', 'entrada-'.$entry->id)
            ->assertJsonMissingPath('reason')->assertJsonMissingPath('assignmentId')->json();
        $event = $task->events()->where('action', 'resolve')->sole();
        $this->assertSame($input['reason'], $event->reason);
        $this->assertSame($incident['operationKey'], $event->result['documentary_resolution']['incident_key']);
        $this->assertSame($event->created_at->utc()->toIso8601ZuluString(), $receipt['recordedAt']);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'operational_task_resolve', 'source' => 'mobile', 'correlation_id' => $key,
            'user_id' => $admin->id, 'client_id' => $client->id, 'auditable_id' => $task->id,
        ]);
        $this->assertEquals($before, $task->fresh()->only(array_keys($before)));
        $this->assertSame($beforeStep, $task->steps()->sole()->getAttributes());
        $this->assertSame($beforeReceipt, $entry->fresh()->getAttributes());
        $this->assertSame($beforeNotice, $entry->inboundNotice()->sole()->getAttributes());
        $this->assertEquals($stock, $this->stockSnapshot());
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNothingPushed();

        $this->getJson($proof, $newSession)->assertOk()->assertExactJson($receipt);
        $this->getJson($proof, $peerHeaders)->assertNotFound();
        $this->getJson($proof, $foreignHeaders)->assertNotFound();
        $this->getJson($proof, $operatorHeaders)->assertForbidden();
        $this->getJson($contextPath, $adminHeaders)->assertConflict();
        $this->postJson($action, $input, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($action, ['reason' => 'Motivo distinto'] + $input, $write)->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($action, ['precondition' => str_repeat('a', 64)] + $input, $write)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($action, $input, $peerHeaders + ['Idempotency-Key' => $key])->assertNotFound();
        $this->assertSame(1, $task->events()->where('action', 'resolve')->count());

        config(['mobile.receipt_check_incident' => true]);
        $this->reportDocumentaryIncident($task, $operatorHeaders, take: false);
        $this->getJson($contextPath, $adminHeaders)->assertOk()->assertJsonPath('version', 6);
        $this->getJson($proof, $newSession)->assertOk()->assertExactJson($receipt);
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($proof, $newSession)->assertNotFound();
    }

    public function test_mobile_resolution_requires_the_current_mobile_incident_and_respects_the_web_winner(): void
    {
        config(['mobile.receipt_check_incident_resolution' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        [, , $foreignAdmin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-INCIDENCIA-WEB-65');
        $web = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $route = self::API.'/tasks/'.$web->id.'/receipt-check-incident-resolution-context';
        $mobileAdmin = $this->headers($admin);
        $webFamily = hash('sha256', 'web sintetica');
        $commands = app(TaskCommands::class);
        $assignment = (string) Str::uuid();
        $commands->acquire($operator, $web->id, ['version' => 1, 'operation_key' => $assignment], $webFamily);
        foreach (['start' => 2, 'incident' => 3] as $action => $version) {
            $commands->execute($operator, $web->id, [
                'action' => $action, 'version' => $version, 'operation_key' => (string) Str::uuid(),
                'assignment_id' => $assignment, 'reason' => 'Incidencia Web sintética.',
            ], $webFamily);
        }
        $this->getJson($route, $mobileAdmin)->assertConflict();

        $entry = $this->entry($client, $warehouse, $admin, 'ENT-CARRERA-WEB-65');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $operatorHeaders = $this->headers($operator);
        $this->reportDocumentaryIncident($task, $operatorHeaders, take: true);
        $context = $this->getJson($path.'/receipt-check-incident-resolution-context', $mobileAdmin)->assertOk()->json();
        $webKey = (string) Str::uuid();
        $payload = ['action' => 'resolve', 'version' => 4, 'operation_key' => $webKey, 'reason' => 'Resuelta mediante supervisión Web.'];
        $this->actingAs($foreignAdmin)->postJson(route('operational-tasks.execute', $task), $payload)->assertNotFound();
        $this->actingAs($operator)->postJson(route('operational-tasks.execute', $task), $payload)->assertForbidden();
        $this->actingAs($admin)->postJson(route('operational-tasks.execute', $task), $payload)
            ->assertOk()->assertJsonPath('status', 'paused');
        $this->postJson($path.'/resolve-receipt-check-incident', [
            'version' => $context['version'], 'precondition' => $context['precondition'], 'reason' => 'Revisión Mobile posterior.',
        ], $mobileAdmin + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($path.'/receipt-check-incident-resolution-operations/'.$webKey, $mobileAdmin)->assertNotFound();
        $this->assertSame(1, $task->events()->where('action', 'resolve')->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'operational_task_resolve', 'source' => 'web', 'correlation_id' => $webKey]);

        $this->travel(301)->seconds();
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $newWebTake = (string) Str::uuid();
        $this->actingAs($operator)->postJson(route('operational-tasks.acquire', $task), [
            'version' => 5, 'operation_key' => $newWebTake,
        ])->assertOk()->assertJsonPath('version', 6);
        $this->postJson(route('operational-tasks.execute', $task), [
            'action' => 'incident', 'version' => 6, 'operation_key' => (string) Str::uuid(),
            'assignment_id' => $newWebTake, 'reason' => 'Incidencia Web posterior a la incidencia Mobile.',
        ])->assertOk()->assertJsonPath('status', 'incident')->assertJsonPath('version', 7);
        $this->getJson($path.'/receipt-check-incident-resolution-context', $mobileAdmin)->assertConflict();
    }

    public function test_documentary_resolution_uses_the_current_version_and_rolls_back_if_its_audit_fails(): void
    {
        config(['mobile.receipt_check_incident_resolution' => true, 'operational_tasks.assignment_ttl_seconds' => 30]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $task = $this->documentaryTask($this->entry($client, $warehouse, $admin, 'ENT-RESOLUCION-CADUCA-65'), $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $adminHeaders = $this->headers($admin);
        $operatorHeaders = $this->headers($operator);
        $this->reportDocumentaryIncident($task, $operatorHeaders, take: true);
        $contextPath = $path.'/receipt-check-incident-resolution-context';
        $action = $path.'/resolve-receipt-check-incident';
        $old = $this->getJson($contextPath, $adminHeaders)->assertOk()->json();
        $this->travel(31)->seconds();
        $this->postJson($path.'/assignment', ['version' => 4], $this->headers($operator) + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('version', 5);
        $key = (string) Str::uuid();
        $write = $adminHeaders + ['Idempotency-Key' => $key];
        $proof = $path.'/receipt-check-incident-resolution-operations/'.$key;
        $input = ['version' => $old['version'], 'precondition' => $old['precondition'], 'reason' => 'Resolución de control sintético.'];
        $this->postJson($action, $input, $write)->assertConflict();
        $current = $this->getJson($contextPath, $adminHeaders)->assertOk()->assertJsonPath('version', 5)->json();
        $input['version'] = $current['version'];
        $input['precondition'] = $current['precondition'];
        $before = $task->fresh()->getAttributes();
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array('operational_task_resolve', $query->bindings, true)) {
                throw new RuntimeException('fixture: falló la auditoría de la resolución');
            }
        });
        $this->postJson($action, $input, $write)->assertInternalServerError();
        $this->assertSame($before, $task->fresh()->getAttributes());
        $this->assertSame(0, $task->events()->where('action', 'resolve')->count());
        $this->getJson($proof, $adminHeaders)->assertNotFound();
        $fail = false;
        $receipt = $this->postJson($action, $input, $write)->assertOk()->assertJsonPath('version', 6)->json();
        $this->getJson($proof, $this->headers($admin))->assertOk()->assertExactJson($receipt);
    }

    public function test_operator_resumes_the_supervisor_resolved_documentary_check_and_can_finish_after_recovering_the_receipt(): void
    {
        config(['mobile.receipt_check_resume' => true, 'mobile.receipt_check_completion' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $peer = $this->actor(Role::ALMACEN, $client, $warehouse);
        [$otherClient, $otherWarehouse] = $this->pair();
        $outsider = $this->actor(Role::ALMACEN, $otherClient, $otherWarehouse);
        $reader = $this->headers($operator);
        $otherFamily = $this->headers($operator);
        $peerHeaders = $this->headers($peer);
        $outsiderHeaders = $this->headers($outsider);
        $adminHeaders = $this->headers($admin);
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-REANUDAR-66');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $step = $task->steps()->sole();
        $path = self::API.'/tasks/'.$task->id;
        $contextPath = $path.'/receipt-check-resume-context';
        $action = $path.'/resume-receipt-check';
        $key = (string) Str::uuid();
        $operation = $path.'/receipt-check-resume-operations/'.$key;
        $write = $reader + ['Idempotency-Key' => $key];

        $this->getJson(self::API.'/me', $reader)->assertOk()->assertJsonFragment(['key' => 'tasks.receipt-check.resume']);
        $this->getJson(self::API.'/me', $adminHeaders)->assertOk()->assertJsonMissing(['key' => 'tasks.receipt-check.resume']);
        $this->getJson($operation, $reader)->assertNotFound();
        $this->getJson($contextPath, $reader)->assertNotFound();
        $this->reportDocumentaryIncident($task, $reader, true);
        $assignment = $task->fresh()->assignment_id;
        $this->getJson($contextPath, $reader)->assertConflict();
        $resolution = $this->resolveDocumentaryIncident($path, $adminHeaders);
        config(['mobile.receipt_check_incident' => false, 'mobile.receipt_check_incident_resolution' => false]);

        $context = $this->getJson($contextPath, $reader)->assertOk()
            ->assertJsonPath('version', 5)->assertJsonPath('taskStatus', 'paused')->assertJsonPath('stepStatus', 'pending')
            ->assertJsonPath('assignmentId', $assignment)->assertJsonPath('receiptReference', 'ENT-REANUDAR-66')->json();
        $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']));
        foreach ([$peerHeaders, $outsiderHeaders] as $stranger) {
            $this->getJson($contextPath, $stranger)->assertNotFound();
            $this->postJson($action, $input, $stranger + ['Idempotency-Key' => $key])->assertNotFound();
        }
        $this->getJson($contextPath, $adminHeaders)->assertForbidden();
        $this->getJson($contextPath, $otherFamily)->assertConflict();
        $this->postJson($action, $input, $otherFamily + ['Idempotency-Key' => $key])->assertConflict();
        $this->postJson($action, ['version' => '5'] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['version' => 4] + $input, $write)->assertConflict();
        $this->postJson($action, ['stepId' => (string) ($step->id + 1)] + $input, $write)->assertConflict();
        $this->postJson($action, ['reason' => 'No se pide motivo para reanudar.'] + $input, $write)->assertUnprocessable();
        $this->postJson($action, ['precondition' => str_repeat('a', 64)] + $input, $write)->assertConflict();
        $this->getJson($path.'/receipt-check-context', $reader)->assertConflict();
        $stock = $this->stockSnapshot();
        $notice = $entry->inboundNotice()->firstOrFail()->getAttributes();
        $beforeStep = $step->getAttributes();

        $receipt = $this->postJson($action, $input, $write)->assertOk()->assertJsonPath('version', 6)
            ->assertJsonPath('previousTaskStatus', 'paused')->assertJsonPath('taskStatus', 'in_progress')->assertJsonPath('stepStatus', 'pending')
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->assertJsonPath('receiptId', 'entrada-'.$entry->id)
            ->assertJsonMissingPath('reason')->assertJsonMissingPath('resolutionKey')->assertJsonMissingPath('assignmentId')->json();
        $this->assertSame(['create', 'acquire', 'start', 'incident', 'resolve', 'resume'], $task->events()->orderBy('id')->pluck('action')->all());
        $resume = $task->events()->where('action', 'resume')->sole();
        $this->assertSame($resolution, $resume->result['documentary_resume']['resolution_key']);
        $this->assertNull($resume->operational_task_step_id);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'operational_task_resume', 'source' => 'mobile', 'correlation_id' => $key, 'user_id' => $operator->id,
        ]);
        $this->assertSame($assignment, $task->fresh()->assignment_id);
        $this->assertNull($task->fresh()->closed_at);
        $this->assertEquals($beforeStep, $step->fresh()->getAttributes());
        $this->assertEquals($stock, $this->stockSnapshot());
        $this->assertEquals($notice, $entry->inboundNotice()->firstOrFail()->getAttributes());
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNothingPushed();

        $this->postJson($action, $input, $write)->assertOk()->assertExactJson($receipt);
        $this->postJson($action, $input, $reader + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($action, ['version' => 6] + $input, $write)->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($operation, $otherFamily)->assertOk()->assertExactJson($receipt);
        $this->getJson($operation, $peerHeaders)->assertNotFound();
        $this->getJson($operation, $outsiderHeaders)->assertNotFound();

        $completion = $this->getJson($path.'/receipt-check-context', $reader)->assertOk()->assertJsonPath('version', 6)->json();
        $this->postJson($path.'/complete-receipt-check', array_intersect_key($completion, array_flip([
            'assignmentId', 'version', 'stepId', 'precondition',
        ])), $reader + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJsonPath('taskStatus', 'closed');
        $this->getJson($operation, $otherFamily)->assertOk()->assertExactJson($receipt);
        $this->assertEquals($stock, $this->stockSnapshot());
        OperationalTaskScope::query()->where('user_id', $operator->id)->update(['enabled' => false]);
        $this->getJson($operation, $otherFamily)->assertNotFound();
    }

    public function test_expired_take_needs_canonical_reacquisition_and_later_web_pause_cannot_be_resumed_by_mobile(): void
    {
        config(['mobile.receipt_check_resume' => true, 'operational_tasks.assignment_ttl_seconds' => 30]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $reader = $this->headers($operator);
        $newFamily = $this->headers($operator);
        $adminHeaders = $this->headers($admin);
        $task = $this->documentaryTask($this->entry($client, $warehouse, $admin, 'ENT-REANUDAR-RELEVO'), $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $contextPath = $path.'/receipt-check-resume-context';
        $action = $path.'/resume-receipt-check';
        $this->reportDocumentaryIncident($task, $reader, true);
        $this->resolveDocumentaryIncident($path, $adminHeaders);
        $context = $this->getJson($contextPath, $reader)->assertOk()->json();
        $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']));
        $this->travel(31)->seconds();
        $this->getJson($contextPath, $reader)->assertConflict();
        $this->postJson($action, $input, $reader + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();

        $commands = app(TaskCommands::class);
        $webFamily = hash('sha256', 'web-resume-control');
        $webAssignment = (string) Str::uuid();
        $commands->acquire($operator, $task->id, ['version' => 5, 'operation_key' => $webAssignment], $webFamily);
        $this->getJson($contextPath, $newFamily)->assertConflict();
        $newAssignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 6], $newFamily + ['Idempotency-Key' => $newAssignment])->assertConflict();
        $this->travel(31)->seconds();
        $this->postJson($path.'/assignment', ['version' => 6], $newFamily + ['Idempotency-Key' => $newAssignment])->assertOk();

        $key = (string) Str::uuid();
        $this->postJson($action, $input, $newFamily + ['Idempotency-Key' => $key])->assertConflict();
        $context = $this->getJson($contextPath, $newFamily)->assertOk()->assertJsonPath('assignmentId', $newAssignment)
            ->assertJsonPath('version', 7)->json();
        $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']));
        $this->postJson($action, $input, $newFamily + ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('version', 8);
        $this->travel(31)->seconds();
        $laterWebAssignment = (string) Str::uuid();
        $commands->acquire($operator, $task->id, ['version' => 8, 'operation_key' => $laterWebAssignment], $webFamily);
        $commands->execute($operator, $task->id, [
            'action' => 'pause', 'version' => 9, 'operation_key' => (string) Str::uuid(), 'assignment_id' => $laterWebAssignment,
            'reason' => 'Pausa operativa Web posterior a la reanudación.',
        ], $webFamily);
        $this->travel(31)->seconds();
        $this->postJson($path.'/assignment', ['version' => 10], $newFamily + ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->getJson($contextPath, $newFamily)->assertConflict();
        $this->getJson($path.'/receipt-check-resume-operations/'.$key, $reader)->assertOk()->assertJsonPath('version', 8);
    }

    public function test_resume_rejects_a_web_resolution_and_a_failed_mobile_resume_audit_rolls_back(): void
    {
        config(['mobile.receipt_check_resume' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $reader = $this->headers($operator);
        $adminHeaders = $this->headers($admin);
        foreach (['web', 'mobile'] as $source) {
            $task = $this->documentaryTask($this->entry($client, $warehouse, $admin, 'ENT-REANUDAR-'.$source), $client, $warehouse, $admin);
            $path = self::API.'/tasks/'.$task->id;
            $contextPath = $path.'/receipt-check-resume-context';
            $action = $path.'/resume-receipt-check';
            $this->reportDocumentaryIncident($task, $reader, true);
            $assignment = $task->fresh()->assignment_id;
            if ($source === 'web') {
                app(TaskCommands::class)->execute($admin, $task->id, [
                    'action' => 'resolve', 'version' => 4, 'operation_key' => (string) Str::uuid(), 'reason' => 'Resolución del circuito Web.',
                ]);
                $this->getJson($contextPath, $reader)->assertConflict();
                $this->postJson($action, [
                    'assignmentId' => $assignment, 'version' => 5, 'stepId' => (string) $task->steps()->sole()->id,
                    'precondition' => str_repeat('a', 64),
                ], $reader + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
                $this->assertSame(0, $task->events()->where('action', 'resume')->count());

                continue;
            }

            $this->resolveDocumentaryIncident($path, $adminHeaders);
            $context = $this->getJson($contextPath, $reader)->assertOk()->json();
            $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']));
            $key = (string) Str::uuid();
            $write = $reader + ['Idempotency-Key' => $key];
            $fail = true;
            DB::listen(static function (QueryExecuted $query) use (&$fail, $key): void {
                if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"') && in_array($key, $query->bindings, true)) {
                    throw new RuntimeException('Auditoría sintética de reanudación bloqueada.');
                }
            });
            $this->postJson($action, $input, $write)->assertServerError();
            $fail = false;
            $this->getJson($path.'/receipt-check-resume-operations/'.$key, $reader)->assertNotFound();
            $this->assertSame(5, $task->fresh()->version);
            $this->assertSame('paused', $task->fresh()->status);
            $this->assertSame($assignment, $task->fresh()->assignment_id);
            $this->postJson($action, $input, $write)->assertOk()->assertJsonPath('version', 6);
        }
    }

    public function test_documentary_history_pages_the_real_lifecycle_for_the_current_operator_and_scoped_administration(): void
    {
        config([
            'mobile.receipt_check_history' => true, 'mobile.receipt_check_resume' => true,
            'mobile.receipt_check_completion' => true, 'operational_tasks.assignment_ttl_seconds' => 30,
        ]);
        $this->freezeTime();
        [$client, $warehouse, $admin] = $this->pair();
        [, , $foreignAdmin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $colleague = $this->actor(Role::ALMACEN, $client, $warehouse);
        $portal = $this->actor(Role::CLIENTE, $client, $warehouse);
        $portal->update(['client_id' => $client->id]);
        $executive = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        $entry = $this->entry($client, $warehouse, $admin, 'ENT-HISTORIAL-69');
        $task = $this->documentaryTask($entry, $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $history = $path.'/receipt-check-history';
        $adminHeaders = $this->headers($admin);
        $operatorHeaders = $this->headers($operator);
        $nextSession = $this->headers($operator);
        $colleagueHeaders = $this->headers($colleague);
        $foreignHeaders = $this->headers($foreignAdmin);
        foreach ([$adminHeaders, $operatorHeaders] as $headers) {
            $cap = collect($this->getJson(self::API.'/me', $headers)->assertOk()->json('capabilities'))
                ->firstWhere('key', 'tasks.receipt-check.history.read');
            $this->assertSame([(string) $client->id], array_column($cap['scopes'], 'clientId'));
            $this->assertSame([(string) $warehouse->id], array_column($cap['scopes'], 'warehouseId'));
        }
        foreach ([$this->headers($portal), $this->headers($executive)] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'tasks.receipt-check.history.read']);
            $this->getJson($history, $headers)->assertForbidden();
        }
        $this->getJson($history)->assertUnauthorized();
        $this->getJson($history, $foreignHeaders)->assertNotFound();
        $this->getJson($history, $operatorHeaders)->assertNotFound();
        $this->getJson($history, $adminHeaders)->assertOk()->assertJsonPath('items.0.event', 'create');

        $this->reportDocumentaryIncident($task, $operatorHeaders, take: true);
        $this->resolveDocumentaryIncident($path, $adminHeaders);
        $pausedHistory = $this->getJson($history, $operatorHeaders)->assertOk()->assertJsonPath('items.4.event', 'resolve')->json();
        $this->getJson($history, $colleagueHeaders)->assertNotFound();

        $this->travel(31)->seconds();
        $this->assertFalse($task->fresh()->hasActiveAssignment());
        $this->getJson($history, $nextSession)->assertOk()->assertExactJson($pausedHistory);
        $this->getJson($history, $operatorHeaders)->assertOk()->assertExactJson($pausedHistory);
        $this->postJson($path.'/assignment', ['version' => 5], $nextSession + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('version', 6);

        foreach ([
            ['/receipt-check-resume-context', '/resume-receipt-check', 7],
            ['/receipt-check-context', '/complete-receipt-check', 9],
        ] as [$contextPath, $commandPath, $version]) {
            $context = $this->getJson($path.$contextPath, $nextSession)->assertOk()->json();
            $this->postJson($path.$commandPath, array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition'])),
                $nextSession + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJsonPath('version', $version);
        }
        $this->assertSame(OperationalTask::CLOSED, $task->refresh()->status);
        $this->assertFalse($task->hasActiveAssignment());
        $entry->forceFill(['status' => GoodsReceipt::STATUS_CONFIRMED])->save();

        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/\A\s*(insert|update|delete|replace)\b/i', $query->sql) === 1) {
                $writes[] = $query->sql;
            }
        });
        $entries = $task->events()->orderBy('id')->get()->map(static fn ($event): array => [
            'event' => $event->action, 'taskStatus' => $event->new_status,
            'version' => $event->result['version'], 'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(),
        ])->all();
        $this->assertSame(['create', 'acquire', 'start', 'incident', 'resolve', 'acquire', 'resume', 'confirm_step', 'close'], array_column($entries, 'event'));
        $this->assertSame(range(1, 9), array_column($entries, 'version'));
        $this->assertSame($entries[1]['recordedAt'], $entries[4]['recordedAt']);
        $identity = ['taskId' => (string) $task->id, 'clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id];

        $this->getJson($history, $adminHeaders)->assertOk()->assertExactJson($identity + ['items' => $entries, 'page' => 1, 'nextPage' => null]);
        foreach ([1 => 2, 2 => 3, 3 => null, 4 => null] as $page => $next) {
            $this->getJson($history.'?limit=3&page='.$page, $operatorHeaders)->assertOk()
                ->assertExactJson($identity + ['items' => array_slice($entries, ($page - 1) * 3, 3), 'page' => $page, 'nextPage' => $next]);
        }
        $this->getJson($history.'?limit=51', $operatorHeaders)->assertUnprocessable();
        $this->getJson($history.'?page=1001', $operatorHeaders)->assertUnprocessable();
        $this->getJson($history.'?clientId='.$client->id, $operatorHeaders)->assertUnprocessable();
        $this->assertSame([], $writes);
        $this->assertDatabaseCount('inventory_movements', 0);
        config(['mobile.receipt_check_history' => false]);
        $this->getJson($history, $operatorHeaders)->assertNotFound();
        $this->getJson(self::API.'/me', $operatorHeaders)->assertOk()->assertJsonMissing(['key' => 'tasks.receipt-check.history.read']);
    }

    public function test_documentary_history_projects_unknown_entries_and_refuses_web_origins_and_released_owners(): void
    {
        config(['mobile.receipt_check_history' => true, 'mobile.receipt_check_release' => true]);
        [$client, $warehouse, $admin] = $this->pair();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $adminHeaders = $this->headers($admin);
        $operatorHeaders = $this->headers($operator);
        $plainWebEntry = $this->entry($client, $warehouse, $admin, 'ENT-HISTORIAL-ORIGEN-WEB-69');
        $web = app(TaskCommands::class)->create($admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'source_type' => 'receipt', 'source_id' => $plainWebEntry->id,
            'kind' => 'recepcion', 'occurrence' => 'comprobacion', 'priority' => 'normal', 'operation_key' => (string) Str::uuid(),
            'steps' => [['kind' => 'check', 'required' => true, 'instruction' => 'Comprobación de una entrada en Web.']],
        ]);
        $this->getJson(self::API.'/tasks/'.$web['task_id'].'/receipt-check-history', $adminHeaders)->assertNotFound();

        $task = $this->documentaryTask($this->entry($client, $warehouse, $admin, 'ENT-HISTORIAL-NEUTRO-69'), $client, $warehouse, $admin);
        $path = self::API.'/tasks/'.$task->id;
        $history = $path.'/receipt-check-history';
        $take = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 1], $operatorHeaders + ['Idempotency-Key' => $take])->assertOk();
        $this->postJson($path.'/release-receipt-check', [
            'assignmentId' => $take, 'version' => 2, 'reason' => 'Motivo reservado de prueba.',
        ], $operatorHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->getJson($history, $operatorHeaders)->assertNotFound();
        $this->getJson($history, $adminHeaders)->assertOk()->assertJsonPath('items.2.event', 'release')->assertJsonMissingPath('items.2.reason');

        foreach ([
            ['evento_interno_nuevo', 'pending', 4, '2026-12-31 06:00:00'],
            ['start', 'in_progress', 'texto privado', '2026-12-31 06:00:00'],
            ['pause', 'paused', 5, '2026-02-31 00:00:00'],
        ] as [$action, $status, $version, $timestamp]) {
            DB::table('operational_task_events')->insert([
                'operational_task_id' => $task->id, 'actor_id' => $admin->id, 'operation_key' => (string) Str::uuid(),
                'fingerprint' => str_repeat('a', 64), 'action' => $action, 'previous_status' => 'pending',
                'new_status' => $status, 'reason' => 'Motivo reservado de prueba.', 'correlation_id' => (string) Str::uuid(),
                'result' => json_encode(['task_id' => $task->id, 'status' => $status, 'version' => $version], JSON_THROW_ON_ERROR),
                'created_at' => $timestamp,
            ]);
        }
        $projection = $this->getJson($history, $adminHeaders)->assertOk()->assertJsonCount(5, 'items')->json('items');
        $unknown = ['event' => 'unknown', 'taskStatus' => null, 'version' => null, 'recordedAt' => '2026-12-31T06:00:00Z'];
        $this->assertEquals([$unknown, $unknown], array_slice($projection, 3));
        $this->getJson($history.'?limit=5', $adminHeaders)->assertOk()->assertJsonPath('nextPage', 2);
        $this->getJson($history.'?limit=5&page=2', $adminHeaders)->assertOk()->assertJsonPath('nextPage', null)->assertJsonCount(0, 'items');
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($history, $adminHeaders)->assertForbidden();
    }

    private function resolveDocumentaryIncident(string $path, array $adminHeaders): string
    {
        config(['mobile.receipt_check_incident_resolution' => true]);
        $context = $this->getJson($path.'/receipt-check-incident-resolution-context', $adminHeaders)->assertOk()->json();
        $key = (string) Str::uuid();
        $this->postJson($path.'/resolve-receipt-check-incident', [
            'version' => $context['version'], 'precondition' => $context['precondition'], 'reason' => 'Se localizó el albarán para cotejo.',
        ], $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('version', 5);

        return $key;
    }

    private function reportDocumentaryIncident(OperationalTask $task, array $headers, bool $take): array
    {
        config(['mobile.receipt_check_incident' => true]);
        $path = self::API.'/tasks/'.$task->id;
        if ($take) {
            $this->postJson($path.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => (string) Str::uuid()])
                ->assertOk()->assertJsonPath('version', 2);
        }
        $context = $this->getJson($path.'/receipt-check-incident-context', $headers)->assertOk()->json();
        $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']))
            + ['reason' => 'Incidencia sintética del operario para la prueba de resolución.'];

        return $this->postJson($path.'/report-receipt-check-incident', $input, $headers + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('taskStatus', 'incident')->json();
    }

    private function documentaryTask(GoodsReceipt $entry, Client $client, Warehouse $warehouse, User $admin): OperationalTask
    {
        $creation = $this->postJson(self::API.'/tasks/receipt-checks', [
            'clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id,
            'receiptId' => 'entrada-'.$entry->id, 'priority' => 'normal',
        ], $this->headers($admin) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

        return OperationalTask::query()->findOrFail($creation->json('taskId'));
    }

    private function finishInPda(OperationalTask $task, User $admin, User $operator): void
    {
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $pair = ['client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id];
        $device = $this->actingAs($admin)->postJson(route('pda.devices.store'), $pair + ['label' => 'PDA sintética'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $pair + [
            'user_id' => $operator->id, 'pin' => '029513', 'pin_confirmation' => '029513',
        ])->assertOk();
        $this->app['auth']->forgetGuards();
        $cookie = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
            ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '029513'])
            ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $cookie);
        $this->getJson(route('pda.tasks.index'))->assertOk()->assertJsonPath('data.0.id', $task->id);
        $lease = $this->postJson(route('pda.tasks.acquire', $task), ['operation_key' => (string) Str::uuid(), 'version' => 1])
            ->assertOk()->json('assignment.id');
        $this->putJson(route('pda.tasks.renew', $task), ['assignment_id' => $lease])->assertOk();
        $write = fn (array $command) => $this->postJson(route('pda.tasks.command', $task), $command + [
            'assignment_id' => $lease, 'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(),
        ]);
        $write(['action' => 'start'])->assertOk();
        $write(['action' => 'close'])->assertConflict();
        $write(['action' => 'confirm_step', 'step_id' => $task->steps()->sole()->id])->assertOk()
            ->assertJsonPath('confirmation.mode', 'instruction');
        $write(['action' => 'close'])->assertOk()->assertJsonPath('status', 'closed');
    }

    private function pair(): array
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);

        return [$client, $warehouse, $this->actor(Role::ADMINISTRACION, $client, $warehouse)];
    }

    private function actor(string $role, Client $client, Warehouse $warehouse): User
    {
        $actor = User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create();
        OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);

        return $actor;
    }

    private function entry(Client $client, Warehouse $warehouse, User $admin, string $reference, array $attributes = []): GoodsReceipt
    {
        $notice = InboundNotice::query()->create(['client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $admin->id]);
        $receipt = GoodsReceipt::factory()->for($client)->create($attributes + [
            'inbound_notice_id' => $notice->id, 'receipt_number' => $reference,
            'status' => GoodsReceipt::STATUS_PENDING_REVIEW, 'stock_applied_at' => null,
        ]);
        $location = Location::factory()->for($warehouse)->create(['active' => true, 'code' => 'DOC-'.$receipt->id]);
        GoodsReceiptLine::factory()->for($receipt)->for(Item::factory()->for($client))->create(['location_id' => $location->id]);

        return $receipt;
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function stockSnapshot(): array
    {
        return array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), [
            'goods_receipts', 'goods_receipt_lines', 'inventory_movements', 'stock_pallets', 'stock_reservations', 'receipt_quarantine_cases',
        ]);
    }
}
