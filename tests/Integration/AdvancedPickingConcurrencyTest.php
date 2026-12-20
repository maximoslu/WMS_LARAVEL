<?php

namespace Tests\Integration;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\PickingReplenishment;
use App\Models\PickingReplenishmentRule;
use App\Models\PickingWave;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\Logistics\PalletPreparationAuthorization;
use App\Services\Stock\CrossDocking;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\OrderProcesses;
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
        if (DB::getDriverName() !== 'mysql' || config('database.connections.mysql.host') !== '127.0.0.1'
            || config('database.connections.mysql.url') || ! in_array([
                (int) config('database.connections.mysql.port'), DB::connection()->getDatabaseName(),
            ], [[33691, 'wms_u11_race'], [33692, 'wms_u11c_race_v2']], true)) {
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

    public function test_two_orders_cannot_authorize_the_same_physical_pallet(): void
    {
        ['admin' => $admin, 'client' => $client, 'scope' => $scope, 'first' => $location] = PickingWaveFixture::make();
        $secondAdmin = User::factory()->withRole($admin->role)->create();
        OperationalTaskScope::query()->create($scope + ['user_id' => $secondAdmin->id, 'enabled' => true]);
        $client->update(['logistics_preparation' => ['rule' => 'round_up', 'allow_fractioning' => false, 'max_difference_units' => 1000]]);
        $item = $client->items()->create(['sku' => 'PAL-RACE', 'description' => 'Palé ficticio', 'active' => true,
            'units_per_pallet' => 5000, 'merchandise_management_mode' => 'pallets']);
        $batch = StockPallet::factory()->for($item)->for($location)->create([
            'units_per_pallet' => 5000, 'full_pallets' => 1, 'quantity_units' => 5000, 'warehouse_pallets' => 1,
            'peak_1' => 0, 'peak_2' => 0, 'peaks_count' => 0,
        ]);
        $code = app(LogisticUnits::class)->issue($batch, 0, [], (string) Str::uuid(), $admin)->code;
        [$first, $second] = collect(range(1, 2))->map(function () use ($client, $item) {
            $order = MerchandiseRequest::factory()->for($client)->create();

            return $order->lines()->create(['item_id' => $item->id, 'line_type' => 'pallet', 'units_per_pallet' => 5000,
                'requested_pallets' => 0, 'requested_units' => 4500, 'required_units' => 4500]);
        });
        $result = $this->race($secondAdmin, 'authorization', [
            'order' => $second->merchandise_request_id, 'line' => $second->id, 'warehouse' => $scope['warehouse_id'],
            'code' => $code, 'key' => (string) Str::uuid(),
        ], 'stock_pallets', fn () => app(PalletPreparationAuthorization::class)->authorize($admin,
            MerchandiseRequest::query()->findOrFail($first->merchandise_request_id), $first->id, $scope['warehouse_id'],
            [$code], 'Palé entero pactado', (string) Str::uuid()));
        $this->assertSame('existencia-reservada', $result);
        $hold = StockReservation::query()->active()->where('stock_pallet_id', $batch->id)->sole();
        $this->assertSame($first->id, $hold->merchandise_request_line_id);
        $this->assertSame(5000, $hold->remaining_units);
        $this->assertNull($second->fresh()->logistics_authorization);
    }

    public function test_two_orders_cannot_commit_more_than_one_receipt_movement(): void
    {
        config(['wms.order_process_laboratory' => true]);
        ['admin' => $admin, 'client' => $client, 'scope' => $scope, 'first' => $location] = PickingWaveFixture::make();
        $secondAdmin = User::factory()->withRole($admin->role)->create();
        OperationalTaskScope::query()->create($scope + ['user_id' => $secondAdmin->id, 'enabled' => true]);
        $item = $client->items()->create(['sku' => 'DOCK-RACE', 'description' => 'Tránsito simultáneo', 'active' => true,
            'units_per_pallet' => 1, 'merchandise_management_mode' => 'units']);
        $receipt = GoodsReceipt::factory()->for($client)->create(['status' => GoodsReceipt::STATUS_CONFIRMED, 'received_at' => today()]);
        $receipt->lines()->create(['item_id' => $item->id, 'location_id' => $location->id, 'sku' => $item->sku,
            'description' => $item->description, 'lot' => 'DOCK-RACE', 'quantity_units' => 100, 'units_per_pallet' => 0,
            'pallet_count' => 0, 'pico_units' => 0]);
        DB::transaction(function () use ($receipt, $admin): void {
            app(GoodsReceiptStockApplicationService::class)->apply($receipt, $admin, (string) Str::uuid());
            $receipt->update(['stock_applied_at' => now(), 'stock_applied_by' => $admin->id]);
        });
        $movement = InventoryMovement::query()->where('source_id', $receipt->id)->where('movement_type', InventoryMovement::RECEIPT)->sole();
        $processes = app(OrderProcesses::class);
        $version = $processes->publish($admin, $scope['client_id'], $scope['warehouse_id'], 'crossdock', []);
        [$first, $second] = collect(range(1, 2))->map(function () use ($client, $item, $processes, $version, $admin) {
            $order = MerchandiseRequest::factory()->for($client)->create();
            $processes->assign($admin, $version, $order->id);

            return $order->lines()->create(['item_id' => $item->id, 'line_type' => 'unit', 'units_per_pallet' => 0,
                'requested_pallets' => 0, 'requested_units' => 75]);
        });
        $result = $this->race($secondAdmin, 'crossdock', [
            'order' => $second->merchandise_request_id, 'line' => $second->id,
            'movement' => $movement->id, 'key' => (string) Str::uuid(),
        ], 'inventory_movements', fn () => app(CrossDocking::class)->link($admin,
            $first->merchandise_request_id, $first->id, $movement->id, 75, (string) Str::uuid()));
        $this->assertSame('entrada-reservada', $result);
        $this->assertSame(75, (int) DB::table('cross_dock_links')->where('receipt_movement_id', $movement->id)->sum('quantity_units'));
        $this->assertSame(75, StockReservation::query()->active()->where('stock_pallet_id', $movement->stock_pallet_id)->sole()->remaining_units);
        $this->assertSame(100, StockPallet::query()->findOrFail($movement->stock_pallet_id)->quantity_units);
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
