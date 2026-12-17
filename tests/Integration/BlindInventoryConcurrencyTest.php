<?php

namespace Tests\Integration;

use App\Models\InventoryMovement;
use App\Models\StockPallet;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Stock\BlindStockCount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\BlindInventoryFixture as Fixture;
use Tests\TestCase;

class BlindInventoryConcurrencyTest extends TestCase
{
    public function test_approval_waits_for_a_committing_stock_movement_and_rejects_the_stale_snapshot(): void
    {
        [$admin, $session, $line, $batch] = $this->prepareReviewedLine();
        $worker = $this->worker($admin->id, $session->id, $line->id);
        DB::beginTransaction();
        try {
            $locked = StockPallet::query()->lockForUpdate()->findOrFail($batch->id);
            $ledger = app(InventoryMovementService::class);
            $before = $ledger->snapshot($locked);
            $locked->update(['quantity_units' => 135]);
            $ledger->record($before, $ledger->snapshot($locked), InventoryMovement::CORRECTION, Str::uuid()->toString(), Str::uuid()->toString());

            $this->waitForLock($worker, 'stock_pallets');
            DB::commit();

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringEndsWith('stale', $worker->getOutput());
            $this->assertSame(135, $batch->fresh()->quantity_units);
            $this->assertSame('stale', $line->fresh()->state);
            $this->assertSame(0, InventoryMovement::query()->where('stock_pallet_id', $batch->id)->where('source', 'approved_inventory_count')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_two_approvals_publish_one_adjustment(): void
    {
        [$admin, $session, $line, $batch] = $this->prepareReviewedLine();
        $worker = $this->worker($admin->id, $session->id, $line->id);
        DB::beginTransaction();
        try {
            $this->assertSame('saved', app(BlindStockCount::class)->decide($admin, $session, $line, Fixture::approval()));
            $this->waitForLock($worker, 'stock_inventory_sessions');
            DB::commit();

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringEndsWith('saved', $worker->getOutput());
            $this->assertSame(129, $batch->fresh()->quantity_units);
            $this->assertSame(1, InventoryMovement::query()->where('stock_pallet_id', $batch->id)->where('source', 'approved_inventory_count')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    private function prepareReviewedLine(): array
    {
        if (! app()->environment('testing') || config('database.default') !== 'mysql'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33679
            || config('database.connections.mysql.database') !== 'wms_u07_inventory_test' || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Requiere el MySQL local aislado del Hilo 5.');
        }

        ['admin' => $admin, 'counter' => $counter, 'recounter' => $recounter, 'batch' => $batch, 'scope' => $scope] = Fixture::make();
        $service = app(BlindStockCount::class);
        $session = $service->start($admin, $scope);
        $line = $session->countLines()->sole();
        $service->read($counter, $session, $line, Fixture::reading(1));
        $service->read($recounter, $session, $line, Fixture::reading(2));

        return [$admin, $session, $line, $batch];
    }

    private function worker(int $user, int $session, int $line): Process
    {
        return new Process([PHP_BINARY, base_path('tests/Support/BlindInventoryWorker.php'), $user, $session, $line], base_path(), timeout: 20);
    }

    private function waitForLock(Process $worker, string $table): void
    {
        $worker->start();
        $deadline = microtime(true) + 10;
        do {
            usleep(50_000);
            $wait = DB::selectOne(
                'select count(*) as total from performance_schema.data_lock_waits w join performance_schema.data_locks l
                 on l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID and l.ENGINE = w.ENGINE
                 where l.OBJECT_SCHEMA = database() and l.OBJECT_NAME = ?',
                [$table],
                useReadPdo: false,
            );
        } while ((int) $wait->total === 0 && $worker->isRunning() && microtime(true) < $deadline);

        $this->assertGreaterThan(0, (int) $wait->total, $worker->getErrorOutput());
    }
}
