<?php

namespace Tests\Integration;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaConfirmation;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PdaConfirmationConcurrencyTest extends TestCase
{
    public function test_two_operators_cannot_acquire_the_same_available_task(): void
    {
        $this->requireRaceDatabase();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $dispatch = GoodsDispatch::factory()->for($client)->create();
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        $role = Role::query()->where('slug', Role::ALMACEN)->valueOrFail('id');
        $first = User::factory()->create(['role_id' => $role]);
        $second = User::factory()->create(['role_id' => $role]);
        foreach ([$first, $second] as $operator) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $operator->id, 'enabled' => true]);
        }
        $task = OperationalTask::query()->create($scope + [
            'kind' => 'preparacion', 'source_type' => 'dispatch', 'source_id' => $dispatch->id,
            'occurrence' => (string) Str::uuid(), 'priority' => 3, 'status' => OperationalTask::PENDING, 'version' => 1,
            'creation_key' => (string) Str::uuid(), 'created_by' => $first->id,
        ]);
        $input = ['version' => 1, 'operation_key' => (string) Str::uuid()];
        $session = hash('sha256', Str::random(32));
        $competing = $this->worker([
            'action' => 'acquire', 'task' => $task->id, 'user' => $second->id, 'session' => hash('sha256', Str::random(32)),
            'body' => ['version' => 1, 'operation_key' => (string) Str::uuid()],
        ]);
        DB::beginTransaction();
        try {
            $receipt = app(TaskCommands::class)->acquire($first, $task->id, $input, $session);
            $competing->start();
            $this->assertTrue($competing->waitUntil(fn (string $type, string $output) => str_contains($output, 'ready')));
            $this->assertTrue($competing->isRunning());
            DB::commit();

            $this->assertSame(409, $this->workerResult($competing)['status']);
            $this->assertSame($first->id, $task->fresh()->assignee_id);
            $this->assertSame(2, $task->fresh()->version);
            $this->assertEquals($receipt, app(TaskCommands::class)->acquire($first, $task->id, $input, $session));
            $this->assertSame(1, $task->events()->where('action', 'acquire')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $competing->stop();
        }
    }

    public function test_two_terminals_cannot_claim_one_physical_effect_and_replay_returns_the_committed_receipt(): void
    {
        $this->requireRaceDatabase();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $location = Location::factory()->for($warehouse)->create();
        $item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
        $stock = StockPallet::factory()->for($client)->for($item)->for($location)->create([
            'lot' => 'CONCURRENCIA', 'quantity_units' => 200, 'units_per_pallet' => 100, 'peak_1' => 0,
        ]);
        $dispatch = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_SENT]);
        $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create([
            'stock_pallet_id' => $stock->id, 'item_id' => $item->id, 'sku' => $item->sku,
            'lot' => $stock->lot, 'units_per_pallet' => 100, 'pallets' => 1, 'requested_pallets' => 1,
            'requested_units' => 100, 'loaded_pallets' => 1, 'confirmed_at' => now(),
        ]);
        $this->assertTrue(app(GoodsDispatchWorkflowService::class)->applyMissingStock($dispatch));
        $movement = InventoryMovement::query()->where('source_id', $dispatch->id)->sole();
        $first = $this->terminal($dispatch, $line, $warehouse, $movement);
        $second = $this->terminal($dispatch, $line, $warehouse, $movement);
        $competing = $this->worker($second);
        $replay = $this->worker($first);

        DB::beginTransaction();
        try {
            $receipt = app(TaskCommands::class)->execute(User::query()->findOrFail($first['user']), $first['task'], $first['body'], $first['session'],
                fn ($origin, $task, $step, $evidence) => app(PdaConfirmation::class)->validate($origin, $task, $step, $evidence, null, []));
            foreach ([$competing, $replay] as $worker) {
                $worker->start();
                $this->assertTrue($worker->waitUntil(fn (string $type, string $output) => str_contains($output, 'ready')));
                $this->assertTrue($worker->isRunning());
            }
            DB::commit();

            $this->assertSame(409, $this->workerResult($competing)['status']);
            $response = $this->workerResult($replay);
            $this->assertSame(200, $response['status']);
            $this->assertEquals($receipt, $response['result']);
            $this->assertSame(1, OperationalTaskEvent::query()->whereIn('operational_task_id', [$first['task'], $second['task']])->count());
            $this->assertSame(1, OperationalTaskStep::query()->where('evidence_type', 'inventory_movement')->where('evidence_id', $movement->id)->count());
            $this->assertSame(OperationalTask::IN_PROGRESS, OperationalTaskStep::query()->findOrFail($second['body']['step_id'])->status);
            $this->assertSame(100, $stock->fresh()->quantity_units);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $competing->stop();
            $replay->stop();
        }
    }

    private function requireRaceDatabase(): void
    {
        $database = config('database.connections.mysql.database');
        $port = (int) config('database.connections.mysql.port');
        $central = $port === 33320 && $database === getenv('WMS_C003C_DATABASE')
            && preg_match('/^wms_recovery_c003c_[a-f0-9]{12}$/D', $database) && getenv('WMS_C003C_PDA_RACE') === '1';
        $legacy = $port === 33327 && $database === 'wms_u045_h1_race';
        if (! app()->environment('testing') || DB::getDriverName() !== 'mysql'
            || config('database.connections.mysql.host') !== '127.0.0.1' || config('database.connections.mysql.url')
            || (! $central && ! $legacy)) {
            $this->markTestSkipped('Run against the isolated PDA MySQL concurrency schema.');
        }
    }

    private function terminal(GoodsDispatch $dispatch, GoodsDispatchLine $line, Warehouse $warehouse, InventoryMovement $movement): array
    {
        $scope = ['client_id' => $dispatch->client_id, 'warehouse_id' => $warehouse->id];
        $user = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ALMACEN)->valueOrFail('id')]);
        OperationalTaskScope::query()->create($scope + ['user_id' => $user->id, 'enabled' => true]);
        $session = hash('sha256', Str::random(32));
        $assignment = (string) Str::uuid();
        $task = OperationalTask::query()->create($scope + [
            'kind' => 'preparacion', 'source_type' => 'dispatch', 'source_id' => $dispatch->id,
            'occurrence' => (string) Str::uuid(), 'priority' => 3, 'status' => OperationalTask::IN_PROGRESS, 'version' => 3,
            'creation_key' => (string) Str::uuid(), 'assignee_id' => $user->id, 'created_by' => $user->id,
            'assignment_id' => $assignment, 'assignment_session_hash' => $session, 'assignment_expires_at' => now()->addMinutes(10),
        ]);
        $step = $task->steps()->create([
            'kind' => 'physical', 'instruction' => 'Confirma la retirada', 'source_ref' => $line->id, 'position' => 1,
            'required' => true, 'status' => OperationalTask::IN_PROGRESS, 'started_at' => now(),
        ]);

        return ['task' => $task->id, 'user' => $user->id, 'session' => $session, 'body' => [
            'action' => 'confirm_step', 'operation_key' => (string) Str::uuid(), 'version' => $task->version,
            'step_id' => $step->id, 'assignment_id' => $assignment, 'evidence_id' => $movement->id,
        ]];
    }

    private function worker(array $input): Process
    {
        return new Process([PHP_BINARY, base_path('tests/Support/PdaConfirmationWorker.php')], base_path(),
            input: json_encode($input, JSON_THROW_ON_ERROR), timeout: 20);
    }

    private function workerResult(Process $worker): array
    {
        $worker->wait();
        $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());

        return json_decode(substr($worker->getOutput(), strlen("ready\n")), true, flags: JSON_THROW_ON_ERROR);
    }
}
