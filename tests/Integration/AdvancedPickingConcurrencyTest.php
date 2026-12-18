<?php

namespace Tests\Integration;

use App\Models\PickingReplenishment;
use App\Models\PickingReplenishmentRule;
use App\Models\PickingWave;
use App\Models\User;
use App\Services\Stock\PickingReplenishments;
use App\Services\Stock\PickingWaves;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\PickingWaveFixture;
use Tests\TestCase;

class AdvancedPickingConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'wms_u11_race'
            || config('database.connections.mysql.host') !== '127.0.0.1'
            || (int) config('database.connections.mysql.port') !== 33691 || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Necesita el MySQL ficticio de concurrencia U11.');
        }

        config(['wms.picking_laboratory' => true, 'wms.picking_waves_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
    }

    public function test_two_orders_cannot_take_the_same_cart_at_the_same_time(): void
    {
        ['admin' => $admin, 'orders' => $orders, 'parameters' => $data, 'warehouse' => $warehouse] = PickingWaveFixture::make();
        $first = ['order_ids' => [$orders[0]->id]] + $data;
        $second = ['order_ids' => [$orders[1]->id], 'operation_key' => (string) Str::uuid()] + $data;
        $worker = $this->race($admin, 'wave', $second, 'warehouses', fn () => app(PickingWaves::class)->create($admin, $first));
        $this->assertSame('carro-ocupado', $worker);
        $this->assertSame($orders[0]->id, PickingWave::query()->where('warehouse_id', $warehouse->id)->sole()->orders()->sole()->picking->merchandise_request_id);
    }

    public function test_two_planners_share_one_replenishment_before_any_stock_transfer(): void
    {
        ['admin' => $admin, 'scope' => $scope, 'first' => $origin, 'station' => $destination, 'stock' => $stock] = PickingWaveFixture::make();
        $service = app(PickingReplenishments::class);
        $service->save($admin, $scope + [
            'item_id' => $stock[0]->item_id, 'reserve_location_id' => $origin->id, 'picking_location_id' => $destination->id,
            'minimum_units' => 4, 'maximum_units' => 20,
        ]);
        $rule = PickingReplenishmentRule::query()->where('warehouse_id', $scope['warehouse_id'])->sole();
        $result = $this->race($admin, 'replenishment', ['rule' => $rule->id, 'key' => (string) Str::uuid()],
            'picking_replenishment_rules', fn () => $service->plan($admin, $rule, (string) Str::uuid()));
        $job = PickingReplenishment::query()->where('rule_id', $rule->id)->sole();
        $this->assertSame((string) $job->id, $result);
        $this->assertSame(13, $job->quantity_units);
        $this->assertSame(30, $stock[0]->fresh()->quantity_units);
    }

    private function race(User $actor, string $command, array $data, string $table, callable $first): string
    {
        $process = new Process([PHP_BINARY, base_path('tests/Support/AdvancedPickingRaceWorker.php'), (string) $actor->id,
            $command, base64_encode(json_encode($data, JSON_THROW_ON_ERROR))], base_path(), timeout: 22);
        DB::beginTransaction();
        try {
            $first();
            $process->start();
            $deadline = microtime(true) + 10;
            do {
                usleep(50_000);
                $waiting = DB::table('performance_schema.data_lock_waits as waits')->join('performance_schema.data_locks as held',
                    'waits.BLOCKING_ENGINE_LOCK_ID', '=', 'held.ENGINE_LOCK_ID')->where('held.OBJECT_NAME', $table)->exists();
            } while (! $waiting && $process->isRunning() && microtime(true) < $deadline);
            $this->assertTrue($waiting, $process->getErrorOutput());
            DB::commit();

            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

            return trim($process->getOutput());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $process->stop();
        }
    }
}
