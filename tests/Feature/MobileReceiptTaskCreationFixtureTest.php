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
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileReceiptTaskCreationAuditException;
use Tests\Support\MobileReceiptTaskCreationFixture;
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
