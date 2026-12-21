<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\PdaSession;
use App\Models\PickingReplenishment;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\OperationalTasks\WarehouseTaskAutomation;
use App\Services\Pda\PdaIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

final class PdaPickingReplenishmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_assigns_one_replenishment_and_pda_posts_one_verified_transfer(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'first' => $origin, 'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        $this->actingAs($admin)->post(route('picking.replenishment.store'), $scope + [
            'item_id' => $stock[0]->item_id, 'reserve_location_id' => $origin->id, 'picking_location_id' => $destination->id,
            'minimum_units' => 4, 'maximum_units' => 20, 'automatic' => 1, 'operator_id' => $operator->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->artisan('wms:picking-replenishments:plan')->expectsOutput('1 reposiciones planificadas.')->assertSuccessful();
        $this->artisan('wms:picking-replenishments:plan')->expectsOutput('0 reposiciones planificadas.')->assertSuccessful();
        $job = PickingReplenishment::query()->sole();
        $this->assertSame($operator->id, $job->operator_id);
        $this->assertSame(13, $job->quantity_units);
        $reserved = (int) StockReservation::query()->sum('remaining_units');
        config(['warehouse_tasks.scopes' => [$scope + [
            'supervisor_id' => $admin->id, 'enabled' => true, 'since' => now()->subMinute()->toIso8601String(),
        ]]]);
        $automation = app(WarehouseTaskAutomation::class);
        $automation->run();
        $task = OperationalTask::query()->where('source_type', 'replenishment_job')->sole();
        $this->assertSame($operator->id, $task->assignee_id);
        $this->assertSame(0, $automation->run()['created']);

        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA reserva U11'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + ['user_id' => $operator->id, 'pin' => '029513', 'pin_confirmation' => '029513'])->assertOk();
        $login = function () use ($operator, $device): void {
            $this->app['auth']->forgetGuards();
            $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
                ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '029513'])
                ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
            $this->withCookie(PdaIdentity::SESSION_COOKIE, $session);
        };

        $login();
        $lease = $this->postJson(route('pda.tasks.acquire', $task), [
            'version' => $task->version, 'operation_key' => (string) Str::uuid(),
        ])->assertOk()->json('assignment.id');
        $taskCommand = route('pda.tasks.command', $task);
        $command = fn (array $input) => $input + [
            'assignment_id' => $lease, 'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(),
        ];
        $this->postJson($taskCommand, $command(['action' => 'start']))->assertOk();
        $receipt = ['action' => 'confirm_step', 'step_id' => $task->steps()->sole()->id];
        $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('step.job_url', route('pda.replenishments.show', $job));
        $this->postJson($taskCommand, $command($receipt))->assertConflict();
        $this->get(route('pda.replenishments.index'))->assertOk()->assertSee('13 uds.');
        $this->get(route('pda.replenishments.show', $job))->assertOk()->assertSee('Iniciar traslado');
        $route = route('pda.replenishments.execute', $job);
        $start = ['action' => 'start', 'operation_key' => (string) Str::uuid(), 'location' => $origin->code,
            'sku' => $stock[0]->item->sku, 'lot' => $stock[0]->lot];
        $this->postJson($route, ['lot' => 'otro-lote'] + $start)->assertUnprocessable();
        $this->post($route, $start)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($route, $start)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('inventory_movements', 0);
        PdaSession::query()->update(['expires_at' => now()->subSecond()]);
        $this->getJson(route('pda.replenishments.show', $job))->assertUnauthorized();

        $login();
        $confirm = ['action' => 'confirm', 'operation_key' => (string) Str::uuid(), 'location' => $destination->code, 'quantity' => 13];
        $this->postJson($route, ['quantity' => 14] + $confirm)->assertUnprocessable();
        $this->post($route, $confirm)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($route, $confirm)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($route, ['quantity' => 14] + $confirm)->assertConflict();
        $movement = InventoryMovement::query()->sole();
        $this->assertSame($movement->id, $job->fresh()->inventory_movement_id);
        $this->assertSame($destination->id, $movement->to_location_id);
        $this->assertSame(0, $movement->units_delta);
        $this->assertSame(17, $stock[0]->fresh()->quantity_units);
        $this->assertSame(13, (int) StockPallet::query()->where('location_id', $destination->id)->sum('quantity_units'));
        $this->assertSame($reserved, (int) StockReservation::query()->sum('remaining_units'));
        $this->postJson(route('pda.tasks.acquire', $task), [
            'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(),
        ])->assertConflict();
        $this->travel((int) config('operational_tasks.assignment_ttl_seconds') + 1)->seconds();
        $lease = $this->postJson(route('pda.tasks.acquire', $task), [
            'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(),
        ])->assertOk()->json('assignment.id');
        $this->postJson($taskCommand, $command($receipt + ['assignment_id' => $lease]))
            ->assertOk()->assertJsonPath('confirmation.movement_id', $movement->id);
        $this->postJson($taskCommand, $command(['action' => 'close', 'assignment_id' => $lease]))->assertOk();
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_the_destination_maximum_counts_quarantined_stock_without_creating_a_task(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'first' => $origin, 'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        StockPallet::factory()->for($stock[0]->item)->for($destination)->create([
            'lot' => 'CUARENTENA-REP', 'quantity_units' => 20, 'units_per_pallet' => 0, 'full_pallets' => 0,
            'peaks_count' => 0, 'peak_1' => 0, 'blocked_reason' => ReceiptQuarantineCase::BATCH_MARKER.'laboratorio',
            'active' => true, 'status' => StockPallet::STATUS_BLOCKED,
        ]);
        $this->actingAs($admin)->post(route('picking.replenishment.store'), $scope + [
            'item_id' => $stock[0]->item_id, 'reserve_location_id' => $origin->id, 'picking_location_id' => $destination->id,
            'minimum_units' => 4, 'maximum_units' => 20, 'automatic' => 1, 'operator_id' => $operator->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->artisan('wms:picking-replenishments:plan')->expectsOutput('0 reposiciones planificadas.')->assertSuccessful();
        $this->assertDatabaseCount('picking_replenishments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
