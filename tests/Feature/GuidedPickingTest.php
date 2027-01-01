<?php

namespace Tests\Feature;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\PdaDevice;
use App\Models\PdaSession;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PackingStation;
use App\Services\Stock\PickingShortageCounts;
use App\Services\Stock\StockAvailability;
use App\Services\Stock\StockReservations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GuidedPickingFixture;
use Tests\TestCase;

class GuidedPickingTest extends TestCase
{
    use RefreshDatabase;

    public static function firstPalletPlacement(): array
    {
        return ['calle' => [false], 'sin ubicar' => [true]];
    }

    public function test_board_sorts_by_urgency_and_date_and_rejects_an_ungranted_scope(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'order' => $order,
            'operator' => $operator, 'records' => $records] = GuidedPickingFixture::make();
        $order->update(['requested_date' => today()->addDays(3), 'service_level' => MerchandiseRequestServiceLevel::STANDARD_24H]);
        $near = MerchandiseRequest::factory()->for($client)->create(['requested_date' => today()->addDay(), 'service_level' => MerchandiseRequestServiceLevel::STANDARD_24H]);
        $urgent = MerchandiseRequest::factory()->for($client)->create(['requested_date' => today()->addDays(4), 'service_level' => MerchandiseRequestServiceLevel::SAME_DAY]);
        foreach ([$near, $urgent] as $entry) {
            $entry->lines()->save($records['LOTE-NUEVO']['line']->replicate());
        }

        $scope = $client->id.':'.$warehouse->id;
        $this->actingAs($admin)->get(route('picking.index', ['scope' => $scope, 'stage' => 'pending']))
            ->assertOk()->assertSeeInOrder([$urgent->referenceCode(), $near->referenceCode(), $order->referenceCode()]);
        $ungranted = User::factory()->withRole($admin->role)->create();
        $this->actingAs($ungranted)->get(route('picking.index', ['scope' => $scope]))->assertNotFound();
        $this->postJson(route('picking.store'), [
            'order_id' => $order->id, 'warehouse_id' => $warehouse->id,
            'operator_id' => $operator->id, 'operation_key' => (string) Str::uuid(),
        ])->assertNotFound();
        $this->assertDatabaseCount('guided_pickings', 0);
    }

    public function test_workload_and_personal_queue_use_next_zone_after_priority(): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'client' => $client, 'warehouse' => $warehouse, 'scope' => $scope,
            'operator' => $operator, 'records' => $records] = GuidedPickingFixture::make();
        $other = User::factory()->withRole($operator->role)->create(['name' => 'Otro operario']);
        OperationalTaskScope::query()->create($scope + ['user_id' => $other->id, 'enabled' => true]);
        $picking = app(GuidedPicking::class);
        $runs = [];
        foreach ([
            ['ZONA-B', 'B-05', 8, $operator, false], ['ZONA-A', 'A-03', 4, $operator, false],
            ['ZONA-C', 'C-02', 6, $operator, true], ['ZONA-A', 'A-04', 5, $other, false],
        ] as [$zone, $code, $quantity, $worker, $urgent]) {
            $order = MerchandiseRequest::factory()->for($client)->create([
                'requested_date' => $urgent ? today() : today()->addDays(2),
                'service_level' => $urgent ? MerchandiseRequestServiceLevel::SAME_DAY : MerchandiseRequestServiceLevel::STANDARD_24H,
            ]);
            $line = $order->lines()->save($records['LOTE-NUEVO']['line']->replicate()->fill(['requested_units' => $quantity]));
            $location = Location::factory()->for($warehouse)->create(['zone' => $zone, 'code' => $code, 'active' => true]);
            $stock = StockPallet::factory()->for($line->item)->for($location)->create([
                'lot' => 'LAB-'.$code, 'quantity_units' => $quantity, 'units_per_pallet' => 0, 'full_pallets' => 0, 'peaks_count' => 0, 'peak_1' => 0,
            ]);
            app(StockReservations::class)->revise($order, $line->id, $stock->id, $quantity, (string) Str::uuid(), $admin);
            $runs[] = $picking->create($admin, $order->id, $warehouse->id, $worker->id, (string) Str::uuid());
        }

        $this->actingAs($admin)->get(route('picking.index', ['stage' => 'working', 'operator' => $operator->id]))
            ->assertOk()->assertSee('3 tareas · 18 uds. por comprobar')
            ->assertSeeInOrder(['ZONA-C', 'ZONA-A', 'ZONA-B'])->assertDontSee($runs[3]->order->referenceCode());
        $this->get(route('picking.index', ['stage' => 'risk']))->assertOk()->assertSee($runs[2]->order->referenceCode())
            ->assertDontSee($runs[0]->order->referenceCode());

        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $device = $this->postJson(route('pda.devices.store'), $scope + ['label' => 'PDA Cola de ensayo'])
            ->assertOk()->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();
        $this->postJson(route('pda.pins.store'), $scope + [
            'user_id' => $operator->id, 'pin' => '072915', 'pin_confirmation' => '072915',
        ])->assertOk();
        $this->app['auth']->forgetGuards();
        $session = $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device)
            ->postJson(route('pda.login'), ['email' => $operator->email, 'pin' => '072915'])
            ->assertOk()->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();

        $this->withCookie(PdaIdentity::SESSION_COOKIE, $session)->getJson(route('pda.tasks.index', ['queue' => 'picking']))
            ->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $runs[2]->task->id)->assertJsonPath('data.0.picking_location', 'C-02')
            ->assertJsonPath('data.1.id', $runs[1]->task->id)->assertJsonPath('data.2.id', $runs[0]->task->id)
            ->assertJsonPath('picking_workload', ['tasks' => 3, 'units' => 18, 'at_risk' => 1]);
        $this->getJson(route('pda.tasks.show', $runs[3]->task))->assertNotFound();
    }

    #[DataProvider('firstPalletPlacement')]
    public function test_order_is_picked_on_the_pda_and_handed_off_with_shortages_without_stock_movements(bool $pendingPlacement): void
    {
        $this->withoutVite();
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'order' => $order, 'warehouse' => $warehouse, 'scope' => $scope,
            'operator' => $operator, 'records' => $records] = GuidedPickingFixture::make();
        if ($pendingPlacement) {
            $records['LOTE-P']['stock']->update([
                'location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $warehouse->id,
            ]);
        }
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
        $second = User::factory()->withRole($operator->role)->create();
        OperationalTaskScope::query()->create($scope + ['user_id' => $second->id, 'enabled' => true]);
        $this->get(route('picking.index', ['stage' => 'working']))->assertOk()->assertSee('Reasignar preparación');
        foreach ([$second->id, $operator->id] as $operatorId) {
            $this->post(route('picking.manage', $run), [
                'action' => 'reassign', 'operator_id' => $operatorId, 'reason' => 'Relevo de prueba',
                'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(),
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($operatorId, $task->fresh()->assignee_id);
            $this->post(route('picking.store'), $parameters)->assertRedirect()->assertSessionHasNoErrors();
        }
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
                $this->getJson(route('pda.tasks.show', $task))->assertOk()->assertJsonPath('step.picking.fast_label', true)
                    ->assertJsonPath('step.locations.0.location', $pendingPlacement
                        ? $plan->plan['location_label'] : $plan->plan['location'].' · '.$plan->plan['location_label'])
                    ->assertJsonPath('step.picking.placement_notice', $pendingPlacement ? StockPallet::PENDING_PLACEMENT_NOTICE : null);
                if (! $pendingPlacement) {
                    $this->postJson($route, array_replace($request, ['observations' => ['quantity_units' => 0, 'shortage' => 'Palé no localizado']]))
                        ->assertUnprocessable();
                }
                $this->postJson($route, array_replace($request, ['observations' => ['location' => 'OTRA'] + $observations]))
                    ->assertUnprocessable();
                $this->assertNotSame(OperationalTaskStep::CONFIRMED, $step->fresh()->status);
                $quick = collect($observations)->only(['quantity_units', 'location', 'logistic_unit'])->all();
                $this->postJson($route, array_replace($request, ['observations' => ['logistic_unit' => 'WMS-INCORRECTA'] + $quick]))
                    ->assertUnprocessable();
                $this->postJson($route, array_replace($request, ['observations' => ['lot' => 'LOTE-AJENO'] + $quick]))
                    ->assertUnprocessable();
                $request['observations'] = $quick;
                if (! $pendingPlacement) {
                    $location = Location::query()->findOrFail($plan->plan['location_id']);
                    LocationCodeAlias::remember($location, $location->code);
                    $location->update(['code' => 'PRU-CALLE-101']);
                }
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

        $this->assertDatabaseCount('guided_picking_shortages', 2);
        $this->assertDatabaseHas('guided_picking_shortages', [
            'location_id' => $records['LOTE-NUEVO']['location']->id, 'missing_units' => 3,
            'confirmed_by' => $operator->id, 'reason' => 'Solo cinco unidades encontradas',
        ]);
        $this->assertDatabaseHas('guided_picking_shortages', ['location_id' => null, 'missing_units' => 6]);
        $this->actingAs($admin)->get(route('picking.index', ['stage' => 'incident']))
            ->assertOk()->assertSee('9 pendientes')->assertSee('Disponible para packing');
        $this->get(route('picking.index', ['stage' => 'prepared']))->assertOk()->assertDontSee($order->referenceCode());

        $continue = ['action' => 'continue', 'operator_id' => $operator->id,
            'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid()];
        $this->postJson(route('picking.manage', $run), $continue)->assertUnprocessable();
        $this->assertEquals($startingHeld, StockReservation::query()->sum('remaining_units'));
        $this->assertDatabaseHas('guided_picking_shortages', ['missing_units' => 3, 'released_units' => 0]);

        [$late, $early] = GuidedPickingFixture::alternatives($records['LOTE-NUEVO']['stock']);
        if ($pendingPlacement) {
            $early->update(['location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $warehouse->id]);
        }
        DB::table('stock_pallets')->where('id', $early->id)->update(['peak_1' => 2]);
        $this->get(route('picking.index', ['stage' => 'incident', 'proposal' => $run->id]))
            ->assertOk()->assertSee('ALT-TARDIO')->assertDontSee('ALT-PREFERENTE');
        DB::table('stock_pallets')->where('id', $early->id)->update(['peak_1' => 0]);
        $this->get(route('picking.index', ['stage' => 'incident', 'proposal' => $run->id]))
            ->assertOk()->assertSeeInOrder(['ALT-PREFERENTE', 'ALT-TARDIO']);
        $this->post(route('picking.manage', $run), $continue)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('picking.manage', $run), $continue)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson(route('picking.manage', $run), array_replace($continue, ['operation_key' => (string) Str::uuid()]))->assertConflict();
        $round = GuidedPickingRun::query()->where('continued_from_id', $run->id)->sole();
        $this->assertSame($handoff, app(GuidedPicking::class)->handoff($order->id, $warehouse->id, $run->preparation_uuid));
        $this->assertDatabaseHas('guided_picking_shortages', ['missing_units' => 3, 'released_units' => 3]);
        $this->assertSame(5, app(StockAvailability::class)->eligibleUnits($records['LOTE-NUEVO']['stock']->fresh()));
        $this->assertEquals($startingHeld + 6, StockReservation::query()->sum('remaining_units'));
        $this->assertEquals($startingStock + 12, StockPallet::query()->sum('quantity_units'));
        $this->assertSame([$early->id, $late->id], $round->lines()->orderBy('id')->pluck('stock_pallet_id')->all());
        $this->assertSame([4, 5], $round->lines()->orderBy('id')->pluck('planned_units')->all());

        $login();
        $next = $round->task;
        $nextRoute = route('pda.tasks.command', $next);
        $nextPayload = fn (array $body = []) => $body + ['operation_key' => (string) Str::uuid(), 'version' => $next->fresh()->version];
        $nextAssignment = $this->postJson(route('pda.tasks.acquire', $next), $nextPayload())->assertOk()->json('assignment.id');
        $this->postJson($nextRoute, $nextPayload(['action' => 'start', 'assignment_id' => $nextAssignment]))->assertOk();
        foreach ($round->lines()->with('step')->orderBy('id')->get() as $line) {
            $input = ['step_id' => $line->step->id, 'assignment_id' => $nextAssignment];
            $this->postJson($nextRoute, $nextPayload($input + ['action' => 'start_step']))->assertOk();
            $this->postJson($nextRoute, $nextPayload($input + ['action' => 'confirm_step', 'observations' => [
                'quantity_units' => $line->planned_units,
                ...($line->plan['location'] !== null ? ['location' => $line->plan['location']] : []),
                'article' => $line->plan['sku'], 'lot' => $line->plan['lot'],
            ]]))->assertOk();
        }
        $this->postJson($nextRoute, $nextPayload(['action' => 'close', 'assignment_id' => $nextAssignment]))->assertOk();
        $secondHandoff = app(GuidedPicking::class)->handoff($order->id, $warehouse->id, $round->preparation_uuid);
        $this->assertSame([$records['LOTE-NUEVO']['line']->id => 9], $secondHandoff['quantities']);
        $this->assertNotSame($handoff['preparation_uuid'], $secondHandoff['preparation_uuid']);
        $this->assertSame($handoff, app(GuidedPicking::class)->handoff($order->id, $warehouse->id, $run->preparation_uuid));
        $this->assertSame([], $secondHandoff['pending']);
        $this->assertDatabaseCount('guided_picking_shortages', 2);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->actingAs($admin)->get(route('picking.index', ['stage' => 'prepared']))->assertOk()
            ->assertSee($order->referenceCode())->assertSee('Tanda anterior');

        $this->assertNotSame($run->preparation_uuid, $round->preparation_uuid);
        $this->assertDatabaseCount('packing_jobs', 2);
        $this->assertDatabaseCount('goods_dispatches', 1);
        $this->get(route('picking.index', ['stage' => 'prepared']))->assertOk()
            ->assertSee(route('picking.pack', $run))->assertSee(route('picking.pack', $round));
        $this->post(route('picking.pack', $run))->assertRedirect(route('packing.show', $job->id));
        $secondJob = DB::table('packing_jobs')->where('preparation_key', $round->preparation_uuid)->sole();
        $this->assertSame([$records['LOTE-NUEVO']['line']->id => 9], array_column(json_decode($secondJob->lines, true), 'quantity', 'line_id'));
        $this->assertSame($handoff['quantities'], array_column(json_decode(DB::table('packing_jobs')->find($job->id)->lines, true), 'quantity', 'line_id'));
        $this->post(route('picking.pack', $round))->assertRedirect(route('packing.show', $secondJob->id));
        $this->actingAs($operator)->post(route('packing.add', $secondJob->id), $box + [
            'operation_key' => (string) Str::uuid(), 'contents' => $secondHandoff['quantities'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $advanceSecond = route('packing.advance', $secondJob->id);
        $this->post($advanceSecond, ['action' => 'confirm'])->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($advanceSecond, ['action' => 'handoff'])->assertConflict();
        $this->assertNull($round->fresh()->goods_dispatch_id);
        $this->assertDatabaseCount('inventory_movements', 0);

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
        $this->assertEqualsCanonicalizing([60, 66], $packages->pluck('quantity_units')->all());
        foreach ($packages as $package) {
            $manifests->scan($manifest, $package->code, $operator, PdaDevice::query()->sole());
        }
        $manifests->sign($manifest, 'Firma ficticia', $operator, 'pda');
        $this->assertDatabaseCount('inventory_movements', 0);
        $depart = route('dispatch-manifests.depart', [$manifest, $dispatch]);
        $this->actingAs($admin)->post($depart)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($depart)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals($startingStock + 12 - 126, StockPallet::query()->sum('quantity_units'));
        $this->assertSame(-126, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sum('units_delta'));
        $this->assertSame(4, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());
        $this->assertSame(MerchandiseRequest::STATUS_PARTIALLY_FULFILLED, $order->fresh()->status);

        $this->assertEquals(9, StockReservation::query()->sum('remaining_units'));
        $this->actingAs($operator)->post($advanceSecond, ['action' => 'handoff'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($advanceSecond, ['action' => 'handoff'])->assertRedirect()->assertSessionHasNoErrors();
        $finalDispatch = GoodsDispatch::query()->findOrFail($round->fresh()->goods_dispatch_id);
        $this->assertNotSame($dispatch->id, $finalDispatch->id);
        $this->assertSame(2, $finalDispatch->shipment_sequence);
        $this->assertSame(9, $finalDispatch->loadedUnitsCount());
        $this->assertEquals($startingStock + 12 - 126, StockPallet::query()->sum('quantity_units'));
        $this->assertSame(-126, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sum('units_delta'));

        $secondManifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $service->id, 'departure_date' => '2026-12-29',
            'cutoff_at' => $service->cutoffFor('2026-12-29'), 'vehicle_type' => 'rigid',
            'vehicle_plate' => 'LAB-CONJUNTO-B', 'created_by' => $admin->id,
        ]);
        $manifests->assign($secondManifest, $finalDispatch->id, $admin);
        $package = $secondManifest->units()->sole();
        $this->assertSame(9, $package->quantity_units);
        $manifests->scan($secondManifest, $package->code, $operator, PdaDevice::query()->sole());
        $manifests->sign($secondManifest, 'Firma segunda tanda', $operator, 'pda');
        $departSecond = route('dispatch-manifests.depart', [$secondManifest, $finalDispatch]);
        $this->actingAs($admin)->post($departSecond)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($departSecond)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals($startingStock + 12 - 135, StockPallet::query()->sum('quantity_units'));
        $this->assertEquals(0, StockReservation::query()->sum('remaining_units'));
        $this->assertSame(-135, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sum('units_delta'));
        $this->assertSame(6, InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->count());

        $missingLocation = $records['LOTE-NUEVO']['location'];
        $missingLocation->update(['zone' => 'LAB-FALTANTE']);
        $recounter = User::factory()->create(['role_id' => $operator->role_id]);
        StockInventorySchedule::query()->create([
            'created_by' => $admin->id,
            'scope' => $scope + ['zone' => 'LAB-FALTANTE', 'counter_id' => $operator->id, 'recounter_id' => $recounter->id],
            'interval_days' => 7, 'next_date' => today(),
        ]);

        $counts = app(PickingShortageCounts::class);
        $this->assertSame(1, $counts->generate());
        $this->assertSame(0, $counts->generate());
        $session = StockInventorySession::query()->where('mode', 'blind')->sole();
        $this->assertSame($records['LOTE-NUEVO']['stock']->id, $session->countLines()->sole()->stock_pallet_id);
        $this->assertSame(3, $session->scope_filters['missing_units']);
        $this->assertDatabaseCount('inventory_shortage_cursors', 1);
        $this->assertSame(-135, (int) InventoryMovement::query()->where('movement_type', InventoryMovement::DISPATCH)->sum('units_delta'));
        $this->assertDatabaseCount('inventory_movements', 6);

        $this->get(route('picking.index', ['order' => $order->id]))->assertOk()
            ->assertSeeInOrder([$run->preparation_uuid, $round->preparation_uuid]);
    }
}
