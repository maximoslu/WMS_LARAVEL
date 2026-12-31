<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GuidedPickingRun;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\PackingStation;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\MobilePickingLabFixture;
use Tests\TestCase;

final class MobilePickingMultiTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/picking/';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mobile.picking_planning' => true, 'mobile.picking_detail' => true, 'mobile.picking_confirm' => true,
            'mobile.picking_multi' => true, 'mobile.picking_shortage' => true, 'wms.picking_laboratory' => true,
        ]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach (['administracion' => Role::ADMINISTRACION, 'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $name.'@mobile-lab.test', 'active' => true,
            ]);
        }
    }

    public function test_two_complete_steps_in_order_recover_first_response_and_create_only_one_job_on_close(): void
    {
        [$fixture, $manifest, $run] = $this->fixture();
        [$first, $second] = $manifest['pickingMultiSteps'];
        $this->assertSame([9, 4], [$first['units'], $second['units']]);
        $this->assertSame(['pickingMultiConfirmedSteps' => 0], $fixture->auditMulti($manifest['pickingMultiAuditSha256'], false));
        $path = self::API.$run->id;
        $actor = $this->headers('almacen');
        $newFamily = $this->headers('almacen');
        $other = $this->headers('almacen2');
        $this->getJson($path.'/execution', $actor)->assertNotFound();
        $this->getJson($path.'/multi-execution', $other)->assertNotFound();
        $this->getJson($path.'/multi-execution', $this->headers('administracion'))->assertForbidden();
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonFragment(['key' => 'picking.execute.multi'])
            ->assertJsonFragment(['clientId' => $manifest['pickingClientId'], 'warehouseId' => $manifest['pickingWarehouseId']]);
        $this->getJson($path.'/multi-execution', $actor)->assertOk()->assertJsonPath('phase', 'claim')
            ->assertJsonPath('position', 1)->assertJsonPath('stepId', $first['stepId'])->assertJsonPath('totalSteps', 2);
        $assignment = $this->acquire($run, $actor);
        $this->command($run, $actor, $assignment, 'start')->assertOk()->assertJsonPath('stepId', null);
        $this->command($run, $actor, $assignment, 'issue', ['stepId' => $second['stepId']])->assertConflict();
        $this->command($run, $actor, $assignment, 'issue', ['stepId' => $first['stepId']])->assertOk()
            ->assertJsonPath('stepId', $first['stepId'])->assertJsonPath('packingJobId', null);
        $this->command($run, $actor, $assignment, 'issue', ['stepId' => $second['stepId']])->assertConflict();
        $this->command($run, $actor, $assignment, 'confirm', $this->observation($second))->assertConflict();
        $this->command($run, $actor, $assignment, 'confirm', ['quantityUnits' => 8] + $this->observation($first))->assertUnprocessable();
        $this->command($run, $actor, $assignment, 'confirm', ['lot' => $second['lot']] + $this->observation($first))->assertUnprocessable();
        $version = $run->task()->value('version');
        $this->postJson($path.'/shortages', [
            'assignmentId' => $assignment, 'version' => $version, 'quantityUnits' => 8, 'reason' => 'Falta una unidad',
            'article' => $first['article'], 'location' => $first['location'], 'lot' => $first['lot'],
        ], $actor + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $key = (string) Str::uuid();
        $this->getJson($path.'/multi-operations/'.$key, $newFamily)->assertNotFound();
        $proof = $this->command($run, $actor, $assignment, 'confirm', $this->observation($first), $key)->assertOk()
            ->assertJsonPath('version', $version + 1)->assertJsonPath('stepId', $first['stepId'])
            ->assertJsonPath('pickedUnits', 9)->assertJsonPath('packingJobId', null)->json();
        $this->getJson($path.'/multi-operations/'.$key, $newFamily)->assertOk()->assertExactJson($proof);
        $this->getJson($path.'/operations/'.$key, $actor)->assertNotFound();
        $this->getJson($path.'/multi-operations/'.$key, $other)->assertNotFound();
        $this->command($run, $actor, $assignment, 'confirm', $this->observation($first), $key, $version)->assertOk()->assertExactJson($proof);
        $this->command($run, $actor, $assignment, 'confirm', $this->observation($second), $key, $version)->assertConflict();
        $this->command($run, $actor, $assignment, 'close')->assertConflict();
        $this->assertDatabaseCount('packing_jobs', 0);
        $this->getJson($path.'/multi-execution', $actor)->assertOk()->assertJsonPath('phase', 'issue')
            ->assertJsonPath('confirmedSteps', 1)->assertJsonPath('position', 2)->assertJsonPath('stepId', $second['stepId']);
        $this->getJson($path.'/multi-execution', $newFamily)->assertOk()->assertJsonPath('phase', 'busy');
        $this->expire($run);
        $this->getJson($path.'/multi-execution', $newFamily)->assertOk()->assertJsonPath('phase', 'claim');
        $newAssignment = $this->acquire($run, $newFamily);
        $this->postJson($path.'/multi-assignment/renew', ['assignmentId' => $newAssignment], $actor)->assertConflict();
        $this->postJson($path.'/multi-assignment/renew', ['assignmentId' => $newAssignment], $newFamily)->assertOk();
        $this->command($run, $newFamily, $newAssignment, 'issue', ['stepId' => $second['stepId']])->assertOk();
        $this->command($run, $newFamily, $newAssignment, 'confirm', $this->observation($second))->assertOk()
            ->assertJsonPath('stepId', $second['stepId'])->assertJsonPath('pickedUnits', 4)->assertJsonPath('packingJobId', null);
        $this->getJson($path.'/multi-execution', $newFamily)->assertOk()->assertJsonPath('phase', 'confirmed')
            ->assertJsonPath('confirmedSteps', 2)->assertJsonPath('position', null)->assertJsonPath('plannedUnits', null)
            ->assertJsonPath('stepId', null);
        $this->assertDatabaseCount('packing_jobs', 0);
        $closeKey = (string) Str::uuid();
        $closingVersion = $run->task()->value('version');
        $close = $this->command($run, $newFamily, $newAssignment, 'close', key: $closeKey)->assertOk()
            ->assertJsonPath('version', $closingVersion + 1)->assertJsonPath('taskStatus', 'closed')->assertJsonPath('stepId', null)->json();
        $this->assertSame((string) DB::table('packing_jobs')->sole()->id, $close['packingJobId']);
        $this->command($run, $newFamily, $newAssignment, 'close', key: $closeKey, version: $closingVersion)->assertOk()->assertExactJson($close);
        $this->getJson($path.'/multi-operations/'.$closeKey, $actor)->assertOk()->assertExactJson($close);
        $this->getJson($path.'/multi-operations/'.$key, $actor)->assertOk()->assertExactJson($proof);
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonFragment(['key' => 'picking.execute.multi']);
        $this->assertSame([
            'pickingMultiConfirmedSteps' => 2, 'pickingMultiReservedUnits' => 13, 'pickingMultiPackingJobs' => 1,
            'pickingMultiMovements' => 0, 'pickingMultiDispatches' => 0,
        ], $fixture->auditMulti($manifest['pickingMultiAuditSha256'], true));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_dispatches', 0);

        (new MobilePickingLabFixture('RL31DEC3212', multi: true))->seed();
        OperationalTaskScope::query()->where('user_id', $run->task->assignee_id)->where('client_id', $manifest['pickingClientId'])
            ->update(['enabled' => false]);
        $this->getJson($path.'/multi-operations/'.$key, $actor)->assertNotFound();
    }

    public function test_gate_exact_reservations_step_ids_and_lost_write_keep_the_second_unfinished(): void
    {
        [, $manifest, $run] = $this->fixture();
        [$first, $second] = $manifest['pickingMultiSteps'];
        $path = self::API.$run->id;
        $actor = $this->headers('almacen');
        $later = $this->headers('almacen');
        config(['mobile.picking_multi' => false]);
        $this->getJson($path.'/multi-execution', $actor)->assertNotFound();
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonMissing(['key' => 'picking.execute.multi']);
        config(['mobile.picking_multi' => true]);
        $single = (new MobilePickingLabFixture('RL31DEC3212', execute: true))->seed();
        $this->getJson(self::API.$single['pickingId'].'/multi-execution', $actor)->assertNotFound();
        $this->getJson(self::API.$single['pickingId'].'/execution', $actor)->assertOk();
        $secondLine = $run->lines()->where('operational_task_step_id', $second['stepId'])->sole();
        $plan = $secondLine->plan;
        $secondLine->update(['plan' => ['serials' => ['SERIE-DE-CONTROL']] + $plan]);
        $this->getJson($path.'/multi-execution', $actor)->assertNotFound();
        $secondLine->update(['plan' => $plan]);
        $hold = $run->lines()->where('operational_task_step_id', $second['stepId'])->sole()->reservation;
        $hold->update(['expires_at' => now()->subSecond()]);
        $this->postJson($path.'/multi-assignment', ['version' => $run->task()->value('version')], $actor
            + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict()->assertJsonPath('code', 'picking_reservation_unavailable');
        $hold->update(['expires_at' => null]);
        $assignment = $this->acquire($run, $actor);
        $this->command($run, $actor, $assignment, 'start')->assertOk();
        $this->command($run, $actor, $assignment, 'issue')->assertUnprocessable();
        $this->command($run, $actor, $assignment, 'issue', ['stepId' => 1])->assertUnprocessable();
        $this->command($run, $actor, $assignment, 'issue', ['stepId' => $first['stepId']])->assertOk();
        $this->command($run, $actor, $assignment, 'confirm', $this->observation($first))->assertOk();
        $hold->update(['expires_at' => now()->subSecond()]);
        $this->command($run, $actor, $assignment, 'issue', ['stepId' => $second['stepId']])->assertConflict()
            ->assertJsonPath('code', 'picking_reservation_unavailable');
        $hold->update(['expires_at' => null]);
        $this->command($run, $actor, $assignment, 'issue', ['stepId' => $second['stepId']])->assertOk();
        $key = (string) Str::uuid();
        DB::listen(static function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: falla el comprobante del segundo paso');
            }
        });
        $this->command($run, $actor, $assignment, 'confirm', $this->observation($second), $key)->assertInternalServerError();
        $this->assertSame(1, $run->task->events()->where('action', 'confirm_step')->count());
        $this->assertNull($run->lines()->where('operational_task_step_id', $second['stepId'])->sole()->picked_units);
        $this->getJson($path.'/multi-operations/'.$key, $later)->assertNotFound();
        $this->expire($run);
        $this->getJson($path.'/multi-execution', $later)->assertOk()->assertJsonPath('phase', 'review_required');
        $this->postJson($path.'/multi-assignment', ['version' => $run->task()->value('version')], $later
            + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict()->assertJsonPath('code', 'picking_review_required');
        $this->assertDatabaseCount('packing_jobs', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
    }

    public function test_packed_guided_units_handoff_creates_one_preparing_dispatch_with_recoverable_proof(): void
    {
        [, $manifest, $run] = $this->fixture();
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => true]);
        $actor = $this->headers('almacen');
        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->sole();
        $newFamily = $this->headers('almacen');
        $assignment = $this->acquire($run, $actor);
        $this->command($run, $actor, $assignment, 'start')->assertOk();
        foreach ($manifest['pickingMultiSteps'] as $step) {
            $this->command($run, $actor, $assignment, 'issue', ['stepId' => $step['stepId']])->assertOk();
            $this->command($run, $actor, $assignment, 'confirm', $this->observation($step))->assertOk();
        }
        $job = (int) $this->command($run, $actor, $assignment, 'close')->assertOk()->json('packingJobId');
        $packing = app(PackingStation::class);
        $path = '/api/mobile/v1/tasks/packing/'.$job;
        $this->getJson($path.'/handoff-context', $actor)->assertNotFound();
        config(['mobile.packing_handoff' => true]);
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonFragment(['key' => 'packing.handoff']);
        $this->getJson($path.'/handoff-context', $actor)->assertOk()->assertJsonPath('precondition', null);
        $this->getJson($path.'/handoff-context', $this->headers('administracion'))->assertForbidden();
        $other = $this->headers('almacen2');
        $this->getJson($path.'/handoff-context', $other)->assertOk()->assertJsonPath('precondition', null);

        $parcels = $packing->remaining($packing->job($operator, $job));
        $packing->add($operator, $job, ['packaging' => 'box', 'weight_g' => 1000,
            'length_mm' => 300, 'width_mm' => 200, 'height_mm' => 100], $parcels, (string) Str::uuid(), null);
        $packing->advance($operator, $job, 'confirm');
        $lineage = fn () => [
            DB::table('stock_pallets')->orderBy('id')->get()->toJson(),
            DB::table('stock_reservations')->orderBy('id')->get()->toJson(),
            DB::table('inventory_movements')->orderBy('id')->get()->toJson(),
        ];
        $before = $lineage();
        $context = $this->getJson($path.'/handoff-context', $actor)->assertOk()
            ->assertJsonPath('parcels', 1)->assertJsonPath('units', 13)->json();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $context['precondition']);
        $key = (string) Str::uuid();
        $input = ['precondition' => $context['precondition']];
        $this->postJson($path.'/handoff', $input + ['dispatchId' => '22'], $actor + ['Idempotency-Key' => $key])
            ->assertUnprocessable();
        $this->postJson($path.'/handoff', ['precondition' => str_repeat('0', 64)], $actor + ['Idempotency-Key' => $key])
            ->assertConflict();
        $this->assertDatabaseCount('goods_dispatches', 0);

        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array('packing.handed_off', $query->bindings, true)) {
                throw new RuntimeException('fixture: handoff receipt audit failed');
            }
        });
        $this->postJson($path.'/handoff', $input, $actor + ['Idempotency-Key' => $key])->assertInternalServerError();
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseHas('packing_jobs', ['id' => $job, 'state' => 'packed', 'goods_dispatch_id' => null]);
        $this->assertSame($before, $lineage());

        $fail = false;
        $receipt = $this->postJson($path.'/handoff', $input, $actor + ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('state', 'handed')->assertJsonPath('units', 13)->assertJsonPath('parcels', 1)->json();
        $this->getJson($path.'/handoff-operations/'.$key, $newFamily)->assertOk()->assertExactJson($receipt);
        $this->getJson($path.'/handoff-operations/'.$key, $other)->assertNotFound();
        $this->postJson($path.'/handoff', $input, $newFamily + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($path.'/handoff', $input, $newFamily + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('goods_dispatches', 1);
        $this->assertDatabaseHas('goods_dispatches', ['id' => $receipt['dispatchId'], 'status' => 'preparing',
            'stock_applied_at' => null, 'warehouse_stock_applied_at' => null]);
        $this->assertDatabaseHas('packing_jobs', ['id' => $job, 'state' => 'handed', 'goods_dispatch_id' => $receipt['dispatchId']]);
        $this->assertEquals($receipt['dispatchId'], $run->fresh()->goods_dispatch_id);
        $this->assertSame(13, (int) DB::table('goods_dispatch_lines')->where('goods_dispatch_id', $receipt['dispatchId'])->sum('loaded_partial_units'));
        $this->assertSame($before, $lineage());
    }

    private function fixture(): array
    {
        $fixture = new MobilePickingLabFixture('RL31DEC3211', multi: true);
        $manifest = $fixture->seed();

        return [$fixture, $manifest, GuidedPickingRun::query()->findOrFail($manifest['pickingId'])];
    }

    private function acquire(GuidedPickingRun $run, array $actor): string
    {
        $key = (string) Str::uuid();
        $this->postJson(self::API.$run->id.'/multi-assignment', ['version' => $run->task()->value('version')], $actor + ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('operationKey', $key)->assertJsonPath('stepId', null);

        return $key;
    }

    private function command(GuidedPickingRun $run, array $actor, string $assign, string $action, array $fields = [], ?string $key = null, ?int $version = null): TestResponse
    {
        return $this->postJson(self::API.$run->id.'/multi-actions', [
            'action' => $action, 'assignmentId' => $assign, 'version' => $version ?? $run->task()->value('version'),
        ] + $fields, $actor + ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function observation(array $step): array
    {
        return [
            'stepId' => $step['stepId'], 'article' => $step['article'], 'location' => $step['location'], 'lot' => $step['lot'],
            'quantityUnits' => $step['units'],
        ];
    }

    private function expire(GuidedPickingRun $run): void
    {
        $run->task()->update(['assignment_expires_at' => now()->subSecond()]);
    }

    private function headers(string $actor): array
    {
        $user = User::query()->where('email', $actor.'@mobile-lab.test')->sole();
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $user->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
