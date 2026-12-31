<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobileSupervisorTaskAssignmentAuditException;
use Tests\Support\MobileSupervisorTaskAssignmentFixture;
use Tests\TestCase;

final class MobileSupervisorTaskAssignmentFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_chosen_warehouse_operator_becomes_responsible_with_no_lease_or_inventory_effect(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.task_supervisor_assignment' => true]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $other = $this->actor('almacen', Role::ALMACEN);
        $selected = $this->actor('almacen2', Role::ALMACEN);

        $fixture = new MobileSupervisorTaskAssignmentFixture('RL31DEC41B1');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($proof, false)['supervisorTaskAssignments']);
        $adminHeaders = $this->headers($admin);
        $newSession = $this->headers($admin);
        $selectedHeaders = $this->headers($selected);
        $otherHeaders = $this->headers($other);
        $root = '/api/mobile/v1/tasks';
        $taskPath = $root.'/'.$manifest['taskId'];
        $path = $taskPath.'/supervisor-assignment';
        $outside = $root.'/'.$manifest['otherTaskId'].'/supervisor-assignment';
        $account = $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->json('capabilities');
        $scopes = collect($account)->firstWhere('key', 'tasks.supervisor.assign')['scopes'];
        $this->assertCount(1, $scopes);
        $this->assertSame([$manifest['clientId'], $manifest['warehouseId']], [$scopes[0]['clientId'], $scopes[0]['warehouseId']]);
        $this->getJson($outside, $adminHeaders)->assertNotFound();
        $this->getJson($path, $selectedHeaders)->assertForbidden();
        $this->getJson($root.'?available=1', $selectedHeaders)->assertOk()->assertJsonFragment(['id' => $manifest['taskId']]);
        $this->getJson($root.'?available=1', $otherHeaders)->assertOk()->assertJsonFragment(['id' => $manifest['taskId']]);
        $options = $this->getJson($path.'?page=1', $adminHeaders)->assertOk()
            ->assertJsonPath('taskId', $manifest['taskId'])->assertJsonPath('version', $manifest['version'])
            ->assertJsonPath('assignable', true)->assertJsonPath('nextPage', null)->assertJsonCount(2, 'items')->json('items');
        $this->assertContains(['id' => $manifest['operatorId'], 'name' => $manifest['operatorName']], $options);
        $this->assertContains(['id' => $manifest['otherOperatorId'], 'name' => $manifest['otherOperatorName']], $options);

        $key = (string) Str::uuid();
        $body = ['version' => $manifest['version'], 'operatorId' => $manifest['operatorId']];
        $this->postJson($path, array_replace($body, ['version' => $manifest['version'] + 1]),
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertSame(0, $fixture->audit($proof, false)['supervisorTaskAssignmentAudits']);
        $receipt = $this->postJson($path, $body, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $receiptPath = $taskPath.'/supervisor-assignment-operations/'.$key;
        $this->getJson($receiptPath, $newSession)->assertOk()->assertExactJson($receipt)
            ->assertJsonPath('operatorId', $manifest['operatorId'])->assertJsonPath('taskId', $manifest['taskId'])
            ->assertJsonPath('version', $manifest['version'] + 1)->assertJsonPath('operationKey', $key);
        $this->getJson($receiptPath, $selectedHeaders)->assertForbidden();
        $this->postJson($path, $body, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($path, array_replace($body, ['operatorId' => $manifest['otherOperatorId']]),
            $newSession + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($path, $newSession)->assertOk()->assertJsonPath('assignable', false)->assertJsonCount(0, 'items');
        $this->getJson($root, $selectedHeaders)->assertOk()->assertJsonFragment(['id' => $manifest['taskId']]);
        $this->getJson($root, $otherHeaders)->assertOk()->assertJsonMissing(['id' => $manifest['taskId']]);
        $this->getJson($root.'?available=1', $otherHeaders)->assertOk()->assertJsonMissing(['id' => $manifest['taskId']]);
        $this->getJson($taskPath, $selectedHeaders)->assertOk()
            ->assertJsonPath('reference', $manifest['reference'])->assertJsonPath('status', 'pending')
            ->assertJsonPath('assignment.status', 'unclaimed')->assertJsonPath('assignment.id', null);
        $this->getJson($taskPath, $otherHeaders)->assertNotFound();

        $this->assertSame([
            'supervisorTaskAssignments' => 1, 'supervisorTaskAssignmentAudits' => 1,
            'supervisorTaskAssignedOperatorId' => $manifest['operatorId'], 'supervisorTaskAssignmentVersion' => $manifest['version'] + 1,
            'supervisorTaskAssignmentStatus' => 'pending', 'supervisorTaskAssignmentLeases' => 0, 'supervisorTaskAssignmentMovements' => 0,
        ], $fixture->audit($proof, true));
        $row = DB::table('operational_tasks')->where('id', $manifest['taskId']);
        $row->update(['assignment_id' => (string) Str::uuid()]);
        try {
            $fixture->audit($proof, true);
            $this->fail('El auditor debe rechazar cualquier adquisición de lease.');
        } catch (MobileSupervisorTaskAssignmentAuditException $exception) {
            $this->assertContains('primary.sin_lease', $exception->failedChecks);
        }
        $row->update(['assignment_id' => null]);

        $this->assertSame(['supervisorTaskAssignmentScopesRetired' => 4, 'supervisorTaskAssignmentClientsArchived' => 2], $fixture->close());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    public function test_reassignment_withdraws_the_previous_lease_and_keeps_the_receipt_draft(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.task_supervisor_reassignment' => true]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $previousOperator = $this->actor('almacen', Role::ALMACEN);
        $newOperator = $this->actor('almacen2', Role::ALMACEN);

        $fixture = new MobileSupervisorTaskAssignmentFixture('RL31DEC43B1', reassignment: true);
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertTrue($manifest['leaseActive']);
        $this->assertSame(1, $fixture->audit($proof, false)['supervisorTaskAssignmentLeases']);
        $adminHeaders = $this->headers($admin);
        $newSession = $this->headers($admin);
        $previousHeaders = $this->headers($previousOperator);
        $incomingHeaders = $this->headers($newOperator);
        $root = '/api/mobile/v1/tasks/';
        $taskPath = $root.$manifest['taskId'];
        $path = $taskPath.'/supervisor-reassignment';
        $foreignTask = $root.$manifest['otherTaskId'];
        $capabilities = $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->json('capabilities');
        $scopes = collect($capabilities)->firstWhere('key', 'tasks.supervisor.reassign')['scopes'];
        $this->assertCount(1, $scopes);
        $this->assertSame([$manifest['clientId'], $manifest['warehouseId']], [$scopes[0]['clientId'], $scopes[0]['warehouseId']]);
        $this->getJson($foreignTask.'/supervisor-reassignment', $adminHeaders)->assertNotFound();
        $this->getJson($path, $previousHeaders)->assertForbidden();
        $this->getJson($path, $adminHeaders)->assertOk()->assertJsonPath('version', $manifest['version'])
            ->assertJsonPath('leaseActive', true)->assertJsonPath('reassignable', true)
            ->assertJsonPath('currentOperatorId', $manifest['otherOperatorId'])
            ->assertJsonPath('currentOperatorName', $manifest['otherOperatorName'])
            ->assertJsonPath('items', [['id' => $manifest['operatorId'], 'name' => $manifest['operatorName']]]);

        $key = (string) Str::uuid();
        $body = ['version' => $manifest['version'], 'operatorId' => $manifest['operatorId'], 'reason' => $manifest['reason']];
        $this->postJson($path, array_replace($body, ['version' => $manifest['version'] - 1]),
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertSame(0, $fixture->audit($proof, false)['supervisorTaskAssignments']);
        $receipt = $this->postJson($path, $body, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $operation = '/supervisor-reassignment-operations/'.$key;
        $this->getJson($taskPath.$operation, $newSession)->assertOk()->assertExactJson($receipt)
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)
            ->assertJsonPath('previousOperatorId', $manifest['otherOperatorId'])->assertJsonPath('operatorId', $manifest['operatorId'])
            ->assertJsonPath('version', $manifest['version'] + 1)->assertJsonPath('status', 'pending')->assertJsonMissingPath('reason');
        $this->getJson($foreignTask.$operation, $newSession)->assertNotFound();
        $this->getJson($taskPath.$operation, $incomingHeaders)->assertForbidden();
        $this->postJson($path, $body, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($path, array_replace($body, ['reason' => 'Otro relevo']),
            $newSession + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($taskPath, $previousHeaders)->assertNotFound();
        $this->getJson($taskPath, $incomingHeaders)->assertOk()->assertJsonPath('status', 'pending')
            ->assertJsonPath('assignment.status', 'unclaimed')->assertJsonPath('assignment.id', null);
        $this->assertSame([
            'supervisorTaskAssignments' => 1, 'supervisorTaskAssignmentAudits' => 1,
            'supervisorTaskAssignedOperatorId' => $manifest['operatorId'], 'supervisorTaskAssignmentVersion' => $manifest['version'] + 1,
            'supervisorTaskAssignmentStatus' => 'pending', 'supervisorTaskAssignmentLeases' => 0, 'supervisorTaskAssignmentMovements' => 0,
            'supervisorTaskPreviousOperatorId' => $manifest['otherOperatorId'],
        ], $fixture->audit($proof, true));
        $this->assertSame(['supervisorTaskAssignmentScopesRetired' => 4, 'supervisorTaskAssignmentClientsArchived' => 2], $fixture->close());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_pallets', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
    }

    private function actor(string $name, string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['email' => $name.'@mobile-lab.test']);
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
