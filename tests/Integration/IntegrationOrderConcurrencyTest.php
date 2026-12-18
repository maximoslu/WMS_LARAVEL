<?php

namespace Tests\Integration;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\IntegrationCarrierLabel;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Integrations\IntegrationQueue;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class IntegrationOrderConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (env('WMS_U10_CONCURRENCY_DB') !== '1' || ! app()->environment('testing')
            || DB::getDriverName() !== 'mysql' || ! str_ends_with(DB::getDatabaseName(), '_u10_race')) {
            $this->markTestSkipped('Requires a dedicated migrated MySQL database ending in _u10_race.');
        }

    }

    public function test_two_ingress_workers_and_two_queue_workers_produce_one_order(): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $actor = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create();
        $item = Item::factory()->for($client)->create(['merchandise_management_mode' => 'units']);
        StockPallet::factory()->for($item)->create(['quantity_units' => 60, 'units_per_pallet' => 60,
            'full_pallets' => 1, 'peaks_count' => 0, 'peak_1' => 0, 'received_at' => null]);
        $connection = IntegrationConnection::query()->create([
            'client_id' => $client->id, 'actor_id' => $actor->id, 'name' => 'Concurrency lab',
            'token_hash' => hash('sha256', random_bytes(32)), 'scopes' => ['orders.write'], 'expires_at' => now()->addDay(),
        ]);

        [$first, $second] = $this->runPair('enqueue', $connection->id, $item->id);
        $this->assertSame($first, $second);
        $this->assertSame(1, $connection->operations()->count());
        $processed = $this->runPair('work', $connection->id, $item->id);
        sort($processed);
        $this->assertSame([0, 1], $processed);

        $operation = $connection->operations()->sole();
        $this->assertSame(IntegrationOperation::SUCCEEDED, $operation->status);
        $this->assertSame(1, $operation->attempts);
        $this->assertSame(1, MerchandiseRequest::query()->where('client_id', $client->id)->count());
        $this->assertSame(12, MerchandiseRequest::query()->findOrFail($operation->order_id)->lines()->sole()->requestedUnitsTotal());
        $this->assertSame(0, DB::table('inventory_movements')->where('client_id', $client->id)->count());
    }

    public function test_two_transport_connections_race_for_one_outbound_label(): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $actor = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create();
        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $connections = collect(['A', 'B'])->map(fn (string $code) => IntegrationConnection::query()->create([
            'client_id' => $client->id, 'actor_id' => $actor->id, 'name' => 'Carrier lab '.$code,
            'token_hash' => hash('sha256', random_bytes(32)), 'scopes' => ['transport.write'], 'expires_at' => now()->addDay(),
        ]));
        foreach ($connections as $connection) {
            app(IntegrationQueue::class)->enqueue($connection, IntegrationOperation::LABEL, 'transport-race', (string) $dispatch->id,
                ['dispatch_id' => $dispatch->id]);
        }

        $this->assertSame([1, 1], $this->runPair('carrier', $connections[0]->id, 0, $connections[1]->id));
        $label = IntegrationCarrierLabel::query()->where('goods_dispatch_id', $dispatch->id)->sole();
        $winner = IntegrationOperation::query()->where('connection_id', $label->connection_id)->sole();
        $other = IntegrationOperation::query()->whereIn('connection_id', $connections->pluck('id'))
            ->where('connection_id', '!=', $label->connection_id)->sole();
        $this->assertSame(IntegrationOperation::SUCCEEDED, $winner->status);
        $this->assertSame(IntegrationOperation::FAILED, $other->status);
        $this->assertSame('label_on_other_connection', $other->last_error);
    }

    private function runPair(string $action, int $connection, int $item, ?int $secondConnection = null): array
    {
        $gate = sys_get_temp_dir().DIRECTORY_SEPARATOR.'u10-'.Str::uuid();
        $workers = [];
        try {
            foreach ([0, 1] as $index) {
                $worker = new Process([
                    PHP_BINARY, base_path('tests/Support/IntegrationOrderRaceWorker.php'),
                    $action, (string) ($index === 0 ? $connection : ($secondConnection ?? $connection)), (string) $item, $gate, (string) $index,
                ], base_path());
                $workers[] = $worker;
                $worker->setTimeout(100);
                $worker->start();
            }

            $deadline = microtime(true) + 70;
            while ((! is_file($gate.'-0') || ! is_file($gate.'-1')) && microtime(true) < $deadline) {
                usleep(20_000);
                clearstatcache();
            }
            $this->assertFileExists($gate.'-0', $workers[0]->getErrorOutput().$workers[0]->getOutput());
            $this->assertFileExists($gate.'-1', $workers[1]->getErrorOutput().$workers[1]->getOutput());
            file_put_contents($gate, 'go');

            return array_map(function (Process $worker): int {
                $worker->wait();
                $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput().$worker->getOutput());

                return (int) trim($worker->getOutput());
            }, $workers);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }
            foreach ([$gate, $gate.'-0', $gate.'-1'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
