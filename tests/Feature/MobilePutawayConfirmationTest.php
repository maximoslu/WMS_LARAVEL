<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PutawayPilot;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\PutawayFixture;
use Tests\TestCase;

final class MobilePutawayConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/tasks/putaway';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.putaway_confirm' => true, 'wms.putaway_laboratory' => true]);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_the_operator_issues_confirms_once_and_recovers_the_receipt_after_closing(): void
    {
        [$admin, $operator, $origin, $destination, , $a, $b] = PutawayFixture::make();
        $task = $a['task'];
        $path = self::API.'/'.$task->id;
        $first = $this->headers($operator);
        $other = $this->headers(User::factory()->for($operator->role)->create());
        $version = $task->version;
        $key = (string) Str::uuid();

        $this->getJson('/api/mobile/v1/me', $first)->assertOk()->assertJsonFragment(['key' => 'putaway.confirm']);
        $this->getJson('/api/mobile/v1/me', $this->headers($admin))->assertOk()->assertJsonMissing(['key' => 'putaway.confirm']);
        $this->getJson($path, $first)->assertOk()->assertJsonPath('phase', 'claim')->assertJsonPath('destination', null);
        $this->getJson($path, $other)->assertForbidden();
        $this->postJson('/api/mobile/v1/tasks/'.$task->id.'/assignment', ['version' => $version], $first + ['Idempotency-Key' => $key])
            ->assertNotFound();

        $this->postJson($path.'/assignment', ['version' => $version], $first + ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('operationKey', $key)->assertJsonPath('action', 'acquire')->assertJsonPath('version', $version + 1);
        $this->postJson($path.'/assignment/renew', ['assignmentId' => $key], $first)
            ->assertOk()->assertJsonPath('status', 'current')->assertJsonPath('id', $key);
        $this->command($task, $first, $key, 'start')->assertOk()->assertJsonPath('taskStatus', 'in_progress');
        $this->getJson($path, $first)->assertOk()->assertJsonPath('phase', 'choose_destination')
            ->assertJsonPath('destination.id', (string) $destination->id)->assertJsonPath('serialCount', 2)
            ->assertDontSee($a['intent']['serials'][0]);

        $moves = InventoryMovement::query()->count();
        $intent = $this->intent($a);
        $this->command($task, $first, $key, 'issue', $intent)->assertOk()->assertJsonPath('movementId', null);
        $this->getJson($path, $first)->assertOk()->assertJsonPath('phase', 'instructed')
            ->assertJsonPath('destination.id', (string) $destination->id)->assertJsonPath('serialCount', 2)
            ->assertDontSee($a['unit']->code);
        $this->assertSame($origin->id, $a['batch']->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', $moves);

        $confirmKey = (string) Str::uuid();
        $confirmVersion = $task->fresh()->version;
        $this->command($task, $first, $key, 'confirm', $intent + ['location' => 'AJENA'], $confirmKey)->assertUnprocessable();
        $resumed = $this->headers($operator);
        $this->getJson($path, $resumed)->assertOk()->assertJsonPath('phase', 'busy')->assertJsonPath('destination', null);
        $this->command($task, $resumed, $key, 'confirm', $intent + ['location' => $destination->code], $confirmKey)->assertConflict();
        $receipt = $this->command($task, $first, $key, 'confirm', $intent + ['location' => $destination->code], $confirmKey)
            ->assertOk()->assertJsonPath('operationKey', $confirmKey)->assertJsonPath('action', 'confirm')->json();
        $reversed = array_replace($intent, ['serials' => array_reverse($intent['serials']), 'location' => $destination->code]);
        $this->command($task, $first, $key, 'confirm', $reversed, $confirmKey, $confirmVersion)->assertOk()->assertExactJson($receipt);
        $this->command($task, $first, $key, 'confirm', $reversed, (string) Str::uuid(), $confirmVersion)->assertConflict();
        $this->getJson($path.'/operations/'.$confirmKey, $resumed)->assertOk()->assertExactJson($receipt);
        $this->command($task, $first, $key, 'close')->assertOk()->assertJsonPath('taskStatus', 'closed');
        $this->getJson($path, $resumed)->assertOk()->assertJsonPath('phase', 'closed');
        $this->getJson($path.'/operations/'.$confirmKey, $resumed)->assertOk()->assertExactJson($receipt);
        $this->assertSame((int) $destination->id, (int) $a['batch']->fresh()->location_id);
        $this->assertSame(2, (int) $a['batch']->fresh()->quantity_units);
        $this->assertDatabaseCount('inventory_movements', $moves + 1);
        $move = InventoryMovement::query()->findOrFail($receipt['movementId']);
        $this->assertSame(0, (int) $move->units_delta);
        $this->assertSame($confirmKey, $move->correlation_id);
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $task->id, 'held_location_id' => null, 'transfer_id' => $move->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'operational_task_confirm_step', 'correlation_id' => $confirmKey]);

        app(TaskCommands::class)->execute($admin, $b['task']->id, [
            'version' => $b['task']->fresh()->version, 'operation_key' => (string) Str::uuid(),
            'action' => 'close_putaway', 'reason' => 'Cierre del control no iniciado en el ensayo.',
        ]);
        app(PutawayPilot::class)->close($admin, $destination->warehouse->client_id, $destination->warehouse_id,
            (string) Str::uuid(), 'Cierre sintético después de confirmar.');
        $this->getJson($path, $resumed)->assertNotFound();
        $this->getJson($path.'/operations/'.$confirmKey, $resumed)->assertOk()->assertExactJson($receipt);
    }

    public function test_expired_instruction_remains_for_wms_reconciliation_and_exact_scope_is_required(): void
    {
        [$admin, $operator, $origin, $destination, , $a, $b] = PutawayFixture::make();
        $task = $a['task'];
        $otherTask = $b['task'];
        $path = self::API.'/'.$task->id;
        $actor = $this->headers($operator);
        $newFamily = $this->headers($operator);
        $assignment = $this->start($task, $actor);
        $secondAssignment = $this->start($otherTask, $newFamily);
        $issueKey = (string) Str::uuid();
        $instruction = $this->command($task, $actor, $assignment, 'issue', $this->intent($a), $issueKey)->assertOk()->json('version');
        $this->command($otherTask, $newFamily, $secondAssignment, 'issue', $this->intent($b))->assertUnprocessable();
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $task->id, 'held_location_id' => $destination->id]);
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $otherTask->id, 'held_location_id' => null]);
        $this->assertSame((int) $origin->id, (int) $a['batch']->fresh()->location_id);

        $task->fresh()->update(['assignment_expires_at' => now()->subSecond()]);
        $this->getJson($path, $newFamily)->assertOk()->assertJsonPath('phase', 'review_required')->assertJsonPath('destination', null);
        $this->getJson($path.'/operations/'.$issueKey, $newFamily)->assertOk()->assertJsonPath('action', 'issue');
        $this->postJson($path.'/assignment', ['version' => $task->fresh()->version],
            $newFamily + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->command($task, $actor, $assignment, 'confirm', $this->intent($a) + ['location' => $destination->code])->assertConflict();
        $step = $task->steps()->sole();
        app(TaskCommands::class)->execute($admin, $task->id, [
            'action' => 'reconcile_step', 'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
            'step_id' => $step->id, 'resolution' => 'not_executed', 'reason' => 'Cotejado en el origen.',
            'putaway' => ['unit' => $a['unit']->code, 'serials' => $a['intent']['serials'], 'location' => $origin->code],
        ]);
        $this->getJson($path, $newFamily)->assertOk()->assertJsonPath('reconciliation.outcome', 'origin')
            ->assertJsonPath('reconciliation.instructionVersion', $instruction)
            ->assertJsonPath('reconciliation.movementId', null);
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $task->id, 'held_location_id' => null]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $additional = Warehouse::factory()->for($destination->warehouse->client)->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'client_id' => $additional->client_id, 'warehouse_id' => $additional->id, 'user_id' => $operator->id, 'enabled' => true,
        ]);
        OperationalTaskScope::query()->where('user_id', $operator->id)->where('warehouse_id', $destination->warehouse_id)
            ->update(['enabled' => false]);
        $this->getJson($path.'/operations/'.$issueKey, $newFamily)->assertNotFound();
        $this->getJson($path, $newFamily)->assertNotFound();
    }

    public function test_unsupported_tasks_and_disabled_capture_stay_outside_and_receipt_failure_rolls_back_the_movement(): void
    {
        [, $operator, $origin, $destination, , $a, $b] = PutawayFixture::make();
        $actor = $this->headers($operator);
        $task = $a['task'];
        $path = self::API.'/'.$task->id;

        config(['mobile.putaway_confirm' => false]);
        $this->getJson('/api/mobile/v1/me', $actor)->assertOk()->assertJsonMissing(['key' => 'putaway.confirm']);
        $this->getJson($path, $actor)->assertNotFound();
        $this->postJson($path.'/assignment', ['version' => 1], $actor + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        config(['mobile.putaway_confirm' => true]);

        DB::table('stock_putaways')->where('operational_task_id', $b['task']->id)->update(['replenishment_destination_id' => $destination->id]);
        $this->getJson(self::API.'/'.$b['task']->id, $actor)->assertNotFound();
        $this->postJson(self::API.'/'.$b['task']->id.'/assignment', ['version' => 1],
            $actor + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();

        $assignment = $this->start($task, $actor);
        $this->command($task, $actor, $assignment, 'issue', $this->intent($a))->assertOk();
        $moves = InventoryMovement::query()->count();
        $key = (string) Str::uuid();
        $failReceipt = true;
        DB::listen(static function (QueryExecuted $query) use (&$failReceipt): void {
            if ($failReceipt && str_starts_with($query->sql, 'insert into "operational_task_events"')) {
                throw new RuntimeException('fixture: task receipt insert failed');
            }
        });
        $input = $this->intent($a) + ['location' => $destination->code];
        $this->command($task, $actor, $assignment, 'confirm', $input, $key)->assertInternalServerError();
        $this->getJson($path.'/operations/'.$key, $actor)->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', $moves);
        $this->assertSame((int) $origin->id, (int) $a['batch']->fresh()->location_id);
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $task->id, 'held_location_id' => $destination->id]);
        $failReceipt = false;
        $this->command($task, $actor, $assignment, 'confirm', $input, $key)->assertOk();
        $this->assertDatabaseCount('inventory_movements', $moves + 1);
    }

    private function start(OperationalTask $task, array $headers): string
    {
        $key = (string) Str::uuid();
        $this->postJson(self::API.'/'.$task->id.'/assignment', ['version' => $task->fresh()->version], $headers + ['Idempotency-Key' => $key])
            ->assertOk();
        $this->command($task, $headers, $key, 'start')->assertOk();

        return $key;
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function intent(array $case): array
    {
        return [
            'destinationId' => (string) $case['intent']['destination_id'],
            'unit' => $case['intent']['unit'], 'serials' => $case['intent']['serials'],
        ];
    }

    private function command(OperationalTask $task, array $headers, string $assignment, string $action, array $data = [], ?string $key = null, ?int $version = null): TestResponse
    {
        return $this->postJson(self::API.'/'.$task->id.'/actions', [
            'assignmentId' => $assignment, 'action' => $action, 'version' => $version ?? $task->fresh()->version,
        ] + $data, $headers + ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }
}
