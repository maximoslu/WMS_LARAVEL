<?php

namespace Tests\Integration;

use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\Stock\GuidedPicking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\GuidedPickingFixture;
use Tests\TestCase;

class GuidedPickingConcurrencyTest extends TestCase
{
    public function test_two_connections_cannot_allocate_the_same_order_twice(): void
    {
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'wms_u06_picking_race_h1'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33671
            || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Necesita el esquema exclusivo y ficticio de concurrencia U06.');
        }
        config(['wms.picking_laboratory' => true]);
        ['admin' => $admin, 'order' => $order, 'warehouse' => $warehouse, 'operator' => $operator] = GuidedPickingFixture::make();
        $initialStock = StockPallet::query()->sum('quantity_units');
        $initialHolds = StockReservation::query()->sum('remaining_units');
        $worker = new Process([
            PHP_BINARY, base_path('tests/Support/GuidedPickingRaceWorker.php'),
            (string) $admin->id, (string) $order->id, (string) $warehouse->id, (string) $operator->id, (string) Str::uuid(),
        ], base_path(), timeout: 22);

        DB::beginTransaction();
        try {
            $run = app(GuidedPicking::class)->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
            $worker->start();
            $deadline = microtime(true) + 10;
            do {
                usleep(50_000);
                $blocking = DB::table('performance_schema.data_lock_waits as waits')->join('performance_schema.data_locks as held',
                    'waits.BLOCKING_ENGINE_LOCK_ID', '=', 'held.ENGINE_LOCK_ID')->where('held.OBJECT_NAME', 'merchandise_requests')->exists();
            } while (! $blocking && $worker->isRunning() && microtime(true) < $deadline);
            $this->assertTrue($blocking, $worker->getErrorOutput());
            DB::commit();

            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('already-planned', $worker->getOutput());
            $this->assertSame($run->id, GuidedPickingRun::query()->where('merchandise_request_id', $order->id)->sole()->id);
            $this->assertEquals($initialStock, StockPallet::query()->sum('quantity_units'));
            $this->assertEquals($initialHolds, StockReservation::query()->sum('remaining_units'));
            $this->assertSame(0, InventoryMovement::query()->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }
}
