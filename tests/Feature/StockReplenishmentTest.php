<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PutawayPilot;
use App\Services\Stock\StockPutaway;
use App\Services\Stock\StockReservations;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\PutawayFixture;
use Tests\Support\ReplenishmentFixture;
use Tests\TestCase;

final class StockReplenishmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_cycles_keep_six_receipts_and_nine_transfers_with_fifty_placed_and_ten_in_custody(): void
    {
        $this->closedSixtyUnitPilot();
    }

    private function closedSixtyUnitPilot(): array
    {
        config(['wms.putaway_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'waiting' => $waiting,
            'origin' => $origin, 'destinations' => $destinations, 'units' => $units] = ReplenishmentFixture::make();
        $reserved = $units['C'];
        $reserved['batch']->client->forceFill(['stock_reservations_enabled_at' => now()])->save();
        $order = MerchandiseRequest::factory()->for($reserved['batch']->client)->create();
        $line = $order->lines()->create([
            'item_id' => $reserved['batch']->item_id, 'lot' => $reserved['batch']->lot,
            'units_per_pallet' => 10, 'requested_pallets' => 1, 'requested_units' => 10,
        ]);
        $reservation = app(StockReservations::class)->revise($order, $line->id, $reserved['batch']->id, 10, (string) Str::uuid(),
            $admin, logisticUnitId: $reserved['unit']->id, serials: $reserved['serials']);
        foreach (['A', 'B'] as $index => $tag) {
            $task = $this->create($admin, $units[$tag]);
            $this->move($operator, $task, $units[$tag], $destinations[$index]);
            $this->close($admin, $task);
        }
        $this->assertArea($waiting, $origin, 40, 0);

        foreach (['C', 'D', 'E', 'F'] as $tag) {
            $entry = $units[$tag];
            $task = $this->create($admin, $entry, ['replenishment_destination_id' => $origin->id]);
            $transfer = $this->move($operator, $task, $entry, $origin, replay: true);
            $this->assertDatabaseHas('inventory_movements', [
                'id' => $transfer, 'stock_pallet_id' => $entry['batch']->id, 'movement_type' => InventoryMovement::TRANSFER,
                'from_location_id' => $waiting->id, 'to_location_id' => $origin->id, 'units_delta' => 0,
            ]);
            $this->close($admin, $task);
            if ($tag === 'F') {
                continue;
            }
            $putaway = $this->create($admin, $entry, ['replenishment_transfer_id' => $transfer]);
            $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $putaway->id,
                'receipt_movement_id' => $entry['movement']->id, 'origin_location_id' => $origin->id, 'replenishment_transfer_id' => $transfer]);
            if ($tag === 'D') {
                $this->assertArea($waiting, $origin, 20, 10);
                $assignment = $this->start($operator, $putaway);
                $intent = ReplenishmentFixture::intent($entry, $destinations[3]);
                $this->command($operator, $putaway, 'start_step', $assignment, $intent);
                $putaway->fresh()->forceFill(['assignment_expires_at' => now()->subMinute()])->save();
                $this->command($admin, $putaway, 'reconcile_step', extra: ['reason' => 'Sin cobertura', 'resolution' => 'unknown']);
                $this->assertArea($waiting, $origin, 20, 10);
                $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $putaway->id, 'held_location_id' => $destinations[3]->id]);
                try {
                    app(PutawayPilot::class)->close($admin, ...array_values($scope + ['key' => (string) Str::uuid(), 'reason' => 'Corte']));
                    $this->fail('El cierre debe conservar la instrucción incierta.');
                } catch (HttpExceptionInterface $error) {
                    $this->assertSame(409, $error->getStatusCode());
                }
                $this->command($admin, $putaway, 'reconcile_step', intent: $intent,
                    extra: ['reason' => 'Ubicación y series cotejadas', 'resolution' => 'confirmed'], replay: true);
            } else {
                $this->move($operator, $putaway, $entry, $destinations[$tag === 'C' ? 2 : 4]);
            }
            $this->close($admin, $putaway);
        }
        $this->assertArea($waiting, $origin, 0, 10);
        $this->assertSame(50, (int) StockPallet::query()->whereIn('location_id', $destinations->pluck('id'))->sum('quantity_units'));
        $this->assertSame(60, (int) StockPallet::query()->sum('quantity_units'));
        $this->assertSame(6, InventoryMovement::query()->where('movement_type', InventoryMovement::RECEIPT)->count());
        $this->assertSame(9, InventoryMovement::query()->where('movement_type', InventoryMovement::TRANSFER)->where('units_delta', 0)->count());
        $this->assertSame(4, DB::table('stock_putaways')->whereNotNull('replenishment_destination_id')->whereNotNull('transfer_id')->count());
        foreach ($units as $entry) {
            $batch = $entry['batch']->fresh();
            $this->assertSame($entry['batch']->lot, $batch->lot);
            $this->assertSame($entry['serials'], $batch->serialNumbers());
            $this->assertSame($batch->id, $entry['unit']->fresh()->stock_pallet_id);
            $this->assertSame($entry['unit']->code, $entry['unit']->fresh()->code);
        }
        $this->assertSame($origin->id, $units['F']['batch']->fresh()->location_id);
        $this->assertDatabaseHas('stock_reservations', ['id' => $reservation->id, 'remaining_units' => 10,
            'stock_pallet_id' => $reserved['batch']->id, 'logistic_unit_id' => $reserved['unit']->id]);
        $this->assertSame(0, DB::table('stock_putaways')->whereNotNull('held_location_id')->count());
        $this->assertSame(0, DB::table('pilot_guided_moves')->whereNotNull('writer_connection')->count());
        $key = (string) Str::uuid();
        $pilot = app(PutawayPilot::class);
        $pilot->close($admin, $scope['client_id'], $scope['warehouse_id'], $key, 'Fin conciliado');
        $pilot->close($admin, $scope['client_id'], $scope['warehouse_id'], $key, 'Fin conciliado');
        $this->assertDatabaseCount('putaway_pilot_closures', 1);

        return compact('admin', 'operator', 'scope', 'waiting', 'origin', 'destinations', 'units', 'reservation');
    }

    public function test_retirement_keeps_ordinary_work_blocked_until_signed_reopening_without_changing_custody(): void
    {
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'waiting' => $waiting, 'origin' => $origin,
            'destinations' => $destinations, 'units' => $units, 'reservation' => $reservation] = $this->closedSixtyUnitPilot();
        $director = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        [, , $otherOrigin, , , $other] = PutawayFixture::make('isolated-retirement.test');
        $this->assertNotSame($origin->warehouse_id, $otherOrigin->warehouse_id);
        $otherOrigin->refresh();
        $memberIds = [$origin->id, ...$destinations->pluck('id')->all()];
        $members = array_map(fn (int $id) => ['location_id' => $id, 'role' => $id === $origin->id ? 'origin' : 'destination'], $memberIds);
        $url = route('putaway-retirement.update', array_values($scope));
        $check = route('putaway-retirement.template', array_values($scope));
        $history = route('putaway-retirement.show', array_values($scope));
        $submit = function (User $actor, string $action, array $data = [], int $status = 200) use ($url) {
            $current = DB::table('pilot_retirements')->latest('id')->first();

            return $this->actingAs($actor)->postJson($url, $data + [
                'action' => $action, 'operation_key' => (string) Str::uuid(), 'reason' => 'Decisión de laboratorio',
                'retirement_id' => $current?->id, 'version' => $current?->version, 'part_reference' => 'LAB-FIRMA',
            ])->assertStatus($status);
        };
        $submit($admin, 'request', ['scope' => [$members[0], ...$members]], 422);
        $submit($admin, 'request', ['scope' => array_slice($members, 1)], 422);
        $submit($admin, 'request', ['scope' => [...array_slice($members, 1), ['location_id' => $otherOrigin->id, 'role' => 'origin']]], 422);
        $submit($admin, 'request', ['scope' => $members])->assertJsonPath('state', 'requested');
        $submit($admin, 'reopen', status: 409);
        $this->actingAs($admin)->get($history)->assertOk()->assertSee('Cerrado protegido');

        $physical = $this->actingAs($operator)->getJson($check)->assertOk()->json('physical');
        $physicalCount = [
            'physical' => $physical,
            'counted_at' => now()->toIso8601String(),
            'custody' => [['batch_id' => $units['F']['batch']->id, 'location_id' => $origin->id,
                'custodian' => 'Encargado ficticio de turno', 'handover' => 'F permanece en O y se recibe allí en la operativa ordinaria.']],
        ];
        $swapped = $physicalCount;
        [$swapped['physical'][0]['batches'], $swapped['physical'][1]['batches']] =
            [$swapped['physical'][1]['batches'], $swapped['physical'][0]['batches']];
        $submit($operator, 'count', $swapped, 409);
        $submit($operator, 'count', array_replace($physicalCount, ['custody' => []]), 422);
        $submit($admin, 'count', $physicalCount, 403);
        $submit($operator, 'count', $physicalCount)->assertJsonPath('state', 'counted');
        $submit($director, 'authorize', [
            'executor_id' => $admin->id, 'starts_at' => now()->subMinute()->toIso8601String(),
            'ends_at' => now()->addMinute()->toIso8601String(),
        ], 409);
        $submit($admin, 'review')->assertJsonPath('state', 'reviewed');
        $submit($director, 'authorize', [
            'executor_id' => $admin->id, 'starts_at' => now()->addMinute()->toIso8601String(),
            'ends_at' => now()->addMinutes(2)->toIso8601String(),
        ])->assertJsonPath('state', 'prepared');
        $submit($admin, 'retire', status: 409);
        $this->assertWriteRejected($units['F']['batch'], ['updated_at' => now()->addSecond()]);
        $submit($admin, 'incident')->assertJsonPath('state', 'incident');
        $submit($director, 'recover')->assertJsonPath('state', 'cancelled');

        $window = ['executor_id' => $admin->id, 'starts_at' => now()->subMinute()->toIso8601String(),
            'ends_at' => now()->addHour()->toIso8601String()];
        $submit($admin, 'request', ['scope' => $members]);
        $submit($operator, 'count', $physicalCount);
        $submit($admin, 'review');
        $submit($director, 'authorize', $window);
        $case = DB::table('pilot_retirements')->latest('id')->first();
        $retire = ['operation_key' => (string) Str::uuid(), 'retirement_id' => $case->id, 'version' => $case->version,
            'action' => 'retire', 'reason' => 'Retirada íntegra', 'part_reference' => 'ALM-ANTES'];
        DB::beginTransaction();
        try {
            $this->actingAs($admin)->postJson($url, $retire)->assertOk()->assertJsonPath('state', 'retired');
            $this->assertSame(0, DB::table('pilot_active_locations')->whereIn('location_id', $memberIds)->count());
        } finally {
            DB::rollBack();
        }
        $this->assertSame(count($memberIds), DB::table('pilot_active_locations')->whereIn('location_id', $memberIds)->count());
        $receipt = $this->actingAs($admin)->postJson($url, $retire)->assertOk()->json();
        $this->postJson($url, $retire)->assertOk()->assertExactJson($receipt);
        $this->postJson($url, array_replace($retire, ['reason' => 'Otro contenido']))->assertConflict();
        $this->getJson(route('putaway-retirement.event', [...array_values($scope), $retire['operation_key']]))
            ->assertOk()->assertJsonPath('result.state', 'retired')->assertJsonPath('action', 'retire');
        $this->assertSame(count($memberIds), DB::table('pilot_location_write_guards')->whereIn('location_id', $memberIds)->count());
        $this->assertWriteRejected($units['F']['batch'], ['location_id' => $waiting->id]);
        $submit($admin, 'reopen', status: 409);
        $submit($admin, 'incident')->assertJsonPath('state', 'incident');
        $submit($director, 'recover')->assertJsonPath('state', 'retired');
        $reservation->update(['remaining_units' => 9]);
        $submit($operator, 'count', array_replace($physicalCount, ['counted_at' => now()->toIso8601String()]), 409)
            ->assertJsonPath('state', 'incident');
        $this->assertWriteRejected($units['F']['batch'], ['updated_at' => now()->addSecond()]);
        $reservation->update(['remaining_units' => 10]);
        $submit($director, 'recover')->assertJsonPath('state', 'retired');
        $submit($operator, 'count', array_replace($physicalCount, ['counted_at' => now()->toIso8601String()]));
        $submit($admin, 'review');
        $submit($director, 'authorize', $window);
        $submit($admin, 'reopen')->assertJsonPath('state', 'reopened');

        $this->actingAs($admin)->get($history)->assertOk()->assertSee('Operativa ordinaria habilitada');
        $this->assertSame(0, DB::table('pilot_location_write_guards')->whereIn('location_id', $memberIds)->count());
        $this->assertSame(count($memberIds), DB::table('pilot_protected_locations')->whereIn('location_id', $memberIds)->count());
        $this->assertWriteRejected($other['batch'], ['updated_at' => now()->addSeconds(5)]);
        $this->assertSame(1, DB::table('stock_pallets')->where('id', $units['F']['batch']->id)->update(['updated_at' => now()->addSecond()]));
        $this->assertSame($origin->id, $units['F']['batch']->fresh()->location_id);
        $this->assertSame(10, (int) $units['F']['batch']->fresh()->quantity_units);
        $this->assertSame(50, (int) StockPallet::query()->whereIn('location_id', $destinations->pluck('id'))->sum('quantity_units'));
        $this->assertSame(6, InventoryMovement::query()->where('client_id', $scope['client_id'])->where('movement_type', InventoryMovement::RECEIPT)->count());
        $this->assertSame(9, InventoryMovement::query()->where('client_id', $scope['client_id'])->where('movement_type', InventoryMovement::TRANSFER)->count());
        $this->assertSame(10, $reservation->fresh()->remaining_units);
        $this->assertSame($units['C']['unit']->id, $reservation->fresh()->logistic_unit_id);
        $this->assertSame(1, DB::table('pilot_retirement_events')->where('action', 'retire')->count());
        $this->assertSame(1, DB::table('pilot_retirement_events')->where('action', 'reopen')->count());
        $this->actingAs($admin)->postJson(route('operational-tasks.putaway'), [
            'operation_key' => (string) Str::uuid(), 'movement_id' => $units['F']['movement']->id,
            'unit_id' => $units['F']['unit']->id, 'replenishment_destination_id' => $origin->id,
        ])->assertConflict();
    }

    public function test_retirement_rechecks_operational_commitments_and_invalidates_a_stale_signed_count(): void
    {
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'origin' => $origin,
            'destinations' => $destinations, 'units' => $units, 'reservation' => $reservation] = $this->closedSixtyUnitPilot();
        $members = collect([$origin, ...$destinations])->map(fn (Location $location) => [
            'location_id' => $location->id, 'role' => $location->is($origin) ? 'origin' : 'destination',
        ])->all();
        $url = route('putaway-retirement.update', array_values($scope));
        $request = ['operation_key' => (string) Str::uuid(), 'action' => 'request', 'reason' => 'Cierre de laboratorio', 'scope' => $members];
        $task = OperationalTask::query()->where('client_id', $scope['client_id'])->firstOrFail();
        $task->update(['status' => OperationalTask::INCIDENT]);
        $this->actingAs($admin)->postJson($url, $request)->assertConflict();
        $task->update(['status' => OperationalTask::CLOSED]);
        $intention = DB::table('pilot_guided_moves')->where('operational_task_step_id', $task->steps()->sole()->id);
        $intention->update(['writer_connection' => 1]);
        $this->postJson($url, $request)->assertConflict();
        $intention->update(['writer_connection' => null]);
        $this->assertDatabaseCount('pilot_retirements', 0);
        $case = $this->postJson($url, $request)->assertOk()->json();
        $physical = $this->actingAs($operator)->getJson(route('putaway-retirement.template', array_values($scope)))->assertOk()->json('physical');
        $base = ['retirement_id' => $case['retirement_id'], 'reason' => 'Laboratorio', 'part_reference' => 'LAB-FIRMA'];
        $count = $this->postJson($url, $base + [
            'action' => 'count', 'version' => $case['version'], 'operation_key' => (string) Str::uuid(),
            'counted_at' => now()->toIso8601String(), 'physical' => $physical,
            'custody' => [['batch_id' => $units['F']['batch']->id, 'location_id' => $origin->id,
                'custodian' => 'Responsable del turno', 'handover' => 'F permanece en su posición.']],
        ])->assertOk()->json();
        // A commercial change is independent of the pilot write guard and invalidates the signed snapshot.
        $reservation->update(['remaining_units' => 9]);
        $body = $base + ['action' => 'review', 'version' => $count['version'], 'operation_key' => (string) Str::uuid()];
        $incident = $this->actingAs($admin)->postJson($url, $body)->assertConflict()->assertJsonPath('state', 'incident')->json();
        $this->postJson($url, $body)->assertConflict()->assertExactJson($incident);
        $this->assertDatabaseHas('pilot_retirements', ['id' => $case['retirement_id'], 'retired_at' => null, 'reopened_at' => null]);
        $this->assertWriteRejected($units['F']['batch'], ['updated_at' => now()->addSecond()]);
    }

    public function test_ordinary_stock_remains_writable_except_the_instructed_unit_until_reconciled(): void
    {
        config(['wms.putaway_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'scope' => $scope, 'waiting' => $waiting, 'origin' => $origin,
            'destinations' => $destinations, 'units' => $units] = ReplenishmentFixture::make(initialAtOrigin: false);
        $entry = $units['A'];
        $request = ['operation_key' => (string) Str::uuid(), 'movement_id' => $entry['movement']->id,
            'unit_id' => $entry['unit']->id, 'replenishment_destination_id' => $origin->id];
        $this->actingAs($admin);
        $list = route('operational-tasks.replenishment.candidates', $scope + ['waiting_id' => $waiting->id, 'destination_id' => $origin->id]);
        $this->getJson($list)->assertOk()->assertJsonCount(6, 'units');
        $created = $this->postJson(route('operational-tasks.putaway'), $request)->assertCreated()->json();
        $this->postJson(route('operational-tasks.putaway'), $request)->assertCreated()->assertJsonPath('task_id', $created['task_id']);
        $this->getJson($list)->assertOk()->assertJsonCount(5, 'units');
        $task = OperationalTask::query()->findOrFail($created['task_id']);
        $this->assertWriteRejected($entry['batch'], ['location_id' => $origin->id]);
        $assignment = $this->start($operator, $task);
        $this->command($operator, $task, 'start_step', $assignment, ReplenishmentFixture::intent($entry, $origin));
        $held = app(StockPutaway::class)->view($task->fresh());
        $this->assertSame('Nave de laboratorio - Espera', $held['origin']);
        $this->assertSame($entry['unit']->code, $held['held']['unit']);
        $this->assertSame(10, (int) $held['held']['quantity_units']);
        $this->assertWriteRejected($entry['batch'], ['quantity_units' => 9]);
        $this->assertWriteRejected($entry['batch'], ['location_id' => $destinations[0]->id]);
        $this->assertSame(1, DB::table('stock_pallets')->where('id', $units['B']['batch']->id)->update(['updated_at' => now()->addSecond()]));
        $task->fresh()->forceFill(['assignment_expires_at' => now()->subMinute()])->save();
        $this->command($admin, $task, 'reconcile_step', extra: ['reason' => 'Resultado incierto', 'resolution' => 'unknown']);
        $this->assertWriteRejected($entry['batch'], ['quantity_units' => 9]);
        $originScan = ReplenishmentFixture::intent($entry, $waiting);
        $this->command($admin, $task, 'reconcile_step', intent: $originScan,
            extra: ['reason' => 'Unidad escaneada en espera', 'resolution' => 'not_executed'], replay: true);
        $this->assertSame(OperationalTask::CLOSED, $task->fresh()->status);
        $this->assertSame($waiting->id, $entry['batch']->fresh()->location_id);
        $this->assertDatabaseCount('inventory_movements', 6);
        $this->assertSame(1, DB::table('stock_pallets')->where('id', $entry['batch']->id)->update(['updated_at' => now()->addSecond()]));
        $retry = $this->create($admin, $entry, ['replenishment_destination_id' => $origin->id]);
        $this->assertNotSame($task->id, $retry->id);
    }

    public function test_a_rollback_preserves_the_physical_commitment_and_the_same_uuid_can_recover(): void
    {
        config(['wms.putaway_laboratory' => true]);
        ['admin' => $admin, 'operator' => $operator, 'waiting' => $waiting, 'origin' => $origin,
            'units' => $units] = ReplenishmentFixture::make(initialAtOrigin: false);
        $entry = $units['A'];
        $task = $this->create($admin, $entry, ['replenishment_destination_id' => $origin->id]);
        $intent = ReplenishmentFixture::intent($entry, $origin);
        $assignment = $this->start($operator, $task);
        $this->command($operator, $task, 'start_step', $assignment, $intent);
        $confirm = [
            'operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version,
            'step_id' => $task->steps()->sole()->id, 'assignment_id' => $assignment, 'action' => 'confirm_step', 'putaway' => $intent,
        ];
        $commands = app(TaskCommands::class);
        DB::beginTransaction();
        try {
            $commands->execute($operator, $task->id, $confirm, 'pda-lab');
            $this->assertSame($origin->id, $entry['batch']->fresh()->location_id);
        } finally {
            DB::rollBack();
        }
        $this->assertSame($waiting->id, $entry['batch']->fresh()->location_id);
        $this->assertDatabaseHas('stock_putaways', ['operational_task_id' => $task->id, 'held_location_id' => $origin->id, 'transfer_id' => null]);
        $this->assertDatabaseCount('inventory_movements', 6);
        $result = $commands->execute($operator, $task->id, $confirm, 'pda-lab');
        $this->assertSame($result['confirmation']['movement_id'],
            $commands->execute($operator, $task->id, $confirm, 'pda-lab')['confirmation']['movement_id']);
        $this->assertDatabaseCount('inventory_movements', 7);
        $this->assertSame($origin->id, $entry['batch']->fresh()->location_id);
    }

    private function assertWriteRejected(StockPallet $batch, array $update): void
    {
        try {
            DB::table('stock_pallets')->where('id', $batch->id)->update($update);
            $this->fail('La escritura ordinaria sobre la unidad debe rechazarse.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('WMS_PILOT_LOCATION_PROTECTED', $error->getMessage());
        }
    }

    private function create(User $admin, array $entry, array $route = []): OperationalTask
    {
        $request = ['operation_key' => (string) Str::uuid(), 'movement_id' => $entry['movement']->id, 'unit_id' => $entry['unit']->id] + $route;
        $id = $this->actingAs($admin)->postJson(route('operational-tasks.putaway'), $request)->assertCreated()->json('task_id');

        return OperationalTask::query()->findOrFail($id);
    }

    private function assertArea(Location $waiting, Location $origin, int $waitingUnits, int $originUnits): void
    {
        $this->assertSame($waitingUnits, (int) StockPallet::query()->where('location_id', $waiting->id)->sum('quantity_units'));
        $this->assertSame($originUnits, (int) StockPallet::query()->where('location_id', $origin->id)->sum('quantity_units'));
    }

    private function start(User $operator, OperationalTask $task): string
    {
        $assignment = app(TaskCommands::class)->acquire($operator, $task->id, [
            'version' => $task->version, 'operation_key' => (string) Str::uuid(),
        ], 'pda-lab')['assignment']['id'];
        $this->command($operator, $task, 'start', $assignment);

        return $assignment;
    }

    private function move(User $operator, OperationalTask $task, array $entry, Location $destination, bool $replay = false): int
    {
        $assignment = $this->start($operator, $task);
        $intent = ReplenishmentFixture::intent($entry, $destination);
        $this->command($operator, $task, 'start_step', $assignment, $intent);
        $this->command($operator, $task, 'confirm_step', $assignment, $intent, replay: $replay);

        return (int) $task->steps()->sole()->evidence_id;
    }

    private function close(User $admin, OperationalTask $task): void
    {
        $task->fresh()->forceFill(['assignment_expires_at' => now()->subMinute()])->save();
        $this->command($admin, $task, 'close_putaway', extra: ['reason' => 'Cierre de laboratorio']);
    }

    private function command(User $actor, OperationalTask $task, string $action, ?string $assignment = null,
        array $intent = [], array $extra = [], bool $replay = false): array
    {
        $body = [
            'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(), 'action' => $action,
            'assignment_id' => $assignment, 'step_id' => $task->steps()->sole()->id, 'putaway' => $intent,
        ] + $extra;
        $commands = app(TaskCommands::class);
        $session = $assignment === null ? null : 'pda-lab';
        $result = $commands->execute($actor, $task->id, $body, $session);
        if ($replay) {
            $this->assertSame(Arr::sortRecursive($result), Arr::sortRecursive($commands->execute($actor, $task->id, $body, $session)));
        }

        return $result;
    }
}
