<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\PutawayFixture;
use Tests\TestCase;

final class PutawayPilotLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_lost_pda_instructions_are_reconciled_and_the_scope_closes_without_releasing_its_perimeter(): void
    {
        $this->withoutVite();
        config(['wms.putaway_laboratory' => true]);
        [$admin, $operator, $origin, $destination, , $a, $b] = PutawayFixture::make();
        $task = $a['task'];
        $scope = [$task->client_id, $task->warehouse_id];
        $pilot = route('putaway-admin.pilot', $scope);
        $close = route('putaway-admin.close', $scope);
        $taskPage = route('putaway-admin.task', $task);
        $update = route('putaway-admin.update', $task);
        $scopeClosure = ['operation_key' => (string) Str::uuid(), 'reason' => 'Fin del ensayo'];

        $this->actingAs($operator)->get($taskPage)->assertForbidden();
        $otherAdmin = User::factory()->create(['role_id' => $admin->role_id]);
        $this->actingAs($otherAdmin)->get($taskPage)->assertNotFound();
        $this->actingAs($otherAdmin)->get($pilot)->assertNotFound();
        $this->actingAs($admin)->get(route('shift-board.index'))->assertSee('Conciliación y cierre');
        $this->post($close, $scopeClosure)->assertRedirect($pilot)->assertSessionHasErrors('putaway');

        $commands = app(TaskCommands::class);
        $session = 'pda-a';
        $assignment = $commands->acquire($operator, $task->id, $this->command($task), $session)['assignment']['id'];
        $commands->execute($operator, $task->id, $this->command($task) + ['action' => 'start', 'assignment_id' => $assignment], $session);
        $commands->execute($operator, $task->id, $this->command($task) + ['action' => 'pause', 'assignment_id' => $assignment, 'reason' => 'Pausa del ensayo'], $session);
        $commands->execute($operator, $task->id, $this->command($task) + ['action' => 'resume', 'assignment_id' => $assignment], $session);
        $stepId = $task->steps()->sole()->id;
        $commands->execute($operator, $task->id, $this->command($task) + [
            'action' => 'start_step', 'assignment_id' => $assignment, 'step_id' => $stepId, 'putaway' => $a['intent'],
        ], $session);
        $unknown = $this->command($task) + ['outcome' => 'unknown', 'reason' => 'La PDA perdió conexión'];
        $this->post($update, $unknown)->assertRedirect($taskPage)->assertSessionHasErrors('putaway');

        $this->travel(20)->minutes();
        try {
            $commands->acquire($operator, $task->id, $this->command($task), 'another-device');
            $this->fail('Se retomó una orden física cuyo resultado era desconocido.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->post($update, $unknown)->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->post($update, $unknown)->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->assertSame(OperationalTask::INCIDENT, $task->fresh()->status);
        $this->assertSame(1, $task->events()->where('action', 'reconcile_step')->count());
        $receipt = $task->events()->where('action', 'reconcile_step')->sole()->result;
        $this->assertSame('unknown', $receipt['reconciliation']['outcome']);
        $this->assertSame($destination->id, $receipt['reconciliation']['destination_id']);
        $this->get($taskPage)->assertOk()->assertSee('Resultado físico desconocido')->assertSee('Destino reservado');
        $this->post($close, $scopeClosure)->assertRedirect($pilot)->assertSessionHasErrors('putaway');
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $task->id, 'held_location_id' => $destination->id]);
        $this->assertDatabaseCount('inventory_movements', 2);

        $verified = $this->command($task) + [
            'outcome' => 'origin', 'reason' => 'Unidad localizada en origen', 'unit' => $a['unit']->code,
            'serials' => "01001\n01002", 'location' => $origin->code,
        ];
        $this->post($update, array_replace($verified, ['location' => $destination->code]))->assertSessionHasErrors('putaway');
        $this->post($update, $verified)->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->post($update, $this->command($task) + ['outcome' => 'close', 'reason' => 'Unidad mantenida en origen'])
            ->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->get($taskPage)->assertSee('Mercancía confirmada en origen')->assertSee('Resultado físico desconocido');
        $this->assertSame(OperationalTask::CLOSED, $task->fresh()->status);
        $this->assertSame($origin->id, $a['batch']->fresh()->location_id);
        $this->assertDatabaseMissing('pilot_guided_moves', ['operational_task_step_id' => $stepId]);

        $task = $b['task'];
        $taskPage = route('putaway-admin.task', $task);
        $update = route('putaway-admin.update', $task);
        $assignment = $commands->acquire($operator, $task->id, $this->command($task), 'pda-b')['assignment']['id'];
        $commands->execute($operator, $task->id, $this->command($task) + ['action' => 'start', 'assignment_id' => $assignment], 'pda-b');
        $commands->execute($operator, $task->id, $this->command($task) + [
            'action' => 'start_step', 'assignment_id' => $assignment, 'step_id' => $task->steps()->sole()->id, 'putaway' => $b['intent'],
        ], 'pda-b');
        $this->travel(20)->minutes();
        $found = $this->command($task) + [
            'outcome' => 'destination', 'reason' => 'Unidad cotejada en destino', 'unit' => $b['unit']->code,
            'serials' => "02001\n02002", 'location' => $destination->code, 'destination_id' => $destination->id,
        ];
        $this->post($update, $found)->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->post($update, $found)->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->post($update, array_replace($found, ['reason' => 'Otro informe']))->assertSessionHasErrors('putaway');

        $movement = InventoryMovement::query()->where('movement_type', InventoryMovement::TRANSFER)->sole();
        $this->assertSame($found['operation_key'], $movement->correlation_id);
        $this->assertSame(0, $movement->units_delta);
        $this->assertSame($destination->id, $b['batch']->fresh()->location_id);
        $this->assertSame(['02001', '02002'], $b['batch']->fresh()->serialNumbers());
        $this->assertSame($b['batch']->id, $b['unit']->fresh()->stock_pallet_id);
        $this->assertSame('02', $b['batch']->fresh()->lot);
        $this->assertSame(4, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertSame($movement->id, $task->steps()->sole()->evidence_id);
        $this->post($update, $this->command($task) + ['outcome' => 'close', 'reason' => 'Traslado comprobado'])
            ->assertRedirect($taskPage)->assertSessionHasNoErrors();
        $this->get($taskPage)->assertSee('Mercancía confirmada en destino')->assertSee('Comprobante #'.$movement->id);

        $this->post($close, $scopeClosure)->assertRedirect($pilot)->assertSessionHasNoErrors();
        $this->post($close, $scopeClosure)->assertRedirect($pilot)->assertSessionHasNoErrors();
        $this->post($close, array_replace($scopeClosure, ['reason' => 'Otra decisión']))->assertSessionHasErrors('putaway');
        $this->get($pilot)->assertSee('Piloto cerrado');
        $this->assertDatabaseCount('pilot_protected_locations', 3);
        $this->assertDatabaseCount('putaway_pilot_closures', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'putaway_pilot_closed')->count());
        $this->postJson(route('operational-tasks.putaway'), [
            'movement_id' => $a['creation']['putaway']['movement_id'],
            'unit_id' => $a['unit']->id,
            'operation_key' => (string) Str::uuid(),
        ])->assertConflict()->assertJsonPath('message', 'El piloto está cerrado para este cliente y nave.');

        config(['wms.putaway_laboratory' => false]);
        $this->get($pilot)->assertNotFound();
        $this->get($taskPage)->assertNotFound();
    }

    private function command(OperationalTask $task): array
    {
        return ['version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid()];
    }
}
