<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileReceiptCheckCompletionFixture;
use Tests\Support\MobileReceiptCheckHistoryFixture;
use Tests\Support\MobileReceiptCheckIncidentResolutionFixture;
use Tests\Support\MobileReceiptCheckLifecycleFixture;
use Tests\Support\MobileReceiptCheckResumeFixture;
use Tests\Support\MobileReceiptTaskCreationAuditException;
use Tests\Support\MobileReceiptTaskCreationFixture;
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\TestCase;

final class MobileReceiptTaskCreationFixtureTest extends TestCase
{
    private const API = '/api/mobile/v1/tasks';

    public function test_reconciles_one_urgent_document_check_and_recovers_it_in_a_new_session(): void
    {
        [$admin, $operator] = $this->actors();
        $fixture = new MobileReceiptTaskCreationFixture('RL31DEC62A001');
        $manifest = $fixture->seed();
        $before = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($before, false)['receiptTaskCreations']);
        $headers = $this->headers($admin);
        $workerHeaders = $this->headers($operator);
        $pair = array_intersect_key($manifest, array_flip(['clientId', 'warehouseId']));
        $options = self::API.'/receipt-check-options?'.http_build_query($pair);
        $create = self::API.'/receipt-checks';
        $operation = self::API.'/receipt-check-operations/';

        $capabilities = $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->json('capabilities');
        $scopes = collect($capabilities)->firstWhere('key', 'tasks.supervisor.create')['scopes'];
        $this->assertCount(1, $scopes);
        $this->assertSame($pair, array_intersect_key($scopes[0], $pair));
        $this->getJson($options.'&limit=1', $headers)->assertOk()->assertJsonPath('nextPage', 2)
            ->assertJsonPath('items.0.receiptId', $manifest['controlReceiptId'])->assertJsonPath('items.0.receiptStatus', 'draft');
        $this->getJson($options.'&limit=1&page=2', $headers)->assertOk()->assertJsonPath('nextPage', null)
            ->assertJsonPath('items.0.receiptId', $manifest['receiptId'])->assertJsonPath('items.0.receiptStatus', 'pending_review');
        $this->getJson($options.'&query='.$manifest['noNoticeReference'], $headers)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/receipt-check-options?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]), $headers)->assertNotFound();
        $this->getJson($options, $workerHeaders)->assertForbidden();

        $key = (string) Str::uuid();
        $payload = $pair + ['receiptId' => $manifest['receiptId'], 'priority' => $manifest['priority']];
        $this->postJson($create, array_replace($payload, ['receiptId' => $manifest['noNoticeReceiptId']]),
            $headers + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($create, array_replace($payload, ['receiptId' => $manifest['otherReceiptId']]),
            $headers + ['Idempotency-Key' => $key])->assertNotFound();
        $this->assertSame(0, $fixture->audit($before, false)['receiptTaskCreationEvents']);

        $proof = $this->postJson($create, $payload, $headers + ['Idempotency-Key' => $key])->assertCreated()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)
            ->assertJsonPath('receiptId', $manifest['receiptId'])->assertJsonPath('priority', 'urgent')
            ->assertJsonPath('taskStatus', 'pending')->assertJsonPath('version', 1)->json();
        $otherSession = $this->headers($admin);
        $this->getJson($operation.$key, $otherSession)->assertOk()->assertExactJson($proof);
        $this->getJson($operation.$key, $workerHeaders)->assertForbidden();
        $this->getJson($options, $otherSession)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.receiptId', $manifest['controlReceiptId']);
        $this->getJson(self::API.'?available=1', $workerHeaders)->assertOk()
            ->assertJsonPath('items.0.id', $proof['taskId'])->assertJsonPath('items.0.status', 'pending')
            ->assertJsonPath('items.0.assignment.status', 'unclaimed');

        $this->assertSame([
            'receiptTaskCreations' => 1, 'receiptTaskCreationEvents' => 1, 'receiptTaskCreationAudits' => 1,
            'receiptTaskCreationTaskId' => $proof['taskId'], 'receiptTaskCreationStatus' => 'pending', 'receiptTaskCreationMovements' => 0,
        ], $fixture->audit($before, true));
        $row = DB::table('operational_tasks')->where('id', $proof['taskId']);
        $row->update(['assignment_id' => (string) Str::uuid()]);
        try {
            $fixture->audit($before, true);
            $this->fail('El auditor debe rechazar una tarea creada con toma.');
        } catch (MobileReceiptTaskCreationAuditException $exception) {
            $this->assertStringContainsString('tarea.sin_toma', $exception->getMessage());
        } finally {
            $row->update(['assignment_id' => null]);
        }
        $this->assertSame(['receiptTaskCreationScopesRetired' => 2, 'receiptTaskCreationClientsArchived' => 2], $fixture->close());
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_the_warehouse_can_finish_the_document_check_in_the_existing_web_circuit(): void
    {
        [$admin, $operator] = $this->actors();
        $fixture = new MobileReceiptTaskCreationFixture('RL31DEC62A002');
        $manifest = $fixture->seed();
        $headers = $this->headers($admin);
        $fields = array_intersect_key($manifest, array_flip(['clientId', 'warehouseId', 'receiptId', 'priority']));
        $key = (string) Str::uuid();
        $proof = $this->postJson(self::API.'/receipt-checks', $fields, $headers + ['Idempotency-Key' => $key])->assertCreated()->json();
        $fixture->audit($manifest['baseline'], true);
        $task = OperationalTask::query()->findOrFail($proof['taskId']);
        $source = DB::table('goods_receipts')->where('id', $task->source_id);
        $before = $source->first();

        $this->actingAs($operator)->getJson(route('operational-tasks.index', ['available' => 1, 'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id]))
            ->assertOk()->assertJsonPath('data.0.id', $task->id);
        $this->postJson(route('operational-tasks.acquire', $task), [
            'operation_key' => (string) Str::uuid(), 'version' => $task->version,
        ])->assertOk()->assertJsonPath('assignment.status', 'current');
        $this->withCredentials()->withCookie(config('session.cookie'), $this->app['session.store']->getId());
        $command = route('operational-tasks.execute', $task);
        foreach (['start', 'confirm_step', 'close'] as $action) {
            $task->refresh();
            $payload = [
                'operation_key' => (string) Str::uuid(), 'action' => $action,
                'version' => $task->version, 'assignment_id' => $task->assignment_id,
            ];
            if ($action === 'confirm_step') {
                $payload['step_id'] = (int) $proof['nextStepId'];
            }
            $this->postJson($command, $payload)->assertOk();
        }

        $this->assertSame(OperationalTask::CLOSED, $task->refresh()->status);
        $this->assertSame(['create', 'acquire', 'start', 'confirm_step', 'close'], $task->events()->orderBy('id')->pluck('action')->all());
        $this->assertEquals($before, $source->first());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
    }

    public function test_operator_takes_and_closes_only_the_document_check_then_recovers_the_receipt(): void
    {
        [$admin, $operator] = $this->actors();
        config(['mobile.task_supervisor_creation' => false, 'mobile.receipt_check_completion' => true]);
        $fixture = new MobileReceiptCheckCompletionFixture('RL31DEC69A001');
        $manifest = $fixture->seed();
        $headers = $this->headers($operator);
        $adminHeaders = $this->headers($admin);
        $task = self::API.'/'.$manifest['taskId'];
        $context = '/receipt-check-context';
        $completion = '/complete-receipt-check';
        $operation = '/receipt-check-completion-operations/';

        $this->assertSame(0, $fixture->audit($manifest['baseline'], false)['receiptCheckCompletions']);
        $this->getJson(self::API.'?available=1', $headers)->assertOk()->assertJsonPath('items.0.id', $manifest['taskId'])
            ->assertJsonPath('items.0.assignment.status', 'unclaimed');
        $this->getJson($task.$context, $headers)->assertNotFound();
        $this->getJson(self::API.'/'.$manifest['webTaskId'].$context, $headers)->assertConflict();
        $this->getJson(self::API.'/'.$manifest['otherTaskId'].$context, $headers)->assertNotFound();
        $this->getJson($task.$context, $adminHeaders)->assertForbidden();
        $takeKey = (string) Str::uuid();
        $this->postJson($task.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $takeKey])->assertOk()
            ->assertJsonPath('assignment.id', $takeKey)->assertJsonPath('assignment.status', 'current')->assertJsonPath('version', 2);

        $current = $this->getJson($task.$context, $headers)->assertOk()->assertJsonPath('receiptId', $manifest['receiptId'])
            ->assertJsonPath('receiptReference', $manifest['receiptReference'])->assertJsonPath('receiptStatus', 'pending_review')
            ->assertJsonPath('stepId', $manifest['stepId'])->assertJsonPath('assignmentId', $takeKey)
            ->assertJsonPath('taskStatus', 'pending')->assertJsonPath('version', 2)->json();
        $otherSession = $this->headers($operator);
        $this->getJson($task.$context, $otherSession)->assertConflict();
        $fields = array_intersect_key($current, array_flip(['assignmentId', 'version', 'stepId', 'precondition']));
        $key = (string) Str::uuid();
        $proof = $this->postJson($task.$completion, $fields, $headers + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->assertJsonPath('taskId', $manifest['taskId'])
            ->assertJsonPath('taskStatus', 'closed')->assertJsonPath('stepStatus', 'confirmed')->assertJsonPath('version', 5)->json();
        $this->getJson($task.$operation.$key, $otherSession)->assertOk()->assertExactJson($proof);
        $this->getJson($task.$operation.$key, $adminHeaders)->assertForbidden();
        $this->getJson(self::API.'?available=1', $otherSession)->assertOk()->assertJsonMissing(['id' => $manifest['taskId']]);

        $this->assertSame([
            'receiptCheckCompletions' => 1, 'receiptCheckMobileTakes' => 1, 'receiptCheckCompletionEvents' => 4,
            'receiptCheckCompletionStatus' => 'closed', 'receiptCheckCompletionStepStatus' => 'confirmed', 'receiptCheckCompletionMovements' => 0,
        ], $fixture->audit($manifest['baseline'], true));
        $this->assertSame(['receiptTaskCreationScopesRetired' => 2, 'receiptTaskCreationClientsArchived' => 2], $fixture->close());
        $this->getJson($task.$operation.$key, $otherSession)->assertNotFound();
    }

    public function test_operator_releases_a_pending_document_check_then_another_operator_takes_it(): void
    {
        [$admin, $operator] = $this->actors();
        $nextOperator = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())
            ->create(['email' => 'almacen2@mobile-lab.test']);
        config(['mobile.task_supervisor_creation' => false, 'mobile.receipt_check_completion' => false, 'mobile.receipt_check_release' => true]);
        $fixture = new MobileReceiptCheckCompletionFixture('RL31DEC71A001', release: true);
        $manifest = $fixture->seed();
        $headers = $this->headers($operator);
        $nextHeaders = $this->headers($nextOperator);
        $task = self::API.'/'.$manifest['taskId'];
        $context = '/receipt-check-release-context';
        $operation = '/receipt-check-release-operations/';

        $this->assertSame(0, $fixture->audit($manifest['baseline'], false)['receiptCheckReleases']);
        $this->getJson(self::API.'/'.$manifest['webTaskId'].$context, $headers)->assertConflict();
        $this->getJson(self::API.'/'.$manifest['otherTaskId'].$context, $headers)->assertNotFound();
        $this->getJson($task.$context, $this->headers($admin))->assertForbidden();
        $this->getJson($task.$context, $headers)->assertNotFound();

        $takeKey = (string) Str::uuid();
        $this->postJson($task.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $takeKey])->assertOk()
            ->assertJsonPath('assignment.id', $takeKey)->assertJsonPath('assignment.status', 'current')->assertJsonPath('version', 2);
        $this->getJson($task.$context, $headers)->assertOk()->assertJsonPath('receiptId', $manifest['receiptId'])
            ->assertJsonPath('receiptReference', $manifest['receiptReference'])->assertJsonPath('receiptStatus', 'pending_review')
            ->assertJsonPath('stepId', $manifest['stepId'])->assertJsonPath('assignmentId', $takeKey)->assertJsonPath('version', 2)
            ->assertJsonPath('taskStatus', 'pending')->assertJsonPath('stepStatus', 'pending');
        $this->getJson($task.'/receipt-check-context', $headers)->assertNotFound();
        $otherSession = $this->headers($operator);
        $this->getJson($task.$context, $otherSession)->assertConflict();

        $key = (string) Str::uuid();
        $input = ['assignmentId' => $takeKey, 'version' => 2, 'reason' => $manifest['reason']];
        $receipt = $this->postJson($task.'/release-receipt-check', $input, $headers + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->assertJsonPath('taskId', $manifest['taskId'])
            ->assertJsonPath('taskStatus', 'pending')->assertJsonPath('stepStatus', 'pending')->assertJsonPath('version', 3)
            ->assertJsonMissingPath('reason')->json();
        $this->getJson($task.$operation.$key, $otherSession)->assertOk()->assertExactJson($receipt);
        $current = OperationalTask::query()->findOrFail($manifest['taskId']);
        $this->assertNull($current->assignee_id);
        $this->assertNull($current->assignment_id);
        $this->assertNull($current->assignment_session_hash);
        $this->assertNull($current->assignment_expires_at);
        $this->getJson(self::API.'?available=1', $nextHeaders)->assertOk()->assertJsonPath('items.0.id', $manifest['taskId'])
            ->assertJsonPath('items.0.version', 3)->assertJsonPath('items.0.assignment.status', 'unclaimed');

        $nextKey = (string) Str::uuid();
        $this->postJson($task.'/assignment', ['version' => 3], $nextHeaders + ['Idempotency-Key' => $nextKey])->assertOk()
            ->assertJsonPath('assignment.id', $nextKey)->assertJsonPath('assignment.status', 'current')->assertJsonPath('version', 4);
        $this->getJson($task.$operation.$key, $nextHeaders)->assertNotFound();
        $this->getJson($task.$operation.$key, $otherSession)->assertOk()->assertExactJson($receipt);
        $this->assertSame([
            'receiptCheckReleases' => 1, 'receiptCheckReleaseMobileTakes' => 2, 'receiptCheckReleaseEvents' => 3,
            'receiptCheckReleaseStatus' => 'pending', 'receiptCheckReleaseVersion' => 3,
            'receiptCheckReleaseCurrentVersion' => 4, 'receiptCheckReleaseMovements' => 0,
        ], $fixture->audit($manifest['baseline'], true));
        $this->assertSame(['receiptTaskCreationScopesRetired' => 4, 'receiptTaskCreationClientsArchived' => 2], $fixture->close());
        $this->getJson($task.$operation.$key, $otherSession)->assertNotFound();
    }

    public function test_one_documentary_incident_is_recoverable_with_the_take_and_step_preserved(): void
    {
        [$admin, $operator] = $this->actors();
        config(['mobile.task_supervisor_creation' => false, 'mobile.receipt_check_incident' => true]);
        $fixture = new MobileReceiptCheckCompletionFixture('RL31DEC74A001', incident: true);
        $manifest = $fixture->seed();
        $headers = $this->headers($operator);
        $adminHeaders = $this->headers($admin);
        $task = self::API.'/'.$manifest['taskId'];
        $contextPath = '/receipt-check-incident-context';
        $action = '/report-receipt-check-incident';
        $this->assertSame(0, $fixture->audit($manifest['baseline'], false)['receiptCheckIncidents']);
        $this->getJson(self::API.'/'.$manifest['webTaskId'].$contextPath, $headers)->assertConflict();
        $this->getJson(self::API.'/'.$manifest['otherTaskId'].$contextPath, $headers)->assertNotFound();
        $this->getJson($task.$contextPath, $adminHeaders)->assertForbidden();
        $this->getJson($task.$contextPath, $headers)->assertNotFound();

        $take = (string) Str::uuid();
        $this->postJson($task.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $take])->assertOk()
            ->assertJsonPath('assignment.id', $take)->assertJsonPath('version', 2);
        $context = $this->getJson($task.$contextPath, $headers)->assertOk()
            ->assertJsonPath('receiptId', $manifest['receiptId'])->assertJsonPath('receiptReference', $manifest['receiptReference'])
            ->assertJsonPath('stepId', $manifest['stepId'])->assertJsonPath('taskStatus', 'pending')->assertJsonPath('stepStatus', 'pending')->json();
        $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition'])) + ['reason' => $manifest['reason']];
        $newFamily = $this->headers($operator);
        $key = (string) Str::uuid();
        $this->postJson($task.$action, $input, $newFamily + ['Idempotency-Key' => $key])->assertConflict();
        $receipt = $this->postJson($task.$action, $input, $headers + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->assertJsonPath('taskStatus', 'incident')
            ->assertJsonPath('previousTaskStatus', 'pending')->assertJsonPath('stepStatus', 'pending')->assertJsonPath('version', 4)
            ->assertJsonMissingPath('reason')->json();
        $proof = $task.'/receipt-check-incident-operations/'.$key;
        $this->getJson($proof, $newFamily)->assertOk()->assertExactJson($receipt);
        $this->getJson($proof, $adminHeaders)->assertForbidden();
        $this->getJson($task, $headers)->assertOk()->assertJsonPath('assignment.id', $take)->assertJsonPath('assignment.status', 'current');
        $this->getJson($task, $newFamily)->assertOk()->assertJsonPath('assignment.id', null)->assertJsonPath('assignment.status', 'busy');
        $this->assertSame([
            'receiptCheckIncidents' => 1, 'receiptCheckIncidentMobileTakes' => 1, 'receiptCheckIncidentEvents' => 3,
            'receiptCheckIncidentStatus' => 'incident', 'receiptCheckIncidentStepStatus' => 'pending',
            'receiptCheckIncidentVersion' => 4, 'receiptCheckIncidentMovements' => 0,
        ], $fixture->audit($manifest['baseline'], true));
        $this->assertSame(['receiptTaskCreationScopesRetired' => 2, 'receiptTaskCreationClientsArchived' => 2], $fixture->close());
        $this->getJson($proof, $newFamily)->assertNotFound();
    }

    public function test_private_receipt_document_cohort_audits_one_download_and_preserves_its_task_and_file(): void
    {
        [$admin, $operator] = $this->actors();
        config(['mobile.receipt_check_document' => true, 'mobile.receipt_check_completion' => true]);
        Storage::fake('local');
        $fixture = new MobileReceiptCheckCompletionFixture('RL31DEC73A004', document: true);
        $manifest = $fixture->seed();
        $task = self::API.'/'.$manifest['taskId'];
        $document = $task.'/receipt-check-document';
        $baseline = $manifest['baseline'];
        $headers = $this->headers($operator);
        $this->assertSame(0, $fixture->audit($baseline, false)['receiptCheckDocumentDownloads']);
        $this->assertSame(606, $manifest['fileBytes']);
        $this->assertSame(MobileReturnEvidenceFixture::SHA256, $manifest['fileSha256']);

        $this->getJson(self::API.'/'.$manifest['webTaskId'].'/receipt-check-document', $headers)->assertConflict();
        $this->getJson(self::API.'/'.$manifest['otherTaskId'].'/receipt-check-document', $headers)->assertNotFound();
        $this->getJson($document, $this->headers($admin))->assertForbidden();
        $this->getJson($document)->assertUnauthorized();

        $key = (string) Str::uuid();
        $this->postJson($task.'/assignment', ['version' => 1], $headers + ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('assignment.id', $key)->assertJsonPath('version', 2);
        $before = $this->getJson($task.'/receipt-check-context', $headers)->assertOk()
            ->assertJsonPath('taskStatus', 'pending')->assertJsonPath('assignmentId', $key)->json();
        $this->getJson($document, $this->headers($operator))->assertConflict();
        $response = $this->get($document, $headers)->assertOk()->assertHeader('Content-Length', '606');
        $this->assertSame($manifest['fileSha256'], hash('sha256', $response->getContent()));
        $this->getJson($task.'/receipt-check-context', $headers)->assertOk()->assertExactJson($before);

        $this->assertSame([
            'receiptCheckDocumentDownloads' => 1, 'receiptCheckDocumentMobileTakes' => 1,
            'receiptCheckDocumentStatus' => 'pending', 'receiptCheckDocumentVersion' => 2,
            'receiptCheckDocumentFileBytes' => 606, 'receiptCheckDocumentMovements' => 0,
        ], $fixture->audit($baseline, true));

        $this->get($document, $headers)->assertOk();
        try {
            $fixture->audit($baseline, true);
            $this->fail('El auditor debe rechazar una descarga adicional.');
        } catch (MobileReceiptTaskCreationAuditException $exception) {
            $this->assertStringContainsString('documento.descarga_unica', $exception->getMessage());
        }

        $this->assertSame(['receiptTaskCreationScopesRetired' => 2, 'receiptTaskCreationClientsArchived' => 2], $fixture->close());
        $receiptPath = DB::table('goods_receipts')->where('receipt_number', $manifest['receiptReference'])->value('document_path');
        Storage::disk('local')->assertExists($receiptPath);
        $this->getJson($document, $headers)->assertNotFound();
    }

    public function test_documentary_resolution_cohort_audits_the_single_supervisor_command_and_exact_custody(): void
    {
        [$admin, $operator] = $this->actors();
        config(['mobile.receipt_check_incident_resolution' => true]);
        $fixture = new MobileReceiptCheckIncidentResolutionFixture('RL31DEC75A001');
        $manifest = $fixture->seed('password');
        $baseline = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($baseline, false)['receiptCheckIncidentResolutions']);
        $task = OperationalTask::query()->findOrFail($manifest['taskId']);
        $path = self::API.'/'.$task->id;
        $contextPath = $path.'/receipt-check-incident-resolution-context';
        $headers = $this->headers($admin);
        $peer = User::query()->where('email', $manifest['peerAdminLogin'])->sole();
        $peerHeaders = $this->headers($peer);
        $this->getJson($contextPath, $this->headers($operator))->assertForbidden();
        $this->getJson(self::API.'/'.$manifest['otherTaskId'].'/receipt-check-incident-resolution-context', $headers)->assertNotFound();
        $context = $this->getJson($contextPath, $headers)->assertOk()->assertJsonPath('version', 4)
            ->assertJsonPath('taskStatus', 'incident')->assertJsonPath('receiptStatus', 'pending_review')->assertJsonMissingPath('reason')->json();
        $this->getJson($contextPath, $peerHeaders)->assertOk()->assertExactJson($context);
        $key = (string) Str::uuid();
        $proof = $path.'/receipt-check-incident-resolution-operations/'.$key;
        $receipt = $this->postJson($path.'/resolve-receipt-check-incident', [
            'version' => $context['version'], 'precondition' => $context['precondition'], 'reason' => $manifest['reason'],
        ], $headers + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('taskStatus', 'paused')->assertJsonPath('version', 5)->assertJsonMissingPath('reason')->json();
        $this->getJson($proof, $this->headers($admin))->assertOk()->assertExactJson($receipt);
        $this->getJson($proof, $peerHeaders)->assertNotFound();
        $this->getJson($contextPath, $peerHeaders)->assertConflict();
        $this->assertSame([
            'receiptCheckIncidentResolutions' => 1, 'receiptCheckIncidentResolutionEvents' => 1,
            'receiptCheckIncidentResolutionStatus' => 'paused', 'receiptCheckIncidentResolutionVersion' => 5,
            'receiptCheckIncidentResolutionStep' => 'pending', 'receiptCheckIncidentResolutionMovements' => 0,
        ], $fixture->audit($baseline, true));

        $lease = $task->fresh()->assignment_expires_at;
        $task->forceFill(['assignment_expires_at' => $lease->copy()->addSeconds(5)])->save();
        try {
            $fixture->audit($baseline, true);
            $this->fail('El auditor debe rechazar la extensión de una toma durante la resolución.');
        } catch (MobileReceiptTaskCreationAuditException $exception) {
            $this->assertStringContainsString('tarea.identidad_y_toma', $exception->getMessage());
        } finally {
            $task->forceFill(['assignment_expires_at' => $lease])->save();
        }
        $this->assertSame([
            'receiptTaskCreationScopesRetired' => 3, 'receiptTaskCreationClientsArchived' => 2,
            'receiptCheckIncidentResolutionSeedSessionsRevoked' => 1, 'receiptCheckIncidentResolutionPeerAccountsRetired' => 1,
        ], $fixture->close());
        $this->assertFalse($peer->refresh()->active);
        $this->getJson($proof, $headers)->assertNotFound();
    }

    public function test_documentary_resume_cohort_audits_new_take_and_one_resume_without_confirming_the_step(): void
    {
        [$admin, $operator] = $this->actors();
        config(['mobile.receipt_check_resume' => true]);
        $fixture = new MobileReceiptCheckResumeFixture('RL31DEC76A001');
        $manifest = $fixture->seed('password');
        $baseline = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($baseline, false)['receiptCheckResumeOperations']);
        $path = self::API.'/'.$manifest['taskId'];
        $contextPath = $path.'/receipt-check-resume-context';
        $headers = $this->headers($operator);
        $secondFamily = $this->headers($operator);
        $this->getJson(self::API.'?available=1', $headers)->assertOk()->assertJsonPath('items.0.id', $manifest['taskId']);
        $this->getJson($contextPath, $headers)->assertConflict();
        $this->getJson($contextPath, $this->headers($admin))->assertForbidden();
        $this->getJson(self::API.'/'.$manifest['webTaskId'].'/receipt-check-resume-context', $headers)->assertConflict();
        $this->getJson(self::API.'/'.$manifest['otherTaskId'].'/receipt-check-resume-context', $headers)->assertNotFound();

        $assignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 5], $headers + ['Idempotency-Key' => $assignment])->assertOk()
            ->assertJsonPath('assignment.id', $assignment)->assertJsonPath('version', 6);
        $this->getJson($contextPath, $secondFamily)->assertConflict();
        $context = $this->getJson($contextPath, $headers)->assertOk()->assertJsonPath('version', 6)
            ->assertJsonPath('taskStatus', 'paused')->assertJsonPath('receiptStatus', 'pending_review')->assertJsonPath('stepStatus', 'pending')->json();

        $key = (string) Str::uuid();
        $operation = $path.'/receipt-check-resume-operations/'.$key;
        $receipt = $this->postJson($path.'/resume-receipt-check', array_intersect_key($context, array_flip([
            'assignmentId', 'version', 'stepId', 'precondition',
        ])), $headers + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('taskStatus', 'in_progress')->assertJsonPath('version', 7)->assertJsonPath('stepStatus', 'pending')->json();
        $this->getJson($operation, $secondFamily)->assertOk()->assertExactJson($receipt);
        $this->getJson($contextPath, $headers)->assertConflict();
        $this->getJson($path, $headers)->assertOk()->assertJsonPath('assignment.id', $assignment);
        $this->assertSame([
            'receiptCheckResumeOperations' => 1, 'receiptCheckResumeEvents' => 2,
            'receiptCheckResumeStatus' => 'in_progress', 'receiptCheckResumeVersion' => 7,
            'receiptCheckResumeStep' => 'pending', 'receiptCheckResumeMovements' => 0,
        ], $fixture->audit($baseline, true));

        $task = OperationalTask::query()->findOrFail($manifest['taskId']);
        $step = $task->steps()->sole();
        $step->forceFill(['started_at' => now()])->save();
        try {
            $fixture->audit($baseline, true);
            $this->fail('El auditor debe rechazar un paso alterado durante la reanudación.');
        } catch (MobileReceiptTaskCreationAuditException $exception) {
            $this->assertStringContainsString('paso.pendiente', $exception->getMessage());
        } finally {
            $step->forceFill(['started_at' => null])->save();
        }
        $this->assertSame([
            'receiptTaskCreationScopesRetired' => 3, 'receiptTaskCreationClientsArchived' => 2,
            'receiptCheckIncidentResolutionSeedSessionsRevoked' => 1, 'receiptCheckIncidentResolutionPeerAccountsRetired' => 1,
        ], $fixture->close());
        $this->getJson($operation, $secondFamily)->assertNotFound();
    }

    public function test_one_receipt_runs_the_full_documentary_lifecycle_and_audits_downloading_before_close(): void
    {
        [$admin, $operator] = $this->actors();
        config([
            'mobile.receipt_check_incident' => true, 'mobile.receipt_check_incident_resolution' => true,
            'mobile.receipt_check_resume' => true, 'mobile.receipt_check_document' => true, 'mobile.receipt_check_completion' => true,
        ]);
        Storage::fake('local');
        $fixture = new MobileReceiptCheckLifecycleFixture('RL31DEC76B001');
        $manifest = $fixture->seed();
        $baseline = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($baseline, false)['receiptCheckLifecycleTasks']);
        $adminHeaders = $this->headers($admin);
        $operatorHeaders = $this->headers($operator);
        $newFamily = $this->headers($operator);
        $pair = ['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']];
        $options = self::API.'/receipt-check-options?';

        $this->getJson($options.http_build_query($pair), $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.receiptId', $manifest['receiptId'])->assertJsonPath('items.0.reference', $manifest['receiptReference']);
        $this->getJson($options.http_build_query($pair), $operatorHeaders)->assertForbidden();
        $this->getJson($options.http_build_query(['clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId']]), $adminHeaders)
            ->assertNotFound();
        $creationKey = (string) Str::uuid();
        $creation = $this->postJson(self::API.'/receipt-checks', $pair + ['receiptId' => $manifest['receiptId'], 'priority' => 'urgent'],
            $adminHeaders + ['Idempotency-Key' => $creationKey])->assertCreated()->assertJsonPath('version', 1)->json();
        $path = self::API.'/'.$creation['taskId'];
        $this->getJson(self::API.'/receipt-check-operations/'.$creationKey, $adminHeaders)->assertOk()->assertExactJson($creation);
        $this->getJson(self::API.'/'.$manifest['webTaskId'].'/receipt-check-document', $operatorHeaders)->assertConflict();
        $this->getJson(self::API.'/'.$manifest['otherTaskId'].'/receipt-check-document', $operatorHeaders)->assertNotFound();

        $take = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 1], $operatorHeaders + ['Idempotency-Key' => $take])->assertOk()
            ->assertJsonPath('version', 2)->assertJsonPath('assignment.id', $take);
        $review = $this->getJson($path.'/receipt-check-incident-context', $operatorHeaders)->assertOk()
            ->assertJsonPath('stepId', $creation['nextStepId'])->assertJsonPath('taskStatus', 'pending')->assertJsonPath('assignmentId', $take)->json();
        $incidentKey = (string) Str::uuid();
        $contextInput = static fn (array $context): array => array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']));
        $incident = $this->postJson($path.'/report-receipt-check-incident', $contextInput($review) + ['reason' => $manifest['incidentReason']],
            $operatorHeaders + ['Idempotency-Key' => $incidentKey])->assertOk()->assertJsonPath('taskStatus', 'incident')->assertJsonPath('version', 4)->json();
        $this->getJson($path.'/receipt-check-document', $operatorHeaders)->assertConflict();

        $review = $this->getJson($path.'/receipt-check-incident-resolution-context', $adminHeaders)->assertOk()->assertJsonPath('version', 4)->json();
        $resolutionKey = (string) Str::uuid();
        $resolution = $this->postJson($path.'/resolve-receipt-check-incident', [
            'version' => $review['version'], 'precondition' => $review['precondition'], 'reason' => $manifest['resolutionReason'],
        ], $adminHeaders + ['Idempotency-Key' => $resolutionKey])->assertOk()->assertJsonPath('taskStatus', 'paused')->assertJsonPath('version', 5)->json();
        $this->getJson($path.'/receipt-check-document', $operatorHeaders)->assertConflict();
        $this->getJson($path.'/receipt-check-resume-context', $newFamily)->assertConflict();

        $review = $this->getJson($path.'/receipt-check-resume-context', $operatorHeaders)->assertOk()
            ->assertJsonPath('version', 5)->assertJsonPath('assignmentId', $take)->json();
        $resumeKey = (string) Str::uuid();
        $resume = $this->postJson($path.'/resume-receipt-check', $contextInput($review), $operatorHeaders + ['Idempotency-Key' => $resumeKey])
            ->assertOk()->assertJsonPath('taskStatus', 'in_progress')->assertJsonPath('stepStatus', 'pending')->assertJsonPath('version', 6)->json();
        $this->getJson($path.'/receipt-check-document', $newFamily)->assertConflict();
        $pdf = $this->get($path.'/receipt-check-document', $operatorHeaders)->assertOk()->assertHeader('Content-Length', (string) $manifest['fileBytes']);
        $this->assertSame($manifest['fileSha256'], hash('sha256', $pdf->getContent()));

        $review = $this->getJson($path.'/receipt-check-context', $operatorHeaders)->assertOk()->assertJsonPath('version', 6)
            ->assertJsonPath('assignmentId', $take)->assertJsonPath('stepId', $creation['nextStepId'])->json();
        $closeKey = (string) Str::uuid();
        $closure = $this->postJson($path.'/complete-receipt-check', $contextInput($review), $operatorHeaders + ['Idempotency-Key' => $closeKey])
            ->assertOk()->assertJsonPath('taskStatus', 'closed')->assertJsonPath('stepStatus', 'confirmed')->assertJsonPath('version', 8)->json();
        $this->getJson($path.'/receipt-check-document', $operatorHeaders)->assertConflict();
        $this->getJson($path.'/receipt-check-incident-operations/'.$incidentKey, $newFamily)->assertOk()->assertExactJson($incident);
        $this->getJson($path.'/receipt-check-incident-resolution-operations/'.$resolutionKey, $this->headers($admin))->assertOk()->assertExactJson($resolution);
        $this->getJson($path.'/receipt-check-resume-operations/'.$resumeKey, $newFamily)->assertOk()->assertExactJson($resume);
        $this->getJson($path.'/receipt-check-completion-operations/'.$closeKey, $newFamily)->assertOk()->assertExactJson($closure);
        $this->assertSame([
            'receiptCheckLifecycleTasks' => 1, 'receiptCheckLifecycleEvents' => 8, 'receiptCheckLifecycleDownloads' => 1,
            'receiptCheckLifecycleStatus' => 'closed', 'receiptCheckLifecycleVersion' => 8,
            'receiptCheckLifecycleStep' => 'confirmed', 'receiptCheckLifecycleMovements' => 0,
        ], $fixture->audit($baseline, true));
        $this->assertSame(['receiptTaskCreationScopesRetired' => 2, 'receiptTaskCreationClientsArchived' => 2], $fixture->close());
        $this->getJson($path.'/receipt-check-completion-operations/'.$closeKey, $newFamily)->assertNotFound();
    }

    public function test_documentary_history_fixture_preserves_a_closed_lifecycle_during_reading(): void
    {
        [$admin, $operator] = $this->actors();
        $other = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())
            ->create(['email' => 'almacen2@mobile-lab.test']);
        config(['mobile.receipt_check_history' => true]);
        $fixture = new MobileReceiptCheckHistoryFixture('RL31DEC78A002');
        $manifest = $fixture->seed('password');
        $history = self::API.'/'.$manifest['taskId'].'/receipt-check-history';
        $expected = ['create', 'acquire', 'start', 'incident', 'resolve', 'resume', 'confirm_step', 'close'];
        $adminHeaders = $this->headers($admin);
        $operatorHeaders = $this->headers($operator);
        $whole = $this->getJson($history, $adminHeaders)->assertOk()->assertJsonCount(8, 'items')->json();
        $this->assertSame($expected, array_column($whole['items'], 'event'));
        $this->getJson($history, $operatorHeaders)->assertOk()->assertExactJson($whole);
        $this->getJson($history.'?limit=1&page=8', $adminHeaders)
            ->assertOk()->assertJsonPath('items.0.taskStatus', 'closed')->assertJsonPath('nextPage', null);
        $this->getJson($history, $this->headers($other))->assertNotFound();
        $this->getJson(self::API.'/'.$manifest['otherTaskId'].'/receipt-check-history', $adminHeaders)->assertNotFound();
        $this->assertSame([
            'receiptCheckHistoryEvents' => 8, 'receiptCheckHistoryStatus' => 'closed', 'receiptCheckHistoryVersion' => 8,
            'receiptCheckHistoryChanges' => 0, 'receiptCheckHistoryMovements' => 0,
            'receiptCheckHistoryNotices' => 0, 'receiptCheckHistoryJobs' => 0,
        ], $fixture->audit($manifest['baseline']));
        $this->assertSame([
            'receiptTaskCreationScopesRetired' => 4, 'receiptTaskCreationClientsArchived' => 2,
            'receiptCheckIncidentResolutionSeedSessionsRevoked' => 1, 'receiptCheckIncidentResolutionPeerAccountsRetired' => 1,
        ], $fixture->close());
        $this->getJson($history, $operatorHeaders)->assertForbidden();
    }

    private function actors(): array
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.task_supervisor_creation' => true]);

        return [
            User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create(['email' => 'administracion@mobile-lab.test']),
            User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create(['email' => 'almacen@mobile-lab.test']),
        ];
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
