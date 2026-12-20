<?php

namespace Tests\Integration;

use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PilotRetirement;
use App\Services\Stock\PutawayPilot;
use App\Services\Stock\StockPutaway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\PutawayFixture;
use Tests\Support\ReplenishmentFixture;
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

    public function test_two_replenishments_cannot_commit_the_last_place(): void
    {
        $this->requireLaboratory();
        ['admin' => $admin, 'operator' => $operator, 'second' => $second, 'scope' => $scope,
            'origin' => $origin, 'units' => $units] = ReplenishmentFixture::make(initialAtOrigin: false);
        $commands = app(TaskCommands::class);
        $prepare = function (array $entry, User $actor, string $session) use ($admin, $scope, $origin, $commands): array {
            $task = $commands->create($admin, ReplenishmentFixture::creation($entry, $scope, ['replenishment_destination_id' => $origin->id]))['task_id'];
            $assignment = $commands->acquire($actor, $task, ['version' => 1, 'operation_key' => (string) Str::uuid()], $session)['assignment']['id'];
            $commands->execute($actor, $task, ['assignment_id' => $assignment, 'version' => 2,
                'action' => 'start', 'operation_key' => (string) Str::uuid()], $session);
            $step = DB::table('operational_task_steps')->where('operational_task_id', $task)->value('id');

            return ['user' => $actor->id, 'task' => $task, 'session' => $session, 'body' => [
                'assignment_id' => $assignment, 'version' => 3, 'action' => 'start_step', 'operation_key' => (string) Str::uuid(),
                'step_id' => $step, 'putaway' => ReplenishmentFixture::intent($entry, $origin),
            ]];
        };
        $winner = $prepare($units['A'], $operator, 'replenishment-a');
        $loser = $prepare($units['B'], $second, 'replenishment-b');
        $worker = new Process([PHP_BINARY, base_path('tests/Support/PutawayRaceWorker.php'), base64_encode(json_encode($loser, JSON_THROW_ON_ERROR))], base_path(), timeout: 20);
        DB::beginTransaction();
        try {
            $commands->execute($operator, $winner['task'], $winner['body'], $winner['session']);
            $this->assertWorkerWaits($worker);
            DB::commit();
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('rejected', $worker->getOutput());
            $this->assertDatabaseMissing('pilot_guided_moves', ['operational_task_step_id' => $loser['body']['step_id']]);
            $this->assertSame(1, DB::table('stock_putaways')->where('held_location_id', $origin->id)->count());
            $commands->execute($operator, $winner['task'], array_replace($winner['body'], [
                'version' => 4, 'action' => 'confirm_step', 'operation_key' => (string) Str::uuid(),
            ]), $winner['session']);
            $this->assertSame(0, DB::table('stock_putaways')->where('held_location_id', $origin->id)->count());
            $this->assertDatabaseHas('stock_pallets', ['id' => $units['A']['batch']->id, 'location_id' => $origin->id]);
            $this->assertDatabaseHas('stock_pallets', ['id' => $units['B']['batch']->id, 'location_id' => $units['B']['batch']->location_id]);
            $this->assertDatabaseHas('inventory_movements', ['to_location_id' => $origin->id, 'units_delta' => 0]);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }

    public function test_concurrent_retirement_and_reopening_replay_each_receipt_once(): void
    {
        $this->requireLaboratory();
        [$admin, $operator, $origin, $destination, , $a, $b] = PutawayFixture::make(Str::uuid().'.test');
        $director = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        $client = $a['task']->client_id;
        $warehouse = $a['task']->warehouse_id;
        $commands = app(TaskCommands::class);
        foreach ([$a['task'], $b['task']] as $task) {
            $commands->execute($admin, $task->id, ['version' => $task->version, 'operation_key' => (string) Str::uuid(),
                'action' => 'close_putaway', 'reason' => 'Cierre de ensayo']);
        }
        app(PutawayPilot::class)->close($admin, $client, $warehouse, (string) Str::uuid(), 'Fin del ensayo');
        $service = app(PilotRetirement::class);
        $scope = [
            ['location_id' => $origin->id, 'role' => 'origin'],
            ['location_id' => $b['batch']->location_id, 'role' => 'origin'],
            ['location_id' => $destination->id, 'role' => 'destination'],
        ];
        $receipt = $service->execute($admin, $client, $warehouse, 'request', (string) Str::uuid(), ['scope' => $scope]);
        $custody = collect([$a, $b])->map(fn (array $entry) => [
            'batch_id' => $entry['batch']->id, 'location_id' => $entry['batch']->location_id,
            'custodian' => 'Encargado ficticio', 'handover' => 'Custodia en posición actual',
        ])->all();
        $sign = function (array $last) use ($service, $admin, $operator, $director, $client, $warehouse, $custody): array {
            $step = $service->execute($operator, $client, $warehouse, 'count', (string) Str::uuid(), [
                'retirement_id' => $last['retirement_id'], 'version' => $last['version'],
                'counted_at' => now()->toIso8601String(), 'physical' => $service->countTemplate($operator, $client, $warehouse), 'custody' => $custody,
            ]);
            $step = $service->execute($admin, $client, $warehouse, 'review', (string) Str::uuid(),
                ['retirement_id' => $step['retirement_id'], 'version' => $step['version']]);

            return $service->execute($director, $client, $warehouse, 'authorize', (string) Str::uuid(), [
                'retirement_id' => $step['retirement_id'], 'version' => $step['version'], 'executor_id' => $admin->id,
                'starts_at' => now()->subMinute()->toIso8601String(), 'ends_at' => now()->addHour()->toIso8601String(),
            ]);
        };
        foreach (['retire', 'reopen'] as $action) {
            $last = $sign($receipt);
            $key = (string) Str::uuid();
            $body = ['retirement_id' => $last['retirement_id'], 'version' => $last['version']];
            $input = ['user' => $admin->id, 'retirement' => [
                'client_id' => $client, 'warehouse_id' => $warehouse, 'action' => $action, 'key' => $key, 'data' => $body,
            ]];
            $worker = new Process([PHP_BINARY, base_path('tests/Support/PutawayRaceWorker.php'), base64_encode(json_encode($input, JSON_THROW_ON_ERROR))], base_path(), timeout: 20);
            DB::beginTransaction();
            try {
                $receipt = $service->execute($admin, $client, $warehouse, $action, $key, $body);
                $this->assertWorkerWaits($worker);
                DB::commit();
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $this->assertEquals($receipt, json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR));
                $this->assertSame(1, DB::table('pilot_retirement_events')->where('pilot_retirement_id', $receipt['retirement_id'])
                    ->where('action', $action)->count());
            } finally {
                if (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                $worker->stop();
            }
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
