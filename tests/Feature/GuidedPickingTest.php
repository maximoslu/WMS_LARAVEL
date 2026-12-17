<?php

namespace Tests\Feature;

use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskStep;
use App\Models\PdaDevice;
use App\Models\PdaSession;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PackingStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\GuidedPickingFixture;
use Tests\TestCase;

class GuidedPickingTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_is_picked_on_the_pda_and_handed_off_with_shortages_without_stock_movements(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'order' => $order, 'warehouse' => $warehouse, 'scope' => $scope,
            'operator' => $operator, 'records' => $records] = GuidedPickingFixture::make();
        $startingStock = StockPallet::query()->sum('quantity_units');
        $startingHeld = StockReservation::query()->sum('remaining_units');
        $parameters = ['order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'operator_id' => $operator->id, 'operation_key' => (string) Str::uuid()];
        $this->actingAs($admin)->get(route('picking.index'))->assertOk()->assertSee($order->referenceCode());
        $this->post(route('picking.store'), $parameters)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('picking.store'), $parameters)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('picking.store'), array_replace($parameters, ['operation_key' => (string) Str::uuid()]))
            ->assertUnprocessable();
        $run = GuidedPickingRun::query()->sole();
        $task = $run->task;
        $steps = $task->steps()->orderBy('position')->get();
        $planned = $run->lines()->orderBy('id')->get();
        $this->assertSame(['LOTE-P', 'LOTE-K', 'LOTE-PRIMERO', 'LOTE-NUEVO', null], $planned
            ->map(fn ($line) => $line->plan['lot'] ?? null)->all());
        $this->assertNotNull(app(MerchandiseRequestCancellationService::class)->blockingReason($order));
        $this->get(route('picking.index'))->assertOk()->assertSee('Preparaciones y entregas');
        $this->post(route('packing.configure', $warehouse), ['enabled' => true, 'instructions' => 'Proteger los artículos frágiles.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('packing_jobs', 0);

        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA Almacén de ensayo'])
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
        $this->getJson(route('pda.tasks.index'))->assertOk()->assertJsonPath('data.0.source_type', 'picking');
        $route = route('pda.tasks.command', $task);
        $payload = fn (array $body = []) => $body + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
        $assignment = $this->postJson(route('pda.tasks.acquire', $task), $payload())->assertOk()->json('assignment.id');
        $this->postJson($route, $payload(['action' => 'start', 'assignment_id' => $assignment]))->assertOk();
        $this->postJson($route, $payload(['action' => 'pause', 'assignment_id' => $assignment, 'reason' => 'Cambio de turno']))->assertOk();
        PdaSession::query()->update(['expires_at' => now()->subSecond()]);
        $this->getJson(route('pda.tasks.show', $task))->assertUnauthorized();
        $login();
        $this->travel(6)->minutes();
        $assignment = $this->postJson(route('pda.tasks.acquire', $task), $payload())->assertOk()->json('assignment.id');
        $this->postJson($route, $payload(['action' => 'resume', 'assignment_id' => $assignment]))->assertOk();

        foreach ($steps as $index => $step) {
            $plan = $planned[$index];
            $input = ['step_id' => $step->id, 'assignment_id' => $assignment];
            $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('step.id', $step->id);
            if ($step->kind === 'physical') {
                $this->postJson($route, $payload($input + ['action' => 'start_step']))->assertOk();
            }
            $observations = match ($index) {
                3 => ['quantity_units' => 5, 'shortage' => 'Solo cinco unidades encontradas'],
                4 => ['quantity_units' => 0, 'shortage' => 'Sin partida apta en la nave'],
                default => ['quantity_units' => $plan->planned_units],
            };
            if ($index !== 4) {
                $observations += array_filter([
                    'article' => $plan->plan['sku'], 'location' => $plan->plan['location'],
                    'lot' => $plan->plan['lot'], 'logistic_unit' => $plan->plan['logistic_unit'],
                ]);
            }
            $request = $payload($input + ['action' => 'confirm_step', 'observations' => $observations]);
            if ($index === 0) {
                $this->postJson($route, array_replace($request, ['observations' => ['location' => 'OTRA'] + $observations]))
                    ->assertUnprocessable();
                $this->assertNotSame(OperationalTaskStep::CONFIRMED, $step->fresh()->status);
            }
            $receipt = $this->postJson($route, $request)->assertOk()
                ->assertJsonPath('confirmation.quantity_units', $observations['quantity_units'])->json();
            $this->postJson($route, $request)->assertOk()->assertExactJson($receipt);
        }

        $close = $payload(['action' => 'close', 'assignment_id' => $assignment]);
        $this->postJson($route, $close)->assertOk()->assertJsonPath('status', 'closed');
        $this->postJson($route, $close)->assertOk()->assertJsonPath('status', 'closed');
        $handoff = app(GuidedPicking::class)->handoff($order->id, $warehouse->id, $run->preparation_uuid);
        $this->assertSame(126, array_sum($handoff['quantities']));
        $this->assertSame([$records['LOTE-NUEVO']['line']->id => 9], $handoff['pending']);
        $this->assertSame($records['LOTE-P']['unit']->code, $handoff['allocations'][0]['logistic_unit']);
        $this->assertSame([1], $handoff['allocations'][1]['peak_slots']);
        $this->assertEquals($startingStock, StockPallet::query()->sum('quantity_units'));
        $this->assertEquals($startingHeld, StockReservation::query()->sum('remaining_units'));
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(MerchandiseRequest::STATUS_PENDING, $order->fresh()->status);
        $this->actingAs($admin)->get(route('picking.index'))->assertOk()->assertSee('9 pendientes')->assertSee('Disponible para packing');
        config(['deca.dispatch.enabled' => false]);
        $job = DB::table('packing_jobs')->sole();
        $this->assertSame($run->preparation_uuid, $job->preparation_key);
        $this->assertSame($handoff['quantities'], array_column(json_decode($job->lines, true), 'quantity', 'line_id'));
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->get(route('packing.index', ['warehouse' => $warehouse->id]))->assertOk()->assertSee($order->referenceCode());
        $this->get(route('packing.show', $job->id))->assertOk()->assertSee('126 uds. preparadas')->assertSee('9 uds. pendientes')
            ->assertSee('Proteger los artículos frágiles.');

        $add = route('packing.add', $job->id);
        $advance = route('packing.advance', $job->id);
        $reopen = route('packing.reopen', $job->id);
        $box = ['packaging' => 'box', 'weight_g' => 1350, 'width_mm' => 180, 'length_mm' => 300, 'height_mm' => 170];
        $line = array_key_first($handoff['quantities']);
        $first = $box + ['operation_key' => (string) Str::uuid(), 'contents' => [$line => 60]];
        $this->actingAs($operator)->post($add, $first)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($add, $first)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($advance, ['action' => 'confirm'])->assertUnprocessable();
        $second = $handoff['quantities'];
        $second[$line] -= 60;
        $incorrect = $second;
        $incorrect[$line]++;
        $this->postJson($add, $box + ['operation_key' => (string) Str::uuid(), 'contents' => $incorrect])
            ->assertUnprocessable()->assertJsonValidationErrors('contents');
        $added = ['weight_g' => 1900] + $box + ['operation_key' => (string) Str::uuid(), 'contents' => $second];
        $this->post($add, $added)->assertRedirect()->assertSessionHasNoErrors();
        $parcels = DB::table('packing_parcels')->orderBy('id')->get();
        $this->assertCount(2, $parcels);
        $label = route('packing.label', [$job->id, $parcels[0]->id]);
        $this->get($label)->assertOk()->assertSee($parcels[0]->code);
        $this->get($label)->assertOk()->assertSee($parcels[0]->code);
        $this->assertDatabaseCount('packing_parcels', 2);
        $this->post($advance, ['action' => 'confirm'])->assertRedirect()->assertSessionHasNoErrors();

        $correction = ['reason' => 'Sustituir un embalaje deteriorado', 'operation_key' => (string) Str::uuid()];
        $this->postJson($reopen, $correction)->assertForbidden();
        $this->actingAs($admin)->post($reopen, $correction)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['event' => 'packing.reopened', 'user_id' => $admin->id]);
        $this->actingAs($operator)->post(route('packing.void', [$job->id, $parcels[1]->id]))->assertRedirect();
        $this->get(route('packing.label', [$job->id, $parcels[1]->id]))->assertNotFound();
        $this->post($add, ['operation_key' => (string) Str::uuid()] + $added)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($advance, ['action' => 'confirm'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($reopen, $correction)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('packing_jobs', ['id' => $job->id, 'state' => 'packed']);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'packing.reopened')->count());

        $this->actingAs($operator)->postJson($advance, ['action' => 'handoff', 'dispatch_id' => 999])->assertConflict();
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->post($advance, ['action' => 'handoff'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($advance, ['action' => 'handoff'])->assertRedirect()->assertSessionHasNoErrors();
        $dispatch = GoodsDispatch::query()->sole();
        $this->assertSame(126, $dispatch->loadedUnitsCount());
        $this->assertDatabaseHas('packing_jobs', ['id' => $job->id, 'goods_dispatch_id' => $dispatch->id, 'state' => 'handed']);
        $this->assertSame([60, 66], array_column(app(PackingStation::class)->handoffParcelsForDispatch(
            $dispatch->id, $scope['client_id'], $scope['warehouse_id'],
        ), 'quantity_units'));
        $this->assertEquals($startingStock, StockPallet::query()->sum('quantity_units'));
        $this->assertEquals($startingHeld, StockReservation::query()->sum('remaining_units'));
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->actingAs($admin)->postJson($reopen, ['operation_key' => (string) Str::uuid()] + $correction)->assertConflict();
        $this->post(route('picking.pack', $run))->assertRedirect(route('packing.show', $job->id));
        $this->patchJson(route('dispatches.update-status', $dispatch), ['status' => GoodsDispatch::STATUS_SENT])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $service = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'LAB-ID',
            'service' => 'Regional', 'zone' => 'Muelle de ensayo', 'timezone' => 'Europe/Madrid',
            'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $manifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $service->id, 'departure_date' => '2026-12-28',
            'cutoff_at' => $service->cutoffFor('2026-12-28'), 'vehicle_type' => 'rigid',
            'vehicle_plate' => 'LAB-CONJUNTO', 'created_by' => $admin->id,
        ]);
        $manifests = app(DispatchManifestWorkflow::class);
        $manifests->assign($manifest, $dispatch->id, $admin);
        $packages = $manifest->units()->orderBy('id')->get();
        $this->assertSame([60, 66], $packages->pluck('quantity_units')->all());
        foreach ($packages as $package) {
            $manifests->scan($manifest, $package->code, $operator, PdaDevice::query()->sole());
        }
        $manifests->sign($manifest, 'Firma ficticia', $operator, 'pda');
        $this->assertDatabaseCount('inventory_movements', 0);
        $depart = route('dispatch-manifests.depart', [$manifest, $dispatch]);
        $this->actingAs($admin)->post($depart)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($depart)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals($startingStock - 126, StockPallet::query()->sum('quantity_units'));
        $this->assertSame(-126, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sum('units_delta'));
        $this->assertSame(4, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());
        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $order->fresh()->status);
    }
}
