<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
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
use Tests\Support\ReplenishmentFixture;
use Tests\TestCase;

final class StockReplenishmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_cycles_keep_six_receipts_and_nine_transfers_with_fifty_placed_and_ten_in_custody(): void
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
