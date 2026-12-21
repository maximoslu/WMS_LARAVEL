<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaIdentity;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

final class U04ShiftAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private const BARCODE = '0012398765431';

    private const INCIDENT = 'Etiqueta ilegible en laboratorio';

    public function test_two_terminals_and_office_preserve_one_movement_after_retry(): void
    {
        $this->exerciseShift(receiptLookup: false);
    }

    #[Group('u04-integral')]
    public function test_two_terminals_and_office_recover_the_original_receipt_by_uuid(): void
    {
        if (! Route::has('pda.tasks.receipt') || ! is_file(resource_path('js/scan/pda-adapter.js'))) {
            $this->markTestSkipped('La prueba integral requiere el adaptador U04.4 y la ruta de comprobantes U04.5.');
        }

        $this->exerciseShift(receiptLookup: true);
    }

    private function exerciseShift(bool $receiptLookup): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'NAVE-U04-E2E']);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $admin = $this->user(Role::ADMINISTRACION, $scope);
        $outsider = $this->user(Role::ADMINISTRACION);
        $operatorA = $this->user(Role::OPERARIO, $scope);
        $operatorB = $this->user(Role::OPERARIO, $scope);
        $terminalA = $this->terminal($admin, $operatorA, $scope, 'PDA A', '704601');
        $terminalB = $this->terminal($admin, $operatorB, $scope, 'PDA B', '704602');
        [$task, $dispatch, $stock] = $this->dispatchFixture($admin, $operatorA, $client, $warehouse);
        [$check, $physical] = $task->steps;
        $acquire = route('pda.tasks.acquire', $task->id);
        $command = route('pda.tasks.command', $task->id);
        $detail = route('shift-board.assignment', $task->id);

        $this->useTerminal($terminalA);
        $this->getJson(route('pda.session'))->assertOk()->assertJsonPath('operator_id', $operatorA->id);
        $take = $this->operation($task);
        $assignment = $this->postJson($acquire, $take)->assertOk()->assertJsonPath('assignee_id', $operatorA->id)->json('assignment.id');

        $this->useTerminal($terminalB);
        $this->getJson(route('pda.session'))->assertOk()->assertJsonPath('operator_id', $operatorB->id);
        $this->postJson($acquire, $this->operation($task))->assertNotFound();
        $this->assertSame(1, $task->events()->where('action', 'acquire')->count());
        $this->assertEquals($operatorA->id, $task->fresh()->assignee_id);

        $this->useTerminal($terminalA);
        $this->postJson($command, $this->operation($task, ['action' => 'start', 'assignment_id' => $assignment]))->assertOk();
        $checkPayload = $this->operation($task, [
            'action' => 'confirm_step', 'assignment_id' => $assignment, 'step_id' => $check->id, 'code' => self::BARCODE,
        ]);
        $this->postJson($command, array_replace($checkPayload, ['code' => ltrim(self::BARCODE, '0')]))
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame($checkPayload['version'], $task->fresh()->version);
        $this->assertFalse($task->events()->where('operation_key', $checkPayload['operation_key'])->exists());
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->postJson($command, $checkPayload)->assertOk()->assertJsonPath('next_step_id', $physical->id);

        $this->postJson($command, $this->operation($task, [
            'action' => 'start_step', 'assignment_id' => $assignment, 'step_id' => $physical->id,
        ]))->assertOk();
        $this->getJson(route('pda.tasks.show', $task->id))->assertOk()->assertJsonPath('physical_uncertain', true);

        // A real ledger move in the disposable database supplies the proof of physical execution.
        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT]);
        $this->assertTrue(app(GoodsDispatchWorkflowService::class)->applyMissingStock($dispatch));
        $movement = InventoryMovement::query()->sole();
        $this->getJson(route('pda.tasks.show', $task->id))->assertOk()->assertJsonPath('step.evidence.0.id', $movement->id);
        $confirm = $this->operation($task, [
            'action' => 'confirm_step', 'assignment_id' => $assignment, 'step_id' => $physical->id, 'evidence_id' => $movement->id,
        ]);
        if ($receiptLookup) {
            $confirm['observations'] = ['article' => self::BARCODE, 'location' => 'A-U04', 'lot' => 'LOTE-U04', 'quantity_units' => 100];
        }

        // Deliver the request, then lose the response at the client boundary before reading it.
        $this->postJson($command, $confirm);
        $event = $task->events()->where('operation_key', $confirm['operation_key'])->sole();
        $this->assertSame('confirm_step', $event->action);
        $this->assertEquals($operatorA->id, $event->actor_id);
        $this->assertSame(OperationalTaskStep::CONFIRMED, $physical->fresh()->status);
        $this->assertEquals($movement->id, $physical->fresh()->evidence_id);
        if ($receiptLookup) {
            $receipt = route('pda.tasks.receipt', [$task->id, $confirm['operation_key']]);
            $this->useTerminal($terminalB);
            $this->getJson($receipt)->assertNotFound();
            $this->useTerminal($terminalA);
            $this->getJson($receipt)->assertOk()->assertExactJson(['receipt' => $event->result])
                ->assertJsonPath('receipt.confirmation.operation_key', $confirm['operation_key']);
        }

        $this->postJson($command, $confirm)->assertOk()->assertExactJson($event->result);
        $this->assertSame(1, $task->events()->where('action', 'confirm_step')->where('operational_task_step_id', $physical->id)->count());
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertSame(100, (int) $stock->fresh()->quantity_units);

        $this->postJson($command, $this->operation($task, [
            'action' => 'incident', 'assignment_id' => $assignment, 'reason' => self::INCIDENT,
        ]))->assertOk()->assertJsonPath('status', OperationalTask::INCIDENT);
        $this->actingAs($operatorB)->getJson(route('shift-board.index'))->assertForbidden();
        $this->actingAs($outsider)->getJson($detail)->assertNotFound();
        $this->actingAs($admin)->getJson(route('shift-board.index', ['state' => 'blocked']))->assertOk()->assertSee(self::INCIDENT);
        $blocked = $this->getJson($detail)->assertOk();
        $this->assertNull($blocked->viewData('action'));

        $reassign = [
            'action' => 'reassign', 'assignee_id' => $operatorB->id, 'reason' => 'Relevo tras verificar el comprobante físico.',
        ];
        $this->postJson($detail, $this->operation($task, $reassign))->assertConflict();
        $this->postJson(route('operational-tasks.execute', $task->id), $this->operation($task, [
            'action' => 'resolve', 'reason' => 'Etiqueta revisada. Se verifica el movimiento de la retirada.',
        ]))->assertOk()->assertJsonPath('status', OperationalTask::PAUSED);
        $this->postJson($detail, $this->operation($task, $reassign))->assertConflict();

        $this->travel((int) config('operational_tasks.assignment_ttl_seconds') + 1)->seconds();
        $this->getJson(route('shift-board.index', ['assignment' => 'expired']))->assertOk()->assertSee('#'.$task->id);
        $this->postJson($detail, $this->operation($task, $reassign))->assertOk()->assertJsonPath('assignee_id', $operatorB->id);
        $this->assertDatabaseHas('operational_task_events', [
            'operational_task_id' => $task->id, 'actor_id' => $admin->id, 'action' => 'reassign', 'reason' => $reassign['reason'],
        ]);

        $this->useTerminal($terminalB);
        $this->postJson($acquire, $this->operation($task))->assertOk()->assertJsonPath('assignee_id', $operatorB->id)
            ->assertJsonPath('next_step_id', null);
        $this->assertSame(OperationalTaskStep::CONFIRMED, $physical->fresh()->status);
        $this->assertEquals($operatorA->id, $physical->fresh()->confirmed_by);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertSame(100, (int) $stock->fresh()->quantity_units);
    }

    private function user(string $role, array $scope = []): User
    {
        $user = User::factory()->withRole(Role::query()->where('slug', $role)->firstOrFail())->create();
        if ($scope !== []) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $user->id, 'enabled' => true]);
        }

        return $user;
    }

    private function terminal(User $admin, User $operator, array $scope, string $label, string $pin): array
    {
        $browser = Str::random(40);
        $this->actingAs($admin)->withCredentials()->withCookie(config('session.cookie'), $browser);
        $device = $this->postJson(route('pda.devices.store'), $scope + ['label' => $label])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $operator->id, 'pin' => $pin, 'pin_confirmation' => $pin])
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
            ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => $pin])
            ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();

        return [$browser, $device, $session];
    }

    private function useTerminal(array $terminal): void
    {
        [$browser, $device, $session] = $terminal;
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withCookies([
            config('session.cookie') => $browser, PdaIdentity::DEVICE_COOKIE => $device, PdaIdentity::SESSION_COOKIE => $session,
        ]);
    }

    private function dispatchFixture(User $admin, User $operator, Client $client, Warehouse $warehouse): array
    {
        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $item = Item::factory()->for($client)->create(['sku' => 'ART-U04-E2E', 'units_per_pallet' => 100]);
        $item->codes()->create(['client_id' => $client->id, 'value' => self::BARCODE, 'kind' => 'barcode']);
        $location = Location::factory()->for($warehouse)->create(['code' => 'A-U04']);
        $stock = StockPallet::factory()->for($item)->for($client)->for($location)->create([
            'lot' => 'LOTE-U04', 'units_per_pallet' => 100, 'quantity_units' => 200, 'peak_1' => 0,
        ]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'item_id' => $item->id, 'stock_pallet_id' => $stock->id, 'sku' => $item->sku, 'lot' => $stock->lot,
            'pallets' => 1, 'requested_pallets' => 1, 'requested_units' => 100, 'units_per_pallet' => 100, 'loaded_pallets' => 1,
            'confirmed_at' => now(), 'confirmed_by' => $operator->id,
        ]);
        $result = app(TaskCommands::class)->create($admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'operation_key' => (string) Str::uuid(), 'source_type' => 'dispatch', 'source_id' => $dispatch->id,
            'kind' => 'preparacion', 'occurrence' => 'aceptacion-u04', 'priority' => 'urgent',
            'steps' => [
                ['instruction' => 'Coteja la referencia', 'kind' => 'check', 'required' => true, 'source_ref' => $line->id],
                ['instruction' => 'Confirma la retirada', 'kind' => 'physical', 'required' => true, 'source_ref' => $line->id],
            ],
        ]);

        return [OperationalTask::query()->findOrFail($result['task_id']), $dispatch, $stock];
    }

    private function operation(OperationalTask $task, array $data = []): array
    {
        return $data + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
    }
}
