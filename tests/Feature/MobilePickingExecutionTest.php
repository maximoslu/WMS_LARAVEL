<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\PickingWave;
use App\Models\Role;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\GuidedPicking;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\GuidedPickingFixture;
use Tests\Support\MobilePickingLabFixture;
use Tests\Support\MobilePickingReleaseFixture;
use Tests\TestCase;

final class MobilePickingExecutionTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/picking';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.picking_planning' => true, 'mobile.picking_detail' => true, 'mobile.picking_confirm' => true, 'wms.picking_laboratory' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach (['administracion' => Role::ADMINISTRACION, 'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'active' => true,
            ]);
        }
    }

    public function test_one_full_reserved_step_is_confirmed_once_and_closed_into_packing_with_recoverable_receipts(): void
    {
        [, $run, $fixture] = $this->fixture();
        $path = self::API.'/'.$run->id;
        $first = $this->headers('almacen');
        $newFamily = $this->headers('almacen');
        $other = $this->headers('almacen2');
        $this->getJson($path.'/execution', $other)->assertNotFound();
        $this->getJson($path.'/execution', $first)->assertOk()->assertJsonPath('phase', 'claim')->assertJsonPath('plannedUnits', 9);
        $assignment = $this->issue($run, $first);
        $this->getJson($path.'/execution', $first)->assertOk()->assertJsonPath('phase', 'instructed');
        $this->postJson($path.'/assignment/renew', ['assignmentId' => $assignment], $newFamily)->assertConflict();
        $this->postJson($path.'/assignment/renew', ['assignmentId' => $assignment], $first)->assertOk()->assertJsonPath('id', $assignment);
        $key = (string) Str::uuid();
        $version = $run->task()->value('version');
        $observation = $this->observation($run);
        $reservation = StockReservation::query()->where('merchandise_request_id', $run->merchandise_request_id)->sole();
        $stock = $reservation->batch->fresh()->getRawOriginal();
        $ledger = InventoryMovement::query()->count();

        $this->command($run, $first, $assignment, 'confirm', array_replace($observation, ['quantityUnits' => 8]), $key)->assertUnprocessable();
        $this->command($run, $first, $assignment, 'confirm', array_replace($observation, ['location' => 'INCORRECTA']), $key)->assertUnprocessable();
        $this->command($run, $newFamily, $assignment, 'confirm', $observation, $key)->assertConflict()->assertJsonPath('code', 'picking_assignment_unavailable');
        $proof = $this->command($run, $first, $assignment, 'confirm', $observation, $key)
            ->assertOk()->assertJsonPath('pickedUnits', 9)->assertJsonPath('packingJobId', null)->json();
        $this->command($run, $first, $assignment, 'confirm', $observation, $key, $version)->assertOk()->assertExactJson($proof);
        $this->command($run, $first, $assignment, 'confirm', $observation, (string) Str::uuid(), $version)->assertConflict();
        $this->getJson($path.'/operations/'.$key, $newFamily)->assertOk()->assertExactJson($proof);
        $this->getJson($path.'/operations/'.$key, $other)->assertNotFound();
        $this->assertSame(1, $run->task->events()->where('action', 'confirm_step')->count());

        $run->task()->update(['assignment_expires_at' => now()->subSecond()]);
        $newAssignment = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => $run->task()->value('version')], $newFamily + ['Idempotency-Key' => $newAssignment])
            ->assertOk()->assertJsonPath('action', 'acquire');
        $closeKey = (string) Str::uuid();
        $close = $this->command($run, $newFamily, $newAssignment, 'close', key: $closeKey)->assertOk()
            ->assertJsonPath('taskStatus', 'closed')->json();
        $job = DB::table('packing_jobs')->where('preparation_key', $run->preparation_uuid)->sole();
        $this->assertSame((string) $job->id, $close['packingJobId']);
        $this->assertSame(9, json_decode($job->lines, true, flags: JSON_THROW_ON_ERROR)[0]['quantity']);
        $this->getJson($path.'/operations/'.$closeKey, $newFamily)->assertOk()->assertExactJson($close);
        $this->getJson('/api/mobile/v1/me', $newFamily)->assertOk()->assertJsonFragment(['key' => 'picking.execute'])
            ->assertJsonMissing(['key' => 'picking.read'])->assertJsonMissing(['key' => 'picking.detail']);
        $this->assertSame(9, $reservation->fresh()->remaining_units);
        $this->assertSame($stock, $reservation->batch()->firstOrFail()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', $ledger);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertSame([
            'pickingExecutions' => 1, 'pickingConfirmationReceipts' => 1, 'pickingExecutionReservedUnits' => 9,
            'pickingJobsCreated' => 1, 'pickingExecutionStockMoves' => 0, 'pickingExecutionDispatches' => 0,
        ], $fixture->auditExecution());
        $this->assertSame(['pickingExecutionScopesRetired' => 3, 'pickingExecutionArchived' => true], $fixture->close());
        $this->assertSame(9, $reservation->fresh()->remaining_units);
        $this->assertDatabaseCount('packing_jobs', 1);
    }

    public function test_an_expired_issued_step_stays_for_review_and_does_not_release_stock(): void
    {
        [, $run] = $this->fixture();
        $first = $this->headers('almacen');
        $later = $this->headers('almacen');
        $path = self::API.'/'.$run->id;
        $assignment = $this->issue($run, $first);
        $run->task()->update(['assignment_expires_at' => now()->subSecond()]);
        $this->getJson($path.'/execution', $later)->assertOk()->assertJsonPath('phase', 'review_required');
        $this->postJson($path.'/assignment', ['version' => $run->task()->value('version')], $later + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'picking_review_required');
        $this->command($run, $later, $assignment, 'confirm', $this->observation($run))->assertConflict();
        $this->assertSame(OperationalTask::IN_PROGRESS, $run->task->steps()->sole()->status);
        $this->assertNull($run->lines()->sole()->picked_units);
        $this->assertSame(9, $run->lines()->sole()->reservation->remaining_units);
        $this->assertDatabaseCount('packing_jobs', 0);
    }

    public function test_releases_only_the_unstarted_simple_picking_lease_and_recovers_its_receipt_after_a_new_assignment(): void
    {
        [$manifest, $run] = $this->fixture();
        $path = self::API.'/'.$run->id;
        $actor = $this->headers('almacen');
        $otherFamily = $this->headers('almacen');
        $control = $this->headers('almacen2');
        $admin = $this->headers('administracion');
        $step = $run->task->steps()->sole();
        $line = $run->lines()->sole();
        $reservation = $line->reservation;
        $stock = $reservation->batch->getRawOriginal();
        $hold = $reservation->getRawOriginal();
        $inventory = InventoryMovement::query()->count();
        $task = $run->task;
        $assignment = (string) Str::uuid();
        $key = (string) Str::uuid();

        $this->getJson($path.'/release-context', $actor)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonMissing(['key' => 'picking.release']);
        config(['mobile.variant' => 'grouped', 'mobile.picking_release' => true]);
        $this->getJson($path.'/release-context', $actor)->assertConflict();
        $this->getJson($path.'/release-context', $admin)->assertForbidden();
        $this->getJson($path.'/release-context', $control)->assertNotFound();
        $this->postJson($path.'/assignment', ['version' => 2], $actor + ['Idempotency-Key' => $assignment])->assertOk()->assertJsonPath('version', 3);
        $expected = [
            'runId' => (string) $run->id, 'taskId' => (string) $task->id, 'stepId' => (string) $step->id,
            'clientId' => $manifest['pickingClientId'], 'warehouseId' => $manifest['pickingWarehouseId'],
            'taskStatus' => 'pending', 'stepStatus' => 'pending',
        ];
        $this->getJson($path.'/release-context', $actor)->assertOk()->assertExactJson($expected + ['version' => 3, 'assignmentId' => $assignment]);
        $this->getJson($path.'/release-context', $otherFamily)->assertConflict()->assertJsonPath('code', 'picking_assignment_unavailable');
        $body = ['version' => 3, 'assignmentId' => $assignment, 'reason' => 'Reposición no necesaria'];
        $writer = $actor + ['Idempotency-Key' => $key];
        $this->postJson($path.'/release', array_replace($body, ['reason' => '   ']), $writer)->assertUnprocessable();
        $this->postJson($path.'/release', array_replace($body, ['version' => '3']), $writer)->assertUnprocessable();
        $this->postJson($path.'/release', array_replace($body, ['version' => 2]), $writer)->assertConflict();
        $this->postJson($path.'/release', $body, $otherFamily + ['Idempotency-Key' => $key])->assertConflict();

        $proof = $this->postJson($path.'/release', $body, $writer)->assertOk()->assertJsonFragment($expected)
            ->assertJsonPath('version', 4)->assertJsonPath('correlationId', $key)->assertJsonMissingPath('reason')
            ->assertJsonMissingPath('assignmentId')->json();
        $this->postJson($path.'/release', $body, $writer)->assertOk()->assertExactJson($proof);
        $this->postJson($path.'/release', array_replace($body, ['reason' => 'Otra intención']), $writer)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/release', $body, $otherFamily + ['Idempotency-Key' => $key])->assertConflict();
        $receiptPath = $path.'/release-operations/'.$key;
        $this->getJson($receiptPath, $otherFamily)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $control)->assertNotFound();
        $this->getJson($receiptPath, $admin)->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $otherFamily)->assertOk()->assertJsonFragment(['key' => 'picking.release'])
            ->assertJsonMissing(['key' => 'picking.read']);
        $task->refresh();
        $this->assertSame(OperationalTask::PENDING, $task->status);
        $this->assertNull($task->assignee_id);
        $this->assertNull($task->assignment_id);
        $this->assertNull($task->assignment_expires_at);
        $this->assertNull($task->assignment_session_hash);
        $this->assertSame(1, $task->events()->where('action', 'release')->count());
        $this->assertSame($step->getRawOriginal(), $step->fresh()->getRawOriginal());
        $this->assertSame($line->getRawOriginal(), $line->fresh()->getRawOriginal());

        $owner = User::query()->where('email', 'almacen2@mobile-lab.test')->sole();
        app(TaskCommands::class)->execute(User::query()->where('email', 'administracion@mobile-lab.test')->sole(), $task->id, [
            'action' => 'assign', 'assignee_id' => $owner->id, 'version' => 4, 'operation_key' => (string) Str::uuid(),
        ]);
        $this->postJson($path.'/assignment', ['version' => 5], $control + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('version', 6)->assertJsonPath('taskStatus', 'pending');
        $this->getJson($receiptPath, $otherFamily)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $control)->assertNotFound();
        OperationalTaskScope::query()->where('client_id', $task->client_id)
            ->where('user_id', User::query()->where('email', 'almacen@mobile-lab.test')->value('id'))->update(['enabled' => false]);
        $this->getJson($receiptPath, $otherFamily)->assertForbidden();
        $this->assertSame($hold, $reservation->fresh()->getRawOriginal());
        $this->assertSame($stock, $reservation->batch->fresh()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', $inventory);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('packing_jobs', 0);
    }

    public function test_picking_release_refuses_an_expired_lease_or_started_physical_task_and_preserves_a_failed_receipt(): void
    {
        [, $run] = $this->fixture();
        config(['mobile.variant' => 'grouped', 'mobile.picking_release' => true]);
        $actor = $this->headers('almacen');
        $path = self::API.'/'.$run->id;
        $assignment = (string) Str::uuid();
        $key = (string) Str::uuid();
        $writer = $actor + ['Idempotency-Key' => $key];
        $body = ['version' => 3, 'assignmentId' => $assignment, 'reason' => 'Devolver la toma'];
        $this->postJson($path.'/assignment', ['version' => 2], $actor + ['Idempotency-Key' => $assignment])->assertOk();
        $run->task()->update(['assignment_expires_at' => now()->subSecond()]);
        $this->postJson($path.'/release', $body, $writer)->assertConflict()->assertJsonPath('code', 'picking_assignment_unavailable');
        $run->task()->update(['assignment_expires_at' => now()->addMinute()]);
        $failReceipt = true;
        DB::listen(static function (QueryExecuted $query) use (&$failReceipt): void {
            if ($failReceipt && str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: release receipt insert failed');
            }
        });
        $this->postJson($path.'/release', $body, $writer)->assertInternalServerError();
        $failReceipt = false;
        $this->getJson($path.'/release-context', $actor)->assertOk()->assertJsonPath('assignmentId', $assignment)->assertJsonPath('version', 3);
        $this->getJson($path.'/release-operations/'.$key, $actor)->assertNotFound();
        $this->command($run, $actor, $assignment, 'start')->assertOk();
        $this->getJson($path.'/release-context', $actor)->assertConflict();
        $this->command($run, $actor, $assignment, 'issue')->assertOk();
        $this->postJson($path.'/release', array_replace($body, ['version' => 5]), $writer)->assertConflict();
        $this->assertSame(0, $run->task->events()->where('action', 'release')->count());
        $this->assertSame($assignment, $run->task()->value('assignment_id'));
        $this->assertSame(9, $run->lines()->sole()->reservation->remaining_units);
        $this->assertDatabaseCount('packing_jobs', 0);
    }

    public function test_picking_release_fixture_audits_the_same_reservation_and_retires_both_scope_pairs(): void
    {
        $fixture = new MobilePickingReleaseFixture('RL310C0791');
        config([
            'mobile.variant' => 'grouped', 'mobile.picking_release' => true,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $manifest = $fixture->seed();
        $baseline = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($baseline, false)['pickingReleaseReceipts']);
        $actor = $this->headers('almacen');
        $control = $this->headers('almacen2');
        $path = self::API.'/'.$manifest['runId'];
        $assignment = (string) Str::uuid();
        $key = (string) Str::uuid();
        $this->getJson(self::API.'/'.$manifest['otherRunId'].'/execution', $actor)->assertNotFound();
        $this->getJson(self::API.'/'.$manifest['otherRunId'].'/execution', $control)->assertOk()->assertJsonPath('version', 2);
        $this->postJson($path.'/assignment', ['version' => $manifest['initialVersion']], $actor + ['Idempotency-Key' => $assignment])->assertOk();
        $this->getJson($path.'/release-context', $actor)->assertOk()->assertJsonPath('version', 3)
            ->assertJsonPath('stepId', $manifest['stepId']);
        $release = $this->postJson($path.'/release', ['version' => 3, 'assignmentId' => $assignment, 'reason' => $manifest['reason']],
            $actor + ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('version', 4)->json();
        $this->getJson($path.'/release-operations/'.$key, $this->headers('almacen'))->assertOk()->assertExactJson($release);
        $this->getJson($path.'/release-operations/'.$key, $control)->assertNotFound();
        $this->assertSame(1, $fixture->audit($baseline, true)['pickingReleaseReceipts']);
        $this->assertSame([
            'pickingReleaseScopesRetired' => 5, 'pickingReleaseClientsArchived' => 2, 'pickingReleaseWarehousesRetired' => 2,
        ], $fixture->close());
    }

    public function test_picking_release_excludes_wave_work_and_never_projects_a_web_release_as_a_mobile_receipt(): void
    {
        [, $run] = $this->fixture();
        config(['mobile.variant' => 'grouped', 'mobile.picking_release' => true]);
        $actor = $this->headers('almacen');
        $path = self::API.'/'.$run->id;
        $assignment = (string) Str::uuid();
        $key = (string) Str::uuid();
        $this->postJson($path.'/assignment', ['version' => 2], $actor + ['Idempotency-Key' => $assignment])->assertOk();
        $task = $run->task()->sole();
        $pickingWave = PickingWave::query()->create([
            'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id, 'created_by' => $task->created_by,
            'consolidation_location_id' => $run->lines()->sole()->plan['location_id'], 'operation_key' => (string) Str::uuid(),
            'fingerprint' => str_repeat('a', 64), 'cutoff_date' => today()->toDateString(),
            'starting_zone' => 'PICK-A', 'cart' => 'CARRO SINTETICO', 'capacity' => 1,
        ]);
        $pickingWave->orders()->create(['guided_picking_id' => $run->id, 'tote' => 'CUB-SINTETICA-01']);
        $this->getJson($path.'/release-context', $actor)->assertNotFound();
        $this->postJson($path.'/release', ['version' => 3, 'assignmentId' => $assignment, 'reason' => 'Toma en oleada'],
            $actor + ['Idempotency-Key' => $key])->assertNotFound();
        $this->assertSame($assignment, $task->fresh()->assignment_id);
        $this->assertSame(0, $task->events()->where('action', 'release')->count());

        app(TaskCommands::class)->execute(User::query()->findOrFail($task->assignee_id), $task->id, [
            'action' => 'release', 'version' => 3, 'assignment_id' => $assignment, 'operation_key' => $key,
            'reason' => 'Control sintético del comando Web',
        ], $task->assignment_session_hash);
        $this->assertSame(1, $task->events()->where('action', 'release')->count());
        $this->getJson($path.'/release-operations/'.$key, $actor)->assertNotFound();
    }

    public function test_losing_the_receipt_write_rolls_back_confirmation_and_keeps_that_step_recoverable(): void
    {
        [, $run] = $this->fixture();
        $actor = $this->headers('almacen');
        $assignment = $this->issue($run, $actor);
        $key = (string) Str::uuid();
        $failReceipt = true;
        DB::listen(static function (QueryExecuted $query) use (&$failReceipt): void {
            if ($failReceipt && str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: task receipt insert failed');
            }
        });
        $this->command($run, $actor, $assignment, 'confirm', $this->observation($run), $key)->assertInternalServerError();
        $this->assertNull($run->lines()->sole()->picked_units);
        $this->assertSame(OperationalTask::IN_PROGRESS, $run->task->steps()->sole()->status);
        $this->assertSame(0, $run->task->events()->where('action', 'confirm_step')->count());
        $failReceipt = false;
        $this->command($run, $actor, $assignment, 'confirm', $this->observation($run), $key)->assertOk();
        $this->assertSame(1, $run->task->events()->where('action', 'confirm_step')->count());
    }

    public function test_flags_packing_profile_reservation_and_single_line_are_all_required(): void
    {
        [$fixture, $run] = $this->fixture();
        $header = $this->headers('almacen');
        $path = self::API.'/'.$run->id;
        config(['mobile.picking_confirm' => false]);
        $this->getJson($path.'/execution', $header)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $header)->assertOk()->assertJsonMissing(['key' => 'picking.execute']);
        config(['mobile.picking_confirm' => true]);
        DB::table('packing_profiles')->where('client_id', $fixture['pickingClientId'])->update(['enabled' => false]);
        $this->getJson($path.'/execution', $header)->assertNotFound();
        DB::table('packing_profiles')->where('client_id', $fixture['pickingClientId'])->update(['enabled' => true]);
        $run->lines()->sole()->reservation->update(['expires_at' => now()->subSecond()]);
        $this->postJson($path.'/assignment', ['version' => $run->task()->value('version')], $header + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'picking_reservation_unavailable');

        $multi = GuidedPickingFixture::make();
        $multiRun = app(GuidedPicking::class)->create(
            $multi['admin'], $multi['order']->id, $multi['warehouse']->id, $multi['operator']->id, (string) Str::uuid(),
        );
        DB::table('packing_profiles')->insert(['client_id' => $multi['client']->id, 'warehouse_id' => $multi['warehouse']->id, 'enabled' => true]);
        $this->getJson(self::API.'/'.$multiRun->id.'/execution', $this->userHeaders($multi['operator']))->assertNotFound();
        $this->assertDatabaseCount('packing_jobs', 0);
    }

    public function test_a_positive_shortage_commits_once_and_recovers_without_releasing_reservation_or_routing_to_packing(): void
    {
        $shortageFixture = new MobilePickingLabFixture('RL30DEC32F7', shortage: true);
        $fixture = $shortageFixture->seed();
        $run = GuidedPickingRun::query()->findOrFail($fixture['pickingId']);
        $this->assertSame(0, $shortageFixture->auditShortage($fixture['pickingShortageAuditSha256'], false)['pickingShortageReceipts']);
        config(['mobile.picking_shortage' => true]);
        $actor = $this->headers('almacen');
        $newFamily = $this->headers('almacen');
        $other = $this->headers('almacen2');
        $path = self::API.'/'.$run->id;
        $assignment = $this->issue($run, $actor);
        $version = $run->task()->value('version');
        $line = $run->lines()->sole();
        $reservation = $line->reservation;
        $hold = $reservation->getRawOriginal();
        $stock = $reservation->batch()->firstOrFail()->getRawOriginal();
        $ledger = InventoryMovement::query()->count();
        $order = $run->order()->firstOrFail()->getRawOriginal();
        $key = (string) Str::uuid();
        $receiptPath = $path.'/shortage-operations/'.$key;
        $body = array_replace($this->observation($run), [
            'assignmentId' => $assignment, 'version' => $version, 'quantityUnits' => 6, 'reason' => '  Solo seis unidades encontradas  ',
        ]);
        $writer = $actor + ['Idempotency-Key' => $key];

        $this->getJson($receiptPath, $newFamily)->assertNotFound();
        $this->postJson($path.'/shortages', $body, $newFamily + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'picking_assignment_unavailable');
        $this->postJson($path.'/shortages', $body, $other + ['Idempotency-Key' => $key])->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonFragment(['key' => 'picking.shortage'])
            ->assertJsonFragment(['clientId' => $fixture['pickingClientId'], 'warehouseId' => $fixture['pickingWarehouseId']]);

        $first = $this->postJson($path.'/shortages', $body, $writer)->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('runId', (string) $run->id)
            ->assertJsonPath('taskId', (string) $run->operational_task_id)->assertJsonPath('stepId', (string) $line->operational_task_step_id)
            ->assertJsonPath('version', $version + 1)->assertJsonPath('pickedUnits', 6)->assertJsonPath('missingUnits', 3)
            ->assertJsonPath('shortageReference', 'PICK-SHORT-'.$line->id)->assertJsonPath('correlationId', $key)->json();
        $this->postJson($path.'/shortages', $body, $writer)->assertOk()->assertExactJson($first);
        $this->postJson($path.'/shortages', array_replace($body, ['reason' => 'Motivo diferente']), $writer)->assertConflict();
        $this->postJson($path.'/shortages', $body, $actor + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($path.'/operations/'.$key, $actor)->assertNotFound();
        $this->getJson($receiptPath, $other)->assertNotFound();
        $this->command($run, $actor, $assignment, 'close')->assertConflict()->assertJsonPath('code', 'picking_review_required');
        $this->postJson($path.'/assignment/renew', ['assignmentId' => $assignment], $actor)
            ->assertConflict()->assertJsonPath('code', 'picking_review_required');

        $run->task()->update(['assignment_expires_at' => now()->subSecond()]);
        $this->postJson($path.'/shortages', $body, $writer)->assertConflict()->assertJsonPath('code', 'picking_assignment_unavailable');
        $this->getJson($receiptPath, $newFamily)->assertOk()->assertExactJson($first);
        $this->getJson($path.'/execution', $newFamily)->assertOk()->assertJsonPath('phase', 'review_required');
        $this->postJson($path.'/assignment', ['version' => $version + 1], $newFamily + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'picking_review_required');
        $this->assertSame(OperationalTask::IN_PROGRESS, $run->task()->value('status'));
        $this->assertSame(6, $line->fresh()->picked_units);
        $this->assertSame(1, $run->task->events()->where('action', 'confirm_step')->count());
        $this->assertDatabaseCount('guided_picking_shortages', 1);
        $this->assertDatabaseHas('guided_picking_shortages', [
            'guided_picking_line_id' => $line->id, 'missing_units' => 3, 'reason' => 'Solo seis unidades encontradas',
            'confirmed_by' => $run->task->assignee_id, 'released_units' => 0,
        ]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'operational_task_confirm_step', 'correlation_id' => $key]);
        $this->assertSame($order, $run->order()->firstOrFail()->getRawOriginal());
        $this->assertSame($hold, $reservation->fresh()->getRawOriginal());
        $this->assertSame($stock, $reservation->batch()->firstOrFail()->getRawOriginal());
        $this->assertDatabaseCount('inventory_movements', $ledger);
        $this->assertDatabaseCount('packing_jobs', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);

        $proof = $shortageFixture->auditShortage($fixture['pickingShortageAuditSha256'], true);
        $this->assertSame([
            'pickingShortageReceipts' => 1, 'pickingShortageRows' => 1, 'pickingShortageReview' => true,
            'pickingShortagePickedUnits' => 6, 'pickingShortageMissingUnits' => 3,
            'pickingShortageReservedUnits' => 9, 'pickingShortageStockMoves' => 0,
            'pickingShortagePackingJobs' => 0, 'pickingShortageDispatches' => 0,
        ], $proof);
        (new MobilePickingLabFixture('RL30DEC32F8', execute: true))->seed();
        $scope = OperationalTaskScope::query()->where('user_id', $run->task->assignee_id)
            ->where('client_id', $fixture['pickingClientId'])->where('warehouse_id', $fixture['pickingWarehouseId'])->sole();
        $scope->update(['enabled' => false]);
        $this->getJson($receiptPath, $newFamily)->assertNotFound();
        $scope->update(['enabled' => true]);

        $this->assertSame(['pickingShortageScopesRetired' => 3, 'pickingShortageArchived' => true], $shortageFixture->close());
        $this->assertSame($hold, $reservation->fresh()->getRawOriginal());
        $this->assertSame(OperationalTask::IN_PROGRESS, $run->task()->value('status'));
    }

    public function test_shortage_fixture_uses_its_own_run_and_detects_a_changed_reservation(): void
    {
        [$execution] = $this->fixture();
        $shortage = new MobilePickingLabFixture('RL30DEC32F7', shortage: true);
        $fixture = $shortage->seed();
        $this->assertNotSame($execution['pickingId'], $fixture['pickingId']);
        $this->assertNotSame($execution['pickingClientId'], $fixture['pickingClientId']);
        $this->assertStringEndsWith('-PICK-EXEC', $execution['pickingSku']);
        $this->assertStringEndsWith('-PICK-SHORT', $fixture['pickingSku']);
        $run = GuidedPickingRun::query()->findOrFail($fixture['pickingId']);
        $run->lines()->sole()->reservation->update(['remaining_units' => 8]);
        $this->expectExceptionMessage('El faltante sintético alteró el perímetro');
        $shortage->auditShortage($fixture['pickingShortageAuditSha256'], false);
    }

    public function test_shortage_is_closed_by_default_and_rejects_bad_scans_empty_reason_or_non_partial_quantities(): void
    {
        [, $run] = $this->fixture();
        $actor = $this->headers('almacen');
        $path = self::API.'/'.$run->id;
        $assignment = $this->issue($run, $actor);
        $version = $run->task()->value('version');
        $key = (string) Str::uuid();
        $headers = $actor + ['Idempotency-Key' => $key];
        $input = array_replace($this->observation($run), [
            'assignmentId' => $assignment, 'version' => $version, 'quantityUnits' => 4, 'reason' => 'Faltan unidades',
        ]);

        $this->postJson($path.'/shortages', $input, $headers)->assertNotFound();
        $this->getJson($path.'/shortage-operations/'.$key, $actor)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonMissing(['key' => 'picking.shortage']);
        config(['mobile.picking_shortage' => true]);
        $this->postJson($path.'/shortages', $input, $this->headers('administracion') + ['Idempotency-Key' => $key])->assertForbidden();
        foreach ([
            ['quantityUnits' => 0], ['quantityUnits' => 9], ['quantityUnits' => '4'],
            ['article' => 'SKU-INCORRECTO'], ['location' => 'UBICACION-INCORRECTA'], ['lot' => null], ['lot' => 'LOTE-INCORRECTO'],
            ['reason' => '   '], ['reason' => str_repeat('a', 1001)], ['reason' => null], ['serials' => []],
        ] as $invalid) {
            $this->postJson($path.'/shortages', array_replace($input, $invalid), $headers)->assertUnprocessable();
        }
        $this->postJson($path.'/shortages', array_replace($input, ['reason' => str_repeat('🧪', 1000)]), $headers)->assertStatus(413);
        $this->postJson($path.'/shortages', array_replace($input, ['version' => $version - 1]), $headers)->assertConflict();
        $this->command($run, $actor, $assignment, 'confirm', ['quantityUnits' => 4] + $this->observation($run))->assertUnprocessable();
        $this->assertDatabaseCount('guided_picking_shortages', 0);
        $this->assertNull($run->lines()->sole()->picked_units);
        $this->assertSame($version, $run->task()->value('version'));

        $this->command($run, $actor, $assignment, 'confirm', $this->observation($run), $key)->assertOk();
        $this->getJson($path.'/shortage-operations/'.$key, $actor)->assertNotFound();
    }

    public function test_shortage_rolls_back_if_its_canonical_receipt_fails(): void
    {
        [, $run] = $this->fixture();
        config(['mobile.picking_shortage' => true]);
        $actor = $this->headers('almacen');
        $path = self::API.'/'.$run->id;
        $assignment = $this->issue($run, $actor);
        $version = $run->task()->value('version');
        $key = (string) Str::uuid();
        $headers = $actor + ['Idempotency-Key' => $key];
        $input = array_replace($this->observation($run), [
            'assignmentId' => $assignment, 'version' => $version, 'quantityUnits' => 4, 'reason' => 'Faltan unidades',
        ]);
        $failReceipt = true;
        DB::listen(static function (QueryExecuted $query) use (&$failReceipt): void {
            if ($failReceipt && str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: shortage receipt insert failed');
            }
        });

        $this->postJson($path.'/shortages', $input, $headers)->assertInternalServerError();
        $this->getJson($path.'/shortage-operations/'.$key, $actor)->assertNotFound();
        $this->assertSame($version, $run->task()->value('version'));
        $this->assertNull($run->lines()->sole()->picked_units);
        $this->assertDatabaseCount('guided_picking_shortages', 0);
        $this->assertDatabaseCount('packing_jobs', 0);
        $failReceipt = false;
        $this->postJson($path.'/shortages', $input, $headers)->assertOk()->assertJsonPath('missingUnits', 5);
        $this->assertDatabaseCount('guided_picking_shortages', 1);
    }

    private function fixture(): array
    {
        $fixture = new MobilePickingLabFixture('RL30DEC32F7', execute: true);
        $manifest = $fixture->seed();

        return [$manifest, GuidedPickingRun::query()->findOrFail($manifest['pickingId']), $fixture];
    }

    private function issue(GuidedPickingRun $run, array $headers): string
    {
        $key = (string) Str::uuid();
        $this->postJson(self::API.'/'.$run->id.'/assignment', ['version' => $run->task()->value('version')], $headers + ['Idempotency-Key' => $key])
            ->assertOk();
        $this->command($run, $headers, $key, 'start')->assertOk();
        $this->command($run, $headers, $key, 'issue')->assertOk();

        return $key;
    }

    private function command(GuidedPickingRun $run, array $headers, string $assignment, string $action, array $fields = [], ?string $key = null, ?int $version = null): TestResponse
    {
        return $this->postJson(self::API.'/'.$run->id.'/actions', [
            'assignmentId' => $assignment, 'action' => $action, 'version' => $version ?? $run->task()->value('version'),
        ] + $fields, $headers + ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function observation(GuidedPickingRun $run): array
    {
        $line = $run->lines()->sole();

        return [
            'quantityUnits' => $line->planned_units, 'article' => $line->plan['sku'],
            'location' => $line->plan['location'], 'lot' => $line->plan['lot'],
        ];
    }

    private function headers(string $name): array
    {
        return $this->userHeaders(User::query()->where('email', $name.'@mobile-lab.test')->sole());
    }

    private function userHeaders(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
