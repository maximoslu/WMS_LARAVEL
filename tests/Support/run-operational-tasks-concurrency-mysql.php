<?php

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_DATABASE') !== 'wms_u041_test'
    || getenv('DB_PORT') !== '33324' || getenv('DB_URL')) {
    throw new RuntimeException('Este ensayo exige la base desechable de U04.1 y sin DB_URL.');
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});
$commands = $app->make(TaskCommands::class);

if (($argv[1] ?? null) === 'worker') {
    [, , $taskId, $userId, $input, $delay] = $argv;
    try {
        DB::transaction(function () use ($commands, $taskId, $userId, $input, $delay): void {
            $receipt = $commands->execute(User::findOrFail($userId), (int) $taskId, json_decode($input, true, flags: JSON_THROW_ON_ERROR));
            echo 'version:'.$receipt['version'].PHP_EOL;
            flush();
            usleep((int) $delay);
        });
    } catch (HttpExceptionInterface $exception) {
        echo 'http:'.$exception->getStatusCode().PHP_EOL;
    }

    exit;
}

$app->make(RoleSeeder::class)->run();
$client = Client::factory()->create();
$warehouse = Warehouse::factory()->for($client)->create();
$users = [];
foreach ([Role::ADMINISTRACION, Role::ALMACEN, Role::ALMACEN] as $role) {
    $user = User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id'), 'active' => true]);
    OperationalTaskScope::query()->create([
        'user_id' => $user->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
    ]);
    $users[] = $user;
}
[$admin, $operator, $replacement] = $users;

foreach ([['start', true], ['start', false], ['reassign', false]] as [$action, $sameKey]) {
    $dispatch = GoodsDispatch::factory()->for($client)->create();
    $created = $commands->create($admin, [
        'operation_key' => (string) Str::uuid(), 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
        'source_type' => 'dispatch', 'source_id' => $dispatch->id, 'kind' => 'preparacion', 'occurrence' => 'concurrencia', 'priority' => 'normal',
        'steps' => [['instruction' => 'Comprobación de prueba', 'kind' => 'check', 'required' => true]],
    ]);
    $task = OperationalTask::findOrFail($created['task_id']);
    $assigned = $commands->execute($admin, $task->id, [
        'operation_key' => (string) Str::uuid(), 'action' => 'assign', 'version' => $task->version, 'assignee_id' => $operator->id,
    ]);
    $actor = $action === 'start' ? $operator : $admin;
    $command = [PHP_BINARY, __FILE__, 'worker', (string) $task->id, (string) $actor->id];
    $input = ['operation_key' => (string) Str::uuid(), 'action' => $action, 'version' => $assigned['version']];
    if ($action === 'reassign') {
        $input += ['assignee_id' => $replacement->id, 'reason' => 'Relevo ficticio'];
    }

    $expectedVersion = $assigned['version'] + 1;
    $holdingLock = new Process([...$command, json_encode($input, JSON_THROW_ON_ERROR), '1200000'], $root);
    $holdingLock->start();
    $locked = $holdingLock->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'version:'.$expectedVersion));
    if (! $locked) {
        throw new RuntimeException('No se pudo completar el primer comando bajo bloqueo. '.$holdingLock->getOutput().$holdingLock->getErrorOutput());
    }
    if (! $sameKey) {
        $input['operation_key'] = (string) Str::uuid();
    }
    $contender = new Process([...$command, json_encode($input, JSON_THROW_ON_ERROR), '0'], $root);
    $contender->mustRun();
    $holdingLock->wait();
    $expected = $sameKey ? 'version:'.$expectedVersion : 'http:409';
    if (trim($contender->getOutput()) !== $expected || ! $holdingLock->isSuccessful()
        || $task->events()->where('action', $action)->count() !== 1 || $task->fresh()->version !== $expectedVersion) {
        throw new RuntimeException('Resultado de concurrencia inesperado: '.$contender->getOutput().$holdingLock->getErrorOutput());
    }
    echo $action.($sameKey ? ' con la misma clave: un único evento y mismo resultado.' : ' con claves diferentes: un único evento y conflicto 409.').PHP_EOL;
}
