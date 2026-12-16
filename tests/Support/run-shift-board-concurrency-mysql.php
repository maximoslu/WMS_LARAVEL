<?php

use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ShiftBoard\ShiftBoardAssignments;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2);
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33446'
    || getenv('DB_DATABASE') !== 'wms_u046_synthetic' || getenv('DB_USERNAME') !== 'root'
    || getenv('DB_PASSWORD') || getenv('DB_URL') || getenv('DB_SOCKET') || getenv('APP_CONFIG_CACHE') !== false
    || file_exists($root.'/.env') || file_exists($root.'/bootstrap/cache/config.php')
    || file_exists($root.'/.env.u046-isolated') || file_exists($root.'/.env.u046-isolated.testing')) {
    throw new RuntimeException('Este ensayo exige exclusivamente el MySQL desechable de U04.6.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.u046-isolated');
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

function waitForMarker(string $path): void
{
    $deadline = microtime(true) + 10;
    while (! is_file($path) && microtime(true) < $deadline) {
        usleep(25000);
    }

    if (! is_file($path)) {
        throw new RuntimeException('No llegó la señal del proceso paralelo.');
    }
}

if (($argv[1] ?? null) === 'worker') {
    [, , $actorId, $taskId, $payload, $marker, $role] = $argv;
    $actor = User::query()->findOrFail((int) $actorId);
    $input = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    try {
        if ($role === 'contender') {
            touch($marker.'.contender');
        }

        $receipt = DB::transaction(function () use ($app, $actor, $taskId, $input, $marker, $role): array {
            $receipt = $app->make(ShiftBoardAssignments::class)->execute($actor, (int) $taskId, $input);

            if ($role === 'holder') {
                touch($marker.'.holder');
                waitForMarker($marker.'.contender');
                usleep(400000);
            }

            return $receipt;
        });
        echo 'version:'.$receipt['version'].PHP_EOL;
    } catch (HttpExceptionInterface $exception) {
        echo 'http:'.$exception->getStatusCode().PHP_EOL;
    }

    exit;
}

$app->make(RoleSeeder::class)->run();
$client = Client::factory()->create();
$warehouse = Warehouse::factory()->for($client)->create(['code' => 'BOARD-'.Str::random(10)]);
$actors = [];
foreach ([Role::ADMINISTRACION, Role::ADMINISTRACION, Role::ALMACEN, Role::ALMACEN] as $slug) {
    $actor = User::factory()->withRole(Role::query()->where('slug', $slug)->firstOrFail())->create();
    OperationalTaskScope::query()->create([
        'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
    ]);
    $actors[] = $actor;
}

[$manager, $otherManager, $operator, $alternate] = $actors;
foreach ([false, true] as $repeat) {
    $key = (string) Str::uuid();
    $task = OperationalTask::query()->create([
        'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $manager->id,
        'kind' => 'preparacion', 'source_type' => 'dispatch', 'source_id' => 999998,
        'occurrence' => $key, 'creation_key' => $key, 'priority' => 1, 'status' => OperationalTask::PENDING, 'version' => 1,
    ]);
    $command = ['action' => 'assign', 'assignee_id' => $operator->id, 'version' => 1, 'operation_key' => (string) Str::uuid()];
    $other = $repeat ? $command : array_replace($command, ['assignee_id' => $alternate->id, 'operation_key' => (string) Str::uuid()]);
    $marker = $root.'/storage/framework/cache/u046-race-'.$key;
    $worker = static fn (User $actor, array $data, string $role): Process => new Process([
        PHP_BINARY, __FILE__, 'worker', (string) $actor->id, (string) $task->id, json_encode($data, JSON_THROW_ON_ERROR), $marker, $role,
    ], $root, timeout: 20);
    $holder = $worker($manager, $command, 'holder');
    $contender = $worker($repeat ? $manager : $otherManager, $other, 'contender');
    $holder->start();
    try {
        waitForMarker($marker.'.holder');
        $contender->mustRun();
        $holder->wait();
    } finally {
        $holder->stop();
        foreach ([$marker.'.holder', $marker.'.contender'] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
    $expected = $repeat ? 'version:2' : 'http:409';
    if (! $holder->isSuccessful() || trim($contender->getOutput()) !== $expected
        || $task->events()->where('action', 'assign')->count() !== 1 || (int) $task->fresh()->assignee_id !== $operator->id) {
        throw new RuntimeException('Resultado de carrera inesperado. '.$contender->getOutput().$holder->getErrorOutput());
    }
    echo $repeat ? "Misma clave: mismo recibo y un evento.\n" : "Dos gestores: una asignación y conflicto 409.\n";
}
