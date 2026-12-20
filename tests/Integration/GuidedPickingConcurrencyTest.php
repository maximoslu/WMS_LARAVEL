<?php

namespace Tests\Integration;

use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\StockReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\GuidedPickingFixture;
use Tests\TestCase;

class GuidedPickingConcurrencyTest extends TestCase
{
    public static function stages(): array
    {
        return ['first assignment' => [false], 'continuation' => [true]];
    }

    #[DataProvider('stages')]
    public function test_two_connections_cannot_allocate_the_same_order_twice(bool $continuing): void
    {
        $this->requireRaceDatabase();
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'order' => $order, 'warehouse' => $warehouse, 'operator' => $operator, 'records' => $records] = GuidedPickingFixture::make();
        $previous = null;
        $oldUuid = null;
        if ($continuing) {

            $picking = app(GuidedPicking::class);
            $previous = $picking->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
            $oldUuid = $previous->preparation_uuid;
            DB::transaction(function () use ($previous, $picking, $operator): void {
                $task = $previous->task;
                foreach ($previous->lines()->with('step')->get() as $line) {
                    $plan = $line->plan;
                    $quantity = match ($plan['lot'] ?? null) {
                        null => 0,
                        'LOTE-NUEVO' => 5,
                        default => $line->planned_units,
                    };
                    $picking->confirm($task, $line->step, array_filter([
                        'article' => $plan['sku'], 'location' => $plan['location'] ?? null, 'lot' => $plan['lot'] ?? null,
                        'logistic_unit' => $plan['logistic_unit'] ?? null,
                        'shortage' => $quantity < $line->planned_units ? 'Faltante de ensayo' : null,
                    ]) + ['quantity_units' => $quantity], $operator);
                }
                $picking->finish($task, (string) Str::uuid());
                $task->update(['status' => 'closed', 'closed_at' => now()]);
            });
            GuidedPickingFixture::alternatives($records['LOTE-NUEVO']['stock']);
            $previous->refresh();
        }
        $initialStock = StockPallet::query()->sum('quantity_units');
        $initialHolds = StockReservation::query()->sum('remaining_units');
        $worker = new Process([
            PHP_BINARY, base_path('tests/Support/GuidedPickingRaceWorker.php'),
            (string) $admin->id, (string) $order->id, (string) $warehouse->id, (string) $operator->id, (string) Str::uuid(),
            ...($previous ? [(string) $previous->id] : []),
        ], base_path(), timeout: 22);

        DB::beginTransaction();
        try {
            $run = app(GuidedPicking::class)->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid(), $previous);
            $worker->start();
            $this->assertWaitsOn($worker, 'merchandise_requests');
            DB::commit();

            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('already-planned', $worker->getOutput());
            $this->assertSame($run->id, GuidedPickingRun::query()->where('merchandise_request_id', $order->id)
                ->where('continued_from_id', $previous?->id)->sole()->id);
            $this->assertEquals($initialStock, StockPallet::query()->sum('quantity_units'));
            $this->assertEquals($initialHolds + ($continuing ? 6 : 0), StockReservation::query()->sum('remaining_units'));
            if ($continuing) {
                $this->assertSame(9, (int) $run->lines()->sum('planned_units'));
                $this->assertSame(126, array_sum(app(GuidedPicking::class)->handoff($order->id, $warehouse->id, $oldUuid)['quantities']));
                $this->assertSame(3, (int) DB::table('guided_picking_shortages')->where('order_id', $order->id)->sum('released_units'));
            }
            $this->assertSame(0, InventoryMovement::query()->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_two_orders_use_distinct_peaks_on_the_same_batch(): void
    {
        $this->requireRaceDatabase();
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'client' => $client, 'scope' => $scope, 'order' => $order, 'warehouse' => $warehouse,
            'operator' => $operator, 'records' => $records] = GuidedPickingFixture::make();
        $otherActor = User::factory()->withRole($admin->role)->create();
        OperationalTaskScope::query()->create($scope + ['user_id' => $otherActor->id, 'enabled' => true]);
        $batch = $records['LOTE-K']['stock'];
        $batch->update(['quantity_units' => 30, 'peaks_count' => 2, 'peak_2' => 15]);
        $other = MerchandiseRequest::factory()->for($client)->create();
        $otherLine = $other->lines()->save($records['LOTE-K']['line']->replicate());
        app(StockReservations::class)->revise($other, $otherLine->id, $batch->id, 15, (string) Str::uuid(), $otherActor);

        $worker = new Process([
            PHP_BINARY, base_path('tests/Support/GuidedPickingRaceWorker.php'),
            (string) $otherActor->id, (string) $other->id, (string) $warehouse->id, (string) $operator->id, (string) Str::uuid(),
        ], base_path(), timeout: 22);
        DB::beginTransaction();
        try {
            $first = app(GuidedPicking::class)->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
            $worker->start();
            $this->assertWaitsOn($worker, 'stock_pallets');
            DB::commit();

            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('second-plan', $worker->getOutput());
            $second = GuidedPickingRun::query()->where('merchandise_request_id', $other->id)->sole();
            $this->assertSame([1], $first->lines()->where('stock_pallet_id', $batch->id)->sole()->plan['peak_slots']);
            $this->assertSame([2], $second->lines()->where('stock_pallet_id', $batch->id)->sole()->plan['peak_slots']);
            $this->assertSame(30, (int) StockReservation::query()->active()->where('stock_pallet_id', $batch->id)->sum('remaining_units'));
            $this->assertSame(0, InventoryMovement::query()->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    private function assertWaitsOn(Process $worker, string $table): void
    {
        $deadline = microtime(true) + 10;
        do {
            usleep(50_000);
            $blocking = DB::table('performance_schema.data_lock_waits as waits')->join('performance_schema.data_locks as held',
                'waits.BLOCKING_ENGINE_LOCK_ID', '=', 'held.ENGINE_LOCK_ID')->where('held.OBJECT_NAME', $table)->exists();
        } while (! $blocking && $worker->isRunning() && microtime(true) < $deadline);
        $this->assertTrue($blocking, $worker->getErrorOutput());
    }

    private function requireRaceDatabase(): void
    {
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'wms_u06_picking_race_h1'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33671
            || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Necesita el esquema exclusivo y ficticio de concurrencia U06.');
        }
    }
}
