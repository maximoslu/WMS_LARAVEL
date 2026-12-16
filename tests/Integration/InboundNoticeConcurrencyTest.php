<?php

namespace Tests\Integration;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNotice;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\InboundNotices;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class InboundNoticeConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'wms_u051_h1_race'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33328
            || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Run against the isolated U05.1 MySQL concurrency schema.');
        }

        $this->seed(RoleSeeder::class);
    }

    public function test_two_partial_confirmations_cannot_both_pass_the_same_remaining_allowance(): void
    {
        [$client, $warehouse, $item, $admin, $payload] = $this->fixture();
        $operator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $service = app(InboundNotices::class);
        $notice = $service->create($admin, $payload);
        $location = Location::factory()->for($warehouse)->create();
        $first = $this->receipt($client, $item, $location);
        $second = $this->receipt($client, $item, $location);
        $service->link($admin, $notice, $first);
        $service->link($admin, $notice, $second);

        $worker = $this->worker(['action' => 'confirm', 'receipt' => $second->id, 'user' => $operator->id]);
        DB::beginTransaction();
        try {
            app(GoodsReceiptConfirmationService::class)->confirm($first->fresh(), $admin);
            $this->startWorker($worker);
            DB::commit();

            $response = $this->workerResult($worker);
            $this->assertSame(422, $response['status']);
            $this->assertArrayHasKey('excess_reason', $response['errors']);
            $this->assertSame(60, (int) StockPallet::query()->where('client_id', $client->id)->sum('quantity_units'));
            $this->assertSame(1, InventoryMovement::query()->where('client_id', $client->id)->where('movement_type', InventoryMovement::RECEIPT)->count());
            $this->assertSame(GoodsReceipt::STATUS_PENDING_REVIEW, $second->fresh()->status);
            $this->assertSame(20, $service->summary($notice)->sole()['excess_units']);
        } finally {
            $this->cleanWorker($worker);
        }
    }

    public function test_concurrent_retries_share_the_external_notice_identity(): void
    {
        [$client, $warehouse, , $admin, $payload] = $this->fixture();
        $other = $this->actor(Role::ADMINISTRACION, $client, $warehouse);
        $worker = $this->worker(['action' => 'create', 'notice' => $payload, 'user' => $other->id]);

        DB::beginTransaction();
        try {
            $notice = app(InboundNotices::class)->create($admin, $payload);
            $this->startWorker($worker);
            DB::commit();

            $this->assertSame(['status' => 200, 'id' => $notice->id], $this->workerResult($worker));
            $this->assertSame(1, InboundNotice::query()->where('client_id', $client->id)->count());
            $this->assertSame(1, $notice->history()->where('event', 'inbound_notice_created')->count());
        } finally {
            $this->cleanWorker($worker);
        }
    }

    private function fixture(): array
    {
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        $admin = $this->actor(Role::ADMINISTRACION, $client, $warehouse);

        return [$client, $warehouse, $item, $admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'external_source' => 'asns',
            'external_id' => (string) Str::uuid(), 'lines' => [['item_id' => $item->id, 'expected_units' => 100]],
        ]];
    }

    private function actor(string $role, Client $client, Warehouse $warehouse): User
    {
        $actor = User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id')]);
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $actor->id, 'enabled' => true,
        ]);

        return $actor;
    }

    private function receipt(Client $client, Item $item, Location $location): GoodsReceipt
    {
        $receipt = GoodsReceipt::factory()->for($client)->create(['supplier_id' => null]);
        GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
            'quantity_units' => 60, 'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => 60, 'lot' => 'LOTE-CARRERA',
        ]);

        return $receipt;
    }

    private function worker(array $data): Process
    {
        return new Process([
            PHP_BINARY, base_path('tests/Support/InboundNoticeWorker.php'), base64_encode(json_encode($data, JSON_THROW_ON_ERROR)),
        ], base_path(), timeout: 35);
    }

    private function startWorker(Process $worker): void
    {
        $worker->start();
        $this->assertTrue($worker->waitUntil(fn (string $type, string $output) => $type === Process::OUT && str_contains($output, 'ready')),
            $worker->getErrorOutput());
        $this->assertTrue($worker->isRunning());
    }

    private function workerResult(Process $worker): array
    {
        $worker->wait();
        $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());

        $output = $worker->getOutput();
        $lines = explode("\n", $output, 2);
        $this->assertSame('ready', trim($lines[0]), $output);
        $this->assertStringStartsWith('{', $lines[1] ?? '', $output);

        return json_decode($lines[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function cleanWorker(Process $worker): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $worker->stop();
    }
}
