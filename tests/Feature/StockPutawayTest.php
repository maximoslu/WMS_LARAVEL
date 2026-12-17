<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\StockPallet;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\StockReservations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PutawayFixture;
use Tests\TestCase;

class StockPutawayTest extends TestCase
{
    use RefreshDatabase;

    public function test_pda_last_place_is_held_before_instruction_and_transfer_replays(): void
    {
        config(['wms.putaway_laboratory' => true]);
        [$admin, $operator, $origin, $destination, $unknown, $a, $b] = PutawayFixture::make();
        $commands = app(TaskCommands::class);
        $this->assertSame($a['task']->id, $commands->create($admin, $a['creation'])['task_id']);

        $a['batch']->client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $order = MerchandiseRequest::factory()->for($a['batch']->client)->create();
        $line = $order->lines()->create([
            'item_id' => $a['batch']->item_id, 'lot' => $a['batch']->lot,
            'units_per_pallet' => 2, 'requested_pallets' => 1, 'requested_units' => 2,
        ]);
        $reservation = app(StockReservations::class)->revise($order, $line->id, $a['batch']->id, 2, (string) Str::uuid(),
            $admin, logisticUnitId: $a['unit']->id, serials: ['01001', '01002']);
        $foreign = Location::factory()->for(Warehouse::factory())->create();
        $quarantine = Location::factory()->for($origin->warehouse)->create(['code' => 'Q-1']);
        PutawayFixture::capacity($quarantine, 2, 'quarantine');

        $scope = $a['task']->only(['client_id', 'warehouse_id']);
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->actingAs($admin)->postJson(route('pda.devices.store'), $scope + ['label' => 'Laboratorio HILO 2'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $operator->id, 'pin' => '029513', 'pin_confirmation' => '029513'])->assertOk();
        $this->app['auth']->forgetGuards();
        $pin = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '029513'])
            ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $pin);

        $aTask = $a['task'];
        $bTask = $b['task'];
        $aAssign = $this->start($aTask);
        $bAssign = $this->start($bTask);
        $route = route('pda.tasks.command', $aTask);
        $aIntent = $this->payload($aTask, 'start_step', $aAssign, $a['intent']);
        $bIntent = $this->payload($bTask, 'start_step', $bAssign, $b['intent']);
        $wrong = array_replace($a['intent'], ['unit' => $b['unit']->code]);
        $this->postJson($route, array_replace($aIntent, ['putaway' => $wrong]))->assertUnprocessable();
        $outOfScope = array_replace($a['intent'], ['destination_id' => $foreign->id]);
        $this->postJson($route, array_replace($aIntent, ['putaway' => $outOfScope]))->assertNotFound();
        $proposals = $this->getJson(route('pda.tasks.show', $aTask))->assertOk()->json('step.putaway.proposals');
        $this->assertSame('eligible', collect($proposals)->firstWhere('id', $destination->id)['status']);
        $this->assertSame('review', collect($proposals)->firstWhere('id', $unknown->id)['status']);
        $this->assertSame('quarantine', collect($proposals)->firstWhere('id', $quarantine->id)['reason']);
        $this->getJson(route('pda.tasks.show', $bTask))->assertOk()->assertJsonPath('step.putaway.proposals.0.status', 'eligible');
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->postJson($route, $aIntent)->assertOk();
        $this->postJson($route, $aIntent)->assertOk();
        $this->postJson(route('pda.tasks.command', $bTask), $bIntent)->assertUnprocessable();
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $aTask->id, 'held_location_id' => $destination->id]);
        $this->postJson($route, $this->payload($aTask, 'release', $aAssign) + ['reason' => 'Consulta'])->assertConflict();
        $confirm = $this->payload($aTask, 'confirm_step', $aAssign, $a['intent'] + ['location' => $destination->code]);
        $this->getJson(route('pda.tasks.receipt', [$aTask, $confirm['operation_key']]))->assertOk()->assertJsonPath('receipt', null);
        $this->postJson($route, array_replace($confirm, ['putaway' => $a['intent'] + ['location' => $unknown->code]]))->assertUnprocessable();
        $this->assertDatabaseHas('pilot_guided_moves', [
            'operational_task_step_id' => $confirm['step_id'], 'stock_pallet_id' => $a['batch']->id,
            'origin_location_id' => $origin->id, 'destination_location_id' => $destination->id,
            'expected_units' => 2, 'writer_connection' => null, 'inventory_movement_id' => null,
        ]);

        DB::beginTransaction();
        try {
            $this->postJson($route, $confirm)->assertOk();
            $this->assertSame($destination->id, $a['batch']->fresh()->location_id);
        } finally {
            DB::rollBack();
        }
        $this->getJson(route('pda.tasks.receipt', [$aTask, $confirm['operation_key']]))->assertOk()->assertJsonPath('receipt', null);
        $this->assertSame($origin->id, $a['batch']->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $aTask->id, 'held_location_id' => $destination->id]);

        $this->postJson($route, $confirm)->assertOk();
        $proof = $this->getJson(route('pda.tasks.receipt', [$aTask, $confirm['operation_key']]))->assertOk()->json('receipt');
        $this->postJson($route, $confirm)->assertOk()->assertExactJson($proof);
        $this->postJson($route, array_replace($confirm, ['putaway' => $a['intent'] + ['location' => $unknown->code]]))->assertConflict();
        $this->postJson(route('pda.tasks.command', $bTask), $bIntent)->assertUnprocessable();
        $movement = InventoryMovement::query()->where('movement_type', InventoryMovement::TRANSFER)->sole();
        $this->assertSame(0, $movement->units_delta);
        $this->assertSame($destination->id, $movement->to_location_id);
        $this->assertSame($origin->id, $movement->from_location_id);
        $this->assertSame($movement->id, $proof['confirmation']['movement_id']);
        $this->assertSame($confirm['operation_key'], $movement->correlation_id);
        $this->assertSame($a['creation']['putaway']['movement_id'], $movement->metadata['receipt_movement_id']);
        $this->assertDatabaseHas('pilot_guided_moves', [
            'operational_task_step_id' => $confirm['step_id'], 'inventory_movement_id' => $movement->id, 'writer_connection' => null,
        ]);
        $this->assertSame(4, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertSame(['01001', '01002'], $a['batch']->fresh()->serialNumbers());
        $this->assertSame($a['batch']->id, $a['unit']->fresh()->stock_pallet_id);
        $this->assertSame(2, $a['unit']->events()->count());
        $this->assertDatabaseHas('stock_reservations', [
            'id' => $reservation->id, 'stock_pallet_id' => $a['batch']->id, 'logistic_unit_id' => $a['unit']->id,
            'remaining_units' => 2,
        ]);
        $this->assertSame('01', $a['batch']->fresh()->lot);
        $this->assertNull(DB::table('stock_putaways')->where('operational_task_id', $aTask->id)->value('held_location_id'));

        $close = $this->payload($aTask, 'close', $aAssign);
        $this->postJson($route, $close)->assertOk()->assertJsonPath('status', OperationalTask::CLOSED);
        $this->postJson($route, $close)->assertOk()->assertJsonPath('status', OperationalTask::CLOSED);
        $this->getJson(route('pda.tasks.receipt', [$aTask, $confirm['operation_key']]))->assertOk()->assertJsonPath('receipt.confirmation.movement_id', $movement->id);
        $this->assertSame(1, $aTask->events()->where('action', 'close')->count());
    }

    public function test_expired_instruction_requires_administrative_reconciliation_and_a_valid_redirect(): void
    {
        config(['wms.putaway_laboratory' => true]);
        [$admin, $operator, $origin, $destination, $alternate, $a, $b] = PutawayFixture::make();
        PutawayFixture::capacity($alternate, 2);
        PutawayFixture::protect($alternate);
        $commands = app(TaskCommands::class);
        $task = $a['task'];
        $assign = $commands->acquire($operator, $task->id, ['version' => $task->version, 'operation_key' => (string) Str::uuid()], 'a')['assignment']['id'];
        $commands->execute($operator, $task->id, $this->payload($task, 'start', $assign), 'a');
        $commands->execute($operator, $task->id, $this->payload($task, 'start_step', $assign, $a['intent']), 'a');
        $commands->execute($operator, $task->id, $this->payload($task, 'incident', $assign) + ['reason' => 'Comprobar físicamente'], 'a');
        $this->travel(20)->minutes();
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $task->id, 'held_location_id' => $destination->id]);
        $commands->execute($admin, $task->id, $this->payload($task, 'reconcile_step', $assign, [
            'unit' => $a['unit']->code, 'serials' => $a['intent']['serials'], 'location' => $origin->code,
        ]) + ['resolution' => 'not_executed', 'reason' => 'Unidad encontrada y cotejada en el origen.']);
        $this->assertNull(DB::table('stock_putaways')->where('operational_task_id', $task->id)->value('held_location_id'));
        $this->assertDatabaseMissing('pilot_guided_moves', ['operational_task_step_id' => $task->steps()->sole()->id]);
        $commands->execute($admin, $task->id, $this->payload($task, 'redirect_putaway', $assign, [
            'destination_id' => $alternate->id,
        ]) + ['reason' => 'Desvío verificado']);
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $task->id, 'preferred_location_id' => $alternate->id]);
        $commands->execute($admin, $task->id, $this->payload($task, 'resolve', $assign) + ['reason' => 'Comprobación de origen completa']);
        $commands->execute($admin, $task->id, $this->payload($task, 'release', $assign) + ['reason' => 'Concluir asignación conciliada']);
        $this->assertNull($task->fresh()->assignee_id);
        $this->assertDatabaseCount('inventory_movements', 2);

        $task = $b['task'];
        $assign = $commands->acquire($operator, $task->id, ['version' => $task->version, 'operation_key' => (string) Str::uuid()], 'b')['assignment']['id'];
        $commands->execute($operator, $task->id, $this->payload($task, 'start', $assign), 'b');
        $commands->execute($operator, $task->id, $this->payload($task, 'start_step', $assign, $b['intent']), 'b');
        $this->travel(20)->minutes();
        $reconciliation = $this->payload($task, 'reconcile_step', $assign, $b['intent'] + ['location' => $destination->code])
            + ['resolution' => 'confirmed', 'reason' => 'Unidad encontrada y cotejada en el destino.'];
        $result = $commands->execute($admin, $task->id, $reconciliation);
        $this->assertEquals($result, $commands->execute($admin, $task->id, $reconciliation));
        $this->assertSame(OperationalTaskStep::CONFIRMED, $result['step_status']);
        $this->assertSame($destination->id, $b['batch']->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertNull(DB::table('stock_putaways')->where('operational_task_id', $task->id)->value('held_location_id'));
    }

    private function start(OperationalTask $task): string
    {
        $assignment = $this->postJson(route('pda.tasks.acquire', $task), [
            'version' => $task->version, 'operation_key' => (string) Str::uuid(),
        ])->assertOk()->json('assignment.id');
        $this->postJson(route('pda.tasks.command', $task), $this->payload($task, 'start', $assignment))->assertOk();

        return $assignment;
    }

    private function payload(OperationalTask $task, string $action, string $assignment, array $intent = []): array
    {
        return [
            'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(), 'action' => $action,
            'assignment_id' => $assignment, 'step_id' => $task->steps()->sole()->id,
            ...($intent === [] ? [] : ['putaway' => $intent]),
        ];
    }
}
