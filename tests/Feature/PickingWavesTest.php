<?php

namespace Tests\Feature;

use App\Models\MerchandiseRequest;
use App\Models\PdaSession;
use App\Models\PickingWave;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Pda\PdaIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

class PickingWavesTest extends TestCase
{
    use RefreshDatabase;

    public function test_wave_keeps_each_tote_separate_across_zones_and_hands_off_only_confirmed_units(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_waves_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'parameters' => $parameters, 'scope' => $scope,
            'orders' => $orders, 'warehouse' => $warehouse, 'station' => $station] = PickingWaveFixture::make();
        $stock = StockPallet::query()->sum('quantity_units');
        $held = StockReservation::query()->sum('remaining_units');
        $board = route('picking.index', ['scope' => implode(':', $scope), 'stage' => 'waves']);
        $this->actingAs($admin)->get($board)->assertOk()->assertSee('Crear oleada');
        $this->post(route('picking.waves.store'), $parameters)->assertRedirect($board)->assertSessionHasNoErrors();
        $this->post(route('picking.waves.store'), $parameters)->assertRedirect($board)->assertSessionHasNoErrors();
        $wave = PickingWave::query()->sole();
        $members = $wave->orders()->with('picking.task')->orderBy('id')->get();
        $this->assertCount(2, $members);
        $this->assertNotSame($members[0]->tote, $members[1]->tote);
        $this->get(route('picking.waves.labels', $wave))->assertOk()->assertSee($members[0]->tote);
        $this->post(route('packing.configure', $warehouse), ['enabled' => true])->assertRedirect()->assertSessionHasNoErrors();

        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA U11'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + [
            'user_id' => $operator->id, 'pin' => '029513', 'pin_confirmation' => '029513',
        ])->assertOk();
        $login = function () use ($operator, $device): void {
            $this->app['auth']->forgetGuards();
            $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
                ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '029513'])
                ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
            $this->withCookie(PdaIdentity::SESSION_COOKIE, $session);
        };
        $login();

        $otherTask = $members[1]->picking->task;
        $otherAssignment = $this->postJson(route('pda.tasks.acquire', $otherTask), [
            'version' => $otherTask->version, 'operation_key' => (string) Str::uuid(),
        ])->assertOk()->json('assignment.id');
        $this->postJson(route('pda.tasks.command', $otherTask), [
            'action' => 'start', 'assignment_id' => $otherAssignment, 'version' => $otherTask->fresh()->version,
            'operation_key' => (string) Str::uuid(),
        ])->assertOk();

        foreach ($members as $index => $member) {
            $run = $member->picking;
            $task = $run->task;
            $command = route('pda.tasks.command', $task);
            $read = route('pda.tasks.wave', $task);
            $show = route('pda.tasks.show', $task);
            $payload = fn (array $body = []) => $body + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
            $assignment = $this->postJson(route('pda.tasks.acquire', $task), $payload())->assertOk()->json('assignment.id');
            if ($index === 0) {
                $this->postJson($command, $payload(['action' => 'start', 'assignment_id' => $assignment]))->assertOk();
            }

            foreach ($run->lines()->with('step')->orderBy('operational_task_step_id')->get() as $line) {
                $plan = $line->plan;
                $inputs = ['assignment_id' => $assignment, 'step_id' => $line->step->id];
                $observations = ['quantity_units' => $line->planned_units];
                if ($line->stock_reservation_id !== null) {
                    $this->postJson($command, $payload(['action' => 'start_step'] + $inputs))->assertConflict();
                    $this->getJson($show)->assertOk()->assertJsonPath('wave.required', 'zone')->assertJsonPath('wave.location_code', $plan['location']);
                    $scan = $payload(['assignment_id' => $assignment, 'tote' => $member->tote, 'location' => $plan['location']]);
                    $this->postJson($read, ['tote' => $members[1 - $index]->tote] + $scan)->assertUnprocessable();
                    $this->postJson($read, ['location' => $station->code] + $scan)->assertUnprocessable();
                    $receipt = $this->postJson($read, $scan)->assertOk()->json();
                    $this->postJson($read, $scan)->assertOk()->assertExactJson($receipt);
                    $this->postJson($read, ['location' => $station->code] + $scan)->assertConflict();
                    $this->postJson($command, $payload(['action' => 'start_step'] + $inputs))->assertOk();
                    $observations += ['location' => $plan['location'], 'article' => $plan['sku'], 'lot' => $plan['lot']];

                    if ($index === 0 && $plan['lot'] === 'L-A') {
                        $this->postJson(route('pda.tasks.wave', $otherTask), [
                            'assignment_id' => $otherAssignment, 'version' => $otherTask->fresh()->version,
                            'operation_key' => (string) Str::uuid(), 'tote' => $members[1]->tote, 'location' => $plan['location'],
                        ])->assertConflict()->assertJsonPath('message', 'El carro tiene un paso físico pendiente en otra cubeta. Comprueba esa tarea antes de continuar.');

                        PdaSession::query()->update(['expires_at' => now()->subSecond()]);
                        $this->getJson($show)->assertUnauthorized();
                        $login();
                        $this->travel(6)->minutes();
                        $assignment = $this->postJson(route('pda.tasks.acquire', $task), $payload())->assertOk()->json('assignment.id');
                        $inputs['assignment_id'] = $assignment;
                        $this->getJson($show)->assertOk()->assertJsonPath('physical_uncertain', true)
                            ->assertJsonPath('wave.tote', $member->tote);
                    }
                } else {
                    $observations = ['quantity_units' => 0, 'shortage' => 'Dos unidades sin reserva'];
                }
                $this->postJson($command, $payload(['action' => 'confirm_step', 'observations' => $observations] + $inputs))->assertOk();
            }
            $this->postJson($command, $payload(['action' => 'close', 'assignment_id' => $assignment]))->assertConflict();
            $this->getJson($show)->assertOk()->assertJsonPath('wave.pending_units', $index === 0 ? 2 : 0);
            $sort = $payload(['assignment_id' => $assignment, 'tote' => $member->tote,
                'location' => $station->code, 'order_reference' => $orders[$index]->referenceCode()]);
            $this->postJson($read, ['order_reference' => $orders[1 - $index]->referenceCode()] + $sort)->assertUnprocessable();
            $this->postJson($read, $sort)->assertOk();
            $close = $payload(['action' => 'close', 'assignment_id' => $assignment]);
            $this->postJson($command, $close)->assertOk()->assertJsonPath('status', 'closed');
            $this->postJson($command, $close)->assertOk()->assertJsonPath('status', 'closed');
            $this->assertSame($index === 0 ? 12 : 6, array_sum($run->fresh()->handoff['quantities']));
            $this->assertSame($index === 0 ? 2 : 0, array_sum($run->fresh()->handoff['pending']));
            $this->assertDatabaseHas('packing_jobs', ['merchandise_request_id' => $orders[$index]->id,
                'preparation_key' => $run->preparation_uuid]);
        }

        $this->assertEquals($stock, StockPallet::query()->sum('quantity_units'));
        $this->assertEquals($held, StockReservation::query()->sum('remaining_units'));
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('picking_wave_events', 5);
        $this->assertDatabaseCount('packing_jobs', 2);
        $this->assertSame(['L-A', 'L-B'], array_column($members[0]->picking->fresh()->handoff['allocations'], 'lot'));
    }

    public function test_wave_creation_is_atomic_scoped_and_disabled_by_default(): void
    {
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'parameters' => $parameters, 'orders' => $orders] = PickingWaveFixture::make();
        $url = route('picking.waves.store');
        $this->actingAs($admin)->postJson($url, $parameters)->assertNotFound();
        config(['wms.picking_waves_laboratory' => true]);
        $this->actingAs($operator)->postJson($url, $parameters)->assertForbidden();
        $this->actingAs($admin)->postJson($url, ['capacity' => 1] + $parameters)->assertUnprocessable();
        $otherOrder = MerchandiseRequest::factory()->create(['requested_date' => today()]);
        $this->postJson($url, ['order_ids' => [$orders[0]->id, $otherOrder->id]] + $parameters)->assertNotFound();
        $orders[1]->update(['requested_date' => today()->addDay()]);
        $this->postJson($url, $parameters)->assertUnprocessable();
        $this->assertDatabaseCount('picking_waves', 0);
        $this->assertDatabaseCount('guided_pickings', 0);
        $this->assertDatabaseCount('operational_tasks', 0);
        $orders[1]->update(['requested_date' => today()]);
        $this->postJson($url, $parameters)->assertRedirect();
        $this->postJson($url, ['cart' => 'OTHER'] + $parameters)->assertConflict();

        $ungranted = User::factory()->withRole($admin->role)->create();
        $this->actingAs($ungranted)->get(route('picking.waves.labels', PickingWave::query()->sole()))->assertNotFound();
        $this->postJson($url, $parameters)->assertNotFound();
        $this->assertSame(2, DB::table('picking_wave_orders')->count());
    }
}
