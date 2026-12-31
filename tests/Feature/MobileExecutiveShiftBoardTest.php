<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileExecutiveShiftBoardFixture;
use Tests\Support\MobileReceiptTaskCreationAuditException;
use Tests\TestCase;

final class MobileExecutiveShiftBoardTest extends TestCase
{
    private const API = '/api/mobile/v1';

    private int $source = 0;

    private User $taskCreator;

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        $this->taskCreator = $this->actor(Role::ADMINISTRACION);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.executive_shift_board' => true]);
    }

    public function test_both_supervisor_roles_see_only_one_registered_pair_and_no_responsible_people_or_incident_text(): void
    {
        [$client, $warehouse] = $this->pair();
        [$outside, $otherWarehouse] = $this->pair();
        $admin = $this->actor(Role::ADMINISTRACION);
        $executive = $this->actor(Role::SUPERADMIN);
        $operator = $this->actor(Role::ALMACEN, 'Responsable no visible');
        $this->scope($admin, $client, $warehouse);
        $this->scope($executive, $client, $warehouse);
        $this->scope($operator, $client, $warehouse);
        $pending = $this->task($client, $warehouse, ['priority' => 3, 'source_type' => 'origen_privado_legado']);
        $assigned = $this->task($client, $warehouse, ['assignee_id' => $operator->id, 'priority' => 4]);
        $active = $this->task($client, $warehouse, [
            'assignee_id' => $operator->id, 'priority' => 2, 'status' => OperationalTask::IN_PROGRESS, ...$this->lease(-1),
        ]);
        $blocked = $this->task($client, $warehouse, [
            'assignee_id' => $operator->id, 'priority' => 1, 'status' => OperationalTask::INCIDENT, ...$this->lease(90),
        ]);
        $managedKey = (string) Str::uuid();
        $blocked->events()->create([
            'action' => 'incident', 'actor_id' => $operator->id, 'reason' => 'Motivo privado no visible', 'operation_key' => $managedKey,
            'fingerprint' => str_repeat('a', 64), 'correlation_id' => $managedKey, 'new_status' => OperationalTask::INCIDENT, 'result' => ['version' => 1],
        ]);
        $this->task($client, $warehouse, ['status' => OperationalTask::CLOSED]);
        $this->task($outside, $otherWarehouse, ['status' => OperationalTask::INCIDENT, 'priority' => 1]);
        $path = $this->path($client, $warehouse);

        foreach ([$admin, $executive] as $actor) {
            $headers = $this->headers($actor);
            $capability = collect($this->getJson(self::API.'/me', $headers)->assertOk()->json('capabilities'))->firstWhere('key', 'executive.shift-board.read');
            $this->assertSame([['clientId' => (string) $client->id, 'clientName' => $client->name, 'warehouseId' => (string) $warehouse->id,
                'warehouseName' => $warehouse->name]], $capability['scopes']);
            DB::enableQueryLog();
            try {
                $response = $this->getJson($path, $headers)->assertOk();
                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $response->assertJsonPath('clientId', (string) $client->id)->assertJsonPath('warehouseId', (string) $warehouse->id)
                ->assertJsonPath('queue', 'open')->assertJsonPath('total', 4)->assertJsonPath('nextPage', null)
                ->assertJsonPath('stateCounts', ['pending' => 1, 'assigned' => 1, 'active' => 1, 'paused' => 0, 'blocked' => 1])
                ->assertJsonPath('assignmentCounts', ['current' => 1, 'expired' => 1, 'none' => 2])
                ->assertJsonPath('items.0', ['id' => (string) $blocked->id, 'sourceType' => 'receipt', 'state' => 'blocked', 'priority' => 'urgent', 'assignment' => 'current'])
                ->assertJsonPath('items.1.id', (string) $active->id)->assertJsonPath('items.1.assignment', 'expired')
                ->assertJsonPath('items.2.id', (string) $pending->id)->assertJsonPath('items.2.sourceType', 'other')
                ->assertJsonPath('items.3.id', (string) $assigned->id)->assertDontSee('Responsable no visible')->assertDontSee('Motivo privado no visible')
                ->assertDontSee('origen_privado_legado')->assertJsonMissingPath('workload')->assertJsonMissingPath('options');
            $this->assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $response->json('observedAt'));
            foreach ($queries as $query) {
                $sql = strtolower($query['query']);
                $this->assertDoesNotMatchRegularExpression('/\A\s*(insert|delete|update)\b/', $sql);
                $this->assertStringNotContainsString('operational_task_events', $sql);
                $this->assertStringNotContainsString('workload', $sql);
            }
            $this->getJson($path.'&queue=exceptions', $headers)->assertOk()->assertJsonPath('total', 2)
                ->assertJsonPath('items.0.id', (string) $blocked->id)->assertJsonPath('items.1.id', (string) $active->id);
            $this->getJson($path.'&queue=exceptions&assignment=expired', $headers)->assertOk()->assertJsonPath('total', 1)
                ->assertJsonPath('items.0.id', (string) $active->id)->assertJsonPath('assignmentCounts.expired', 1);
            $this->getJson($path.'&priority=urgent&state=blocked', $headers)->assertOk()->assertJsonPath('total', 1)
                ->assertJsonPath('items.0.id', (string) $blocked->id)->assertJsonCount(1, 'items');
            $this->getJson($this->path($outside, $otherWarehouse), $headers)->assertNotFound()->assertJsonMissingPath('items');
            $this->getJson($this->path($client, $otherWarehouse), $headers)->assertNotFound();
        }
        $this->getJson($path, $this->headers($operator))->assertForbidden();
        $this->getJson($path, $this->headers($this->actor(Role::SUPERADMIN)))->assertNotFound();
        $header = $this->headers($admin);
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($path, $header)->assertNotFound();
        $this->getJson(self::API.'/me', $header)->assertOk()->assertJsonMissing(['key' => 'executive.shift-board.read']);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_pagination_and_totals_remain_scoped_to_the_current_filter_and_unknown_parameters_fail(): void
    {
        [$client, $warehouse] = $this->pair();
        $admin = $this->actor(Role::ADMINISTRACION);
        $this->scope($admin, $client, $warehouse);
        foreach (range(1, 31) as $index) {
            $last = $this->task($client, $warehouse, ['priority' => 1, 'created_at' => now()->subMinutes(31 - $index)]);
        }
        $this->task($client, $warehouse, ['priority' => 2]);
        $path = $this->path($client, $warehouse);
        $headers = $this->headers($admin);
        $this->getJson($path.'&priority=urgent', $headers)->assertOk()->assertJsonPath('total', 31)->assertJsonCount(30, 'items')
            ->assertJsonPath('stateCounts.pending', 31)->assertJsonPath('nextPage', 2);
        $this->getJson($path.'&priority=urgent&page=2', $headers)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('total', 31)
            ->assertJsonPath('page', 2)->assertJsonPath('items.0.id', (string) $last->id)->assertJsonPath('nextPage', null);
        $this->getJson($path.'&queue=exceptions', $headers)->assertOk()->assertJsonPath('total', 0)->assertJsonCount(0, 'items');
        foreach (['queue=all', 'state=closed', 'page=1001', 'assignee_id=1', 'priority=immediate'] as $query) {
            $this->getJson($path.'&'.$query, $headers)->assertUnprocessable();
        }
        $this->getJson(self::API.'/executive/shift-board', $headers)->assertUnprocessable();
        $this->getJson($path)->assertUnauthorized();
        config(['mobile.executive_shift_board' => false]);
        $this->getJson($path, $headers)->assertNotFound();
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'executive.shift-board.read']);
    }

    public function test_the_synthetic_panel_audits_an_unchanged_board_and_retires_both_pairs(): void
    {
        $admin = $this->actor(Role::ADMINISTRACION);
        $admin->update(['email' => 'administracion@mobile-lab.test']);
        $executive = $this->actor(Role::SUPERADMIN);
        $executive->update(['email' => 'direccion@mobile-lab.test']);
        $operator = $this->actor(Role::ALMACEN);
        $operator->update(['email' => 'almacen@mobile-lab.test']);
        config(['operational_tasks.assignment_ttl_seconds' => 300]);
        $fixture = new MobileExecutiveShiftBoardFixture('RL31DEC81A001');
        $manifest = $fixture->seed();
        $path = self::API.'/executive/shift-board?'.http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $other = self::API.'/executive/shift-board?'.http_build_query(['clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId']]);
        $headers = $this->headers($admin);
        $this->getJson($path, $headers)->assertOk()->assertJsonPath('total', 3)
            ->assertJsonPath('stateCounts', ['pending' => 1, 'assigned' => 0, 'active' => 1, 'paused' => 0, 'blocked' => 1])
            ->assertJsonPath('assignmentCounts', ['current' => 1, 'expired' => 1, 'none' => 1]);
        $this->getJson($path.'&queue=exceptions', $headers)->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.id', $manifest['blockedId'])->assertJsonPath('items.1.id', $manifest['expiredId']);
        $this->getJson($path.'&queue=exceptions&assignment=expired', $headers)->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.id', $manifest['expiredId']);
        $this->getJson($path.'&state=pending', $this->headers($executive))->assertOk()->assertJsonPath('items.0.id', $manifest['pendingId']);
        $this->getJson($other, $this->headers($executive))->assertNotFound();
        $this->getJson($path, $this->headers($operator))->assertForbidden();
        $this->assertSame([
            'shiftBoardVisibleTasks' => 3, 'shiftBoardExceptions' => 2, 'shiftBoardChanges' => 0, 'shiftBoardMovements' => 0, 'shiftBoardJobs' => 0,
        ], $fixture->audit($manifest['baseline']));

        OperationalTask::query()->whereKey($manifest['pendingId'])->update(['priority' => 4]);
        try {
            $fixture->audit($manifest['baseline']);
            $this->fail('El auditor debe rechazar cambios de prioridad.');
        } catch (MobileReceiptTaskCreationAuditException $exception) {
            $this->assertStringContainsString('tareas', $exception->getMessage());
        }
        $this->assertSame(['receiptTaskCreationScopesRetired' => 3, 'receiptTaskCreationClientsArchived' => 2], $fixture->close());
        $this->getJson($path, $headers)->assertNotFound();
    }

    private function pair(): array
    {
        $client = Client::factory()->create(['active' => true]);

        return [$client, Warehouse::factory()->for($client)->create(['active' => true])];
    }

    private function actor(string $role, string $name = 'Cuenta de control'): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['name' => $name]);
    }

    private function scope(User $actor, Client $client, Warehouse $warehouse): void
    {
        OperationalTaskScope::query()->create(['user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);
    }

    private function task(Client $client, Warehouse $warehouse, array $attributes): OperationalTask
    {
        return OperationalTask::query()->create($attributes + [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'source_type' => 'receipt', 'source_id' => ++$this->source,
            'kind' => 'texto_operativo_privado', 'occurrence' => 'shift-test', 'creation_key' => (string) Str::uuid(),
            'created_by' => $this->taskCreator->id, 'status' => OperationalTask::PENDING, 'priority' => 3, 'version' => 1,
        ]);
    }

    private function lease(int $seconds): array
    {
        return ['assignment_id' => (string) Str::uuid(), 'assignment_session_hash' => hash('sha256', (string) Str::uuid()),
            'assignment_expires_at' => now()->addSeconds($seconds)];
    }

    private function path(Client $client, Warehouse $warehouse): string
    {
        return self::API.'/executive/shift-board?'.http_build_query(['clientId' => $client->id, 'warehouseId' => $warehouse->id]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
