<?php

namespace Tests\Integration;

use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PutawayPilot;
use App\Services\Stock\StockPutaway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\PutawayFixture;
use Tests\TestCase;

class PutawayCapacityConcurrencyTest extends TestCase
{
    public function test_two_operators_cannot_receive_instructions_for_the_last_place(): void
    {
        $this->requireLaboratory();
        [, $operator, , $destination, , $a, $b] = PutawayFixture::make(Str::uuid().'.test');
        $other = User::factory()->create(['role_id' => $operator->role_id]);
        OperationalTaskScope::query()->create($b['task']->only(['client_id', 'warehouse_id']) + ['user_id' => $other->id, 'enabled' => true]);
        $commands = app(TaskCommands::class);
        $putaway = app(StockPutaway::class);
        $prepare = function (array $candidate, User $actor, string $session) use ($commands): array {
            $task = $candidate['task'];
            $acquire = $commands->acquire($actor, $task->id, ['version' => $task->version, 'operation_key' => (string) Str::uuid()], $session);
            $assignment = $acquire['assignment']['id'];
            $commands->execute($actor, $task->id, ['assignment_id' => $assignment, 'version' => $task->fresh()->version,
                'action' => 'start', 'operation_key' => (string) Str::uuid()], $session);

            return ['assignment_id' => $assignment, 'version' => $task->fresh()->version, 'action' => 'start_step',
                'operation_key' => (string) Str::uuid(), 'step_id' => $task->steps()->sole()->id, 'putaway' => $candidate['intent']];
        };
        $first = $prepare($a, $operator, 'lab-a');
        $second = $prepare($b, $other, 'lab-b');
        $this->assertSame('eligible', $putaway->view($a['task'])['proposals'][0]['status']);
        $this->assertSame('eligible', $putaway->view($b['task'])['proposals'][0]['status']);
        $data = ['user' => $other->id, 'task' => $b['task']->id, 'body' => $second, 'session' => 'lab-b'];
        $worker = new Process([PHP_BINARY, base_path('tests/Support/PutawayRaceWorker.php'), base64_encode(json_encode($data, JSON_THROW_ON_ERROR))], base_path(), timeout: 20);
        DB::beginTransaction();
        try {
            $commands->execute($operator, $a['task']->id, $first, 'lab-a');
            $this->assertWorkerWaits($worker);
            DB::commit();
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('rejected', $worker->getOutput());
            $this->assertSame(1, DB::table('stock_putaways')->where('held_location_id', $destination->id)->count());
            $this->assertSame(0, $b['task']->events()->where('action', 'start_step')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_a_concurrent_task_creation_cannot_pass_a_committed_pilot_closure(): void
    {
        $this->requireLaboratory();
        [$admin, , , , , $a, $b] = PutawayFixture::make(Str::uuid().'.test');
        $scope = $a['task']->only(['client_id', 'warehouse_id']);
        $other = User::factory()->create(['role_id' => $admin->role_id]);
        OperationalTaskScope::query()->create($scope + ['user_id' => $other->id, 'enabled' => true]);
        $commands = app(TaskCommands::class);
        foreach ([$a['task'], $b['task']] as $task) {
            $commands->execute($admin, $task->id, [
                'operation_key' => (string) Str::uuid(), 'version' => $task->version,
                'action' => 'close_putaway', 'reason' => 'Sin instrucción en el fin de ensayo',
            ]);
        }
        $creation = array_replace($a['creation'], ['operation_key' => (string) Str::uuid()]);
        $data = ['user' => $other->id, 'creation' => $creation];
        $worker = new Process([PHP_BINARY, base_path('tests/Support/PutawayRaceWorker.php'), base64_encode(json_encode($data, JSON_THROW_ON_ERROR))], base_path(), timeout: 20);
        DB::beginTransaction();
        try {
            app(PutawayPilot::class)->close($admin, $scope['client_id'], $scope['warehouse_id'], (string) Str::uuid(), 'Fin del ensayo');
            $this->assertWorkerWaits($worker);
            DB::commit();
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('closed', $worker->getOutput());
            $this->assertDatabaseHas('putaway_pilot_closures', $scope);
            $this->assertDatabaseMissing('operational_tasks', ['creation_key' => $creation['operation_key']]);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    private function requireLaboratory(): void
    {
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'wms_u05i_h2_race'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33655
            || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Ejecutar sobre el MySQL aislado de HILO 2.');
        }

        config(['wms.putaway_laboratory' => true]);
    }

    private function assertWorkerWaits(Process $worker): void
    {
        $worker->start();
        $deadline = microtime(true) + 10;
        do {
            usleep(50_000);
            $waiting = DB::table('performance_schema.data_lock_waits')->count();
        } while ($waiting < 1 && microtime(true) < $deadline);
        $this->assertGreaterThanOrEqual(1, $waiting, $worker->getErrorOutput());
    }
}
