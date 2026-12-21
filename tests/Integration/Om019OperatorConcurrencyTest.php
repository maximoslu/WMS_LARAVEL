<?php

namespace Tests\Integration;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Om019OperatorConcurrencyTest extends TestCase
{
    public function test_two_operators_cannot_take_the_same_task_at_the_same_time(): void
    {
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'wms_om019_race'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33859
            || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Necesita el MySQL aislado de OM-019.');
        }

        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $order = GoodsDispatch::factory()->for($client)->create(['status' => GoodsDispatch::STATUS_PREPARING]);
        $supervisor = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        [$first, $second] = User::factory()->count(2)->withRole(Role::query()->where('slug', Role::OPERARIO)->sole())->create()->all();
        foreach ([$first, $second] as $operator) {
            OperationalTaskScope::create($scope + ['user_id' => $operator->id, 'enabled' => true]);
        }

        $commands = app(TaskCommands::class);
        $created = $commands->create($supervisor, $scope + [
            'kind' => 'carga', 'source_type' => 'dispatch', 'source_id' => $order->id, 'occurrence' => 'om019-race',
            'priority' => 'normal', 'operation_key' => (string) Str::uuid(),
            'steps' => [['instruction' => 'Comprobación de laboratorio', 'kind' => 'check', 'required' => true]],
        ]);
        $task = OperationalTask::query()->findOrFail($created['task_id']);
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            if (!app()->environment('testing') || config('database.connections.mysql.host') !== '127.0.0.1'
                || config('database.connections.mysql.database') !== 'wms_om019_race'
                || (int) config('database.connections.mysql.port') !== 33859 || config('database.connections.mysql.url')) {
                exit(8);
            }
            $input = json_decode(getenv('WMS_OM019_RACE_INPUT'), true, flags: JSON_THROW_ON_ERROR);
            $actor = App\Models\User::query()->findOrFail($input['user']);
            echo "ready\n";
            try {
                app(App\Services\OperationalTasks\TaskCommands::class)->acquire($actor, $input['task'], $input['body'], 'om019-terminal-b');
                echo "200\n";
            } catch (Symfony\Component\HttpKernel\Exception\HttpException $error) {
                echo $error->getStatusCode().PHP_EOL;
            }
            PHP;
        $worker = new Process([PHP_BINARY, '-r', $script], base_path(), [
            'APP_ENV' => 'testing', 'WMS_OM019_RACE_INPUT' => json_encode([
                'task' => $task->id, 'user' => $second->id,
                'body' => ['version' => $task->version, 'operation_key' => (string) Str::uuid()],
            ], JSON_THROW_ON_ERROR),
        ], timeout: 15);

        DB::beginTransaction();
        try {
            $commands->acquire($first, $task->id, ['version' => $task->version, 'operation_key' => (string) Str::uuid()], 'om019-terminal-a');
            $worker->start();
            $this->assertTrue($worker->waitUntil(fn (string $type, string $output) => str_contains($output, 'ready')));
            $this->assertTrue($worker->isRunning());
            DB::commit();
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertSame('409', last(preg_split('/\R/', trim($worker->getOutput()))));
            $this->assertSame($first->id, $task->fresh()->assignee_id);
            $this->assertSame(1, $task->events()->where('action', 'acquire')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }
}
