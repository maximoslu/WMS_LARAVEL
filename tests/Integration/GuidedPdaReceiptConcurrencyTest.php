<?php

namespace Tests\Integration;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaReceipt;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class GuidedPdaReceiptConcurrencyTest extends TestCase
{
    public function test_parallel_retry_recovers_the_winner_and_rejects_a_different_operation(): void
    {
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'wms_u052_h2_race'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33452
            || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Ejecutar sobre el MySQL aislado de HILO 2.');
        }

        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $admin = $this->actor(Role::ADMINISTRACION, $scope);
        $operator = $this->actor(Role::ALMACEN, $scope);
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        $location = Location::factory()->for($warehouse)->create();
        $notice = app(InboundNotices::class)->create($admin, $scope + ['external_source' => 'pda-race', 'external_id' => (string) Str::uuid(),
            'lines' => [['item_id' => $item->id, 'expected_units' => 100]],
        ]);
        $receipt = GoodsReceipt::factory()->for($client)->create(['supplier_id' => null]);
        $line = GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
            'sku' => $item->sku, 'lot' => '00CARRERA', 'quantity_units' => 60, 'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => null,
        ]);
        app(InboundNotices::class)->link($admin, $notice, $receipt);
        $commands = app(TaskCommands::class);
        $created = $commands->create($admin, $scope + [
            'operation_key' => (string) Str::uuid(), 'source_type' => 'receipt', 'source_id' => $receipt->id,
            'kind' => 'recepcion', 'occurrence' => 'pda-race', 'priority' => 'normal', 'steps' => [
                ['instruction' => 'Recibe el albarán', 'kind' => 'physical', 'required' => true, 'source_ref' => $line->id],
            ],
        ]);
        $task = OperationalTask::query()->findOrFail($created['task_id']);
        $stepId = $task->steps()->sole()->id;
        $session = hash('sha256', (string) Str::uuid());
        $versioned = fn (array $body = []) => $body + ['operation_key' => (string) Str::uuid(), 'version' => $task->fresh()->version];
        $assignment = $commands->acquire($operator, $task->id, $versioned(), $session)['assignment']['id'];
        $commands->execute($operator, $task->id, $versioned(['assignment_id' => $assignment, 'action' => 'start']), $session);
        $commands->execute($operator, $task->id, $versioned([
            'assignment_id' => $assignment, 'action' => 'start_step', 'step_id' => $stepId,
        ]), $session);
        $body = $versioned([
            'assignment_id' => $assignment, 'action' => 'confirm_step', 'step_id' => $stepId,
            'receipt_lines' => [['id' => $line->id, 'article' => $item->sku, 'lot' => '00CARRERA', 'condition' => 'intact', 'quantity' => 60]],
        ]);
        $retry = $this->worker($operator, $task, $session, $body);
        $competing = $this->worker($operator, $task, $session, array_replace($body, ['operation_key' => (string) Str::uuid()]));

        DB::beginTransaction();
        try {
            $winner = $commands->execute($operator, $task->id, $body, $session,
                fn ($origin, $current, $step) => app(PdaReceipt::class)->record($operator, $origin, $current, $step, $body['receipt_lines'], admit: true));
            $retry->start();
            $competing->start();
            // The workers must contend for InnoDB locks while the winner is uncommitted.
            $deadline = microtime(true) + 10;
            do {
                usleep(50_000);
                $waiting = DB::table('performance_schema.data_lock_waits')->count();
            } while ($waiting < 2 && microtime(true) < $deadline);
            $this->assertGreaterThanOrEqual(2, $waiting, $retry->getOutput().$competing->getOutput());
            DB::commit();

            $this->assertEquals(['status' => 200, 'result' => $winner], $this->response($retry));
            $this->assertSame(['status' => 409], $this->response($competing));
            $this->assertSame(60, (int) StockPallet::query()->where('client_id', $client->id)->sum('quantity_units'));
            $this->assertSame(1, InventoryMovement::query()->where('client_id', $client->id)->count());
            $this->assertSame(1, $task->events()->where('action', 'confirm_step')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $retry->stop();
            $competing->stop();
        }
    }

    private function actor(string $role, array $scope): User
    {
        $actor = User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id')]);
        OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);

        return $actor;
    }

    private function worker(User $actor, OperationalTask $task, string $session, array $body): Process
    {
        $input = ['user' => $actor->id, 'task' => $task->id, 'session' => $session, 'body' => $body];

        return new Process([PHP_BINARY, base_path('tests/Support/GuidedPdaReceiptWorker.php'),
            base64_encode(json_encode($input, JSON_THROW_ON_ERROR)),
        ], base_path(), timeout: 30);
    }

    private function response(Process $process): array
    {
        $process->wait();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

        return json_decode(substr($process->getOutput(), strlen("ready\n")), true, flags: JSON_THROW_ON_ERROR);
    }
}
