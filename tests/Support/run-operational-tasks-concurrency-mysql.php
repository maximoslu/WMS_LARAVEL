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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_DATABASE') !== 'wms_u042_test'
    || getenv('DB_PORT') !== '33325' || getenv('DB_URL')) {
    throw new RuntimeException('Este ensayo exige la base desechable de U04.2 y sin DB_URL.');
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
    [, , $taskId, $userId, $session, $input, $delay] = $argv;
    $data = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
    if (isset($data['clock'])) {
        Carbon::setTestNow($data['clock']);
    }
    try {
        DB::transaction(function () use ($commands, $taskId, $userId, $session, $data, $delay): void {
            $actor = User::findOrFail($userId);
            $result = match ($data['action']) {
                'acquire' => 'version:'.$commands->acquire($actor, (int) $taskId, $data, $session)['version'],
                'renew' => 'renew:'.$commands->renew($actor, (int) $taskId, $data['assignment_id'], $session)['status'],
                default => 'version:'.$commands->execute($actor, (int) $taskId, $data, $session)['version'],
            };
            echo $result.PHP_EOL;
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
$uuid = static fn (): string => (string) Str::uuid();
$firstSession = hash('sha256', 'primera-sesion-del-laboratorio');
$secondSession = hash('sha256', 'segunda-sesion-del-laboratorio');

$newTask = static function () use ($commands, $admin, $client, $warehouse, $uuid): OperationalTask {
    $dispatch = GoodsDispatch::factory()->for($client)->create();
    $created = $commands->create($admin, [
        'operation_key' => $uuid(), 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
        'source_type' => 'dispatch', 'source_id' => $dispatch->id, 'kind' => 'preparacion', 'occurrence' => 'concurrencia', 'priority' => 'normal',
        'steps' => [['instruction' => 'Comprobación de prueba', 'kind' => 'check', 'required' => true]],
    ]);

    return OperationalTask::findOrFail($created['task_id']);
};

$worker = static fn (OperationalTask $task, User $actor, string $session, array $data, int $delay = 0): Process => new Process([
    PHP_BINARY, __FILE__, 'worker', (string) $task->id, (string) $actor->id, $session, json_encode($data, JSON_THROW_ON_ERROR), (string) $delay,
], $root);

$race = static function (Process $holder, Process $contender, string $firstResult, string $secondResult): void {
    $holder->start();
    $locked = $holder->waitUntil(fn (string $type, string $output): bool => str_contains($output, $firstResult));
    if (! $locked) {
        throw new RuntimeException('No se pudo completar el primer comando bajo bloqueo. '.$holder->getOutput().$holder->getErrorOutput());
    }

    $contender->mustRun();
    $holder->wait();
    if (trim($contender->getOutput()) !== $secondResult || ! $holder->isSuccessful()) {
        throw new RuntimeException('Resultado de concurrencia inesperado: '.$contender->getOutput().$holder->getErrorOutput());
    }
};

foreach ([$replacement, $operator] as $contender) {
    $task = $newTask();
    $input = ['action' => 'acquire', 'operation_key' => $uuid(), 'version' => $task->version];
    $race(
        $worker($task, $operator, $firstSession, $input, 1200000),
        $worker($task, $contender, $secondSession, array_replace($input, ['operation_key' => $uuid()])),
        'version:2', 'http:409',
    );
    if ($task->events()->where('action', 'acquire')->count() !== 1 || $task->fresh()->assignment_id !== $input['operation_key']) {
        throw new RuntimeException('La adquisición creó una segunda asignación.');
    }
    echo $contender->is($operator) ? "AC02: dos sesiones del mismo operario, una asignación.\n" : "AC01: dos operarios, una asignación.\n";
}

foreach ([['start', true], ['start', false], ['reassign', false]] as [$action, $sameKey]) {
    $task = $newTask();
    $acquired = $commands->acquire($operator, $task->id, ['version' => $task->version, 'operation_key' => $uuid()], $firstSession);
    $actor = $action === 'start' ? $operator : $admin;
    $input = ['operation_key' => $uuid(), 'action' => $action, 'version' => $acquired['version'], 'assignment_id' => $acquired['assignment']['id']];
    if ($action === 'reassign') {
        $input += ['assignee_id' => $replacement->id, 'reason' => 'Relevo ficticio'];
    }

    $next = $acquired['version'] + 1;
    $race($worker($task, $actor, $firstSession, $input, 1200000),
        $worker($task, $actor, $firstSession, $sameKey ? $input : array_replace($input, ['operation_key' => $uuid()])),
        "version:$next", $sameKey ? "version:$next" : 'http:409');
    if ($task->events()->where('action', $action)->count() !== 1 || $task->fresh()->version !== $next) {
        throw new RuntimeException('La carrera duplicó un evento.');
    }
    echo $action.($sameKey ? ' con misma clave: un único evento y mismo resultado.' : ' con claves diferentes: un único evento y 409.').PHP_EOL;
}

foreach ([false, true] as $expiredFirst) {
    $task = $newTask();
    $now = now()->startOfSecond();
    $acquired = $commands->acquire($operator, $task->id, ['version' => $task->version, 'operation_key' => $uuid()], $firstSession);
    $key = $acquired['assignment']['id'];
    $start = $commands->execute($operator, $task->id, [
        'action' => 'start', 'operation_key' => $uuid(), 'version' => $acquired['version'], 'assignment_id' => $key,
    ], $firstSession);
    $ttl = config('operational_tasks.assignment_ttl_seconds');
    $expires = $now->copy()->addSeconds($ttl + 2)->toDateTimeString();
    $renew = ['action' => 'renew', 'assignment_id' => $key, 'clock' => $expiredFirst ? $expires : $now->copy()->addSeconds($ttl - 1)->toDateTimeString()];
    $handover = [
        'action' => 'reassign', 'operation_key' => $uuid(), 'version' => $start['version'],
        'assignee_id' => $replacement->id, 'reason' => 'Desconexión ficticia', 'clock' => $expires,
    ];
    if ($expiredFirst) {
        $race($worker($task, $admin, $secondSession, $handover, 1200000),
            $worker($task, $operator, $firstSession, $renew), 'version:4', 'http:404');
    } else {
        $race($worker($task, $operator, $firstSession, $renew, 1200000),
            $worker($task, $admin, $secondSession, $handover), 'renew:current', 'http:409');
    }

    $current = $task->fresh();
    if ($expiredFirst ? ($current->assignment_id !== null || (int) $current->assignee_id !== $replacement->id)
        : ($current->assignment_id !== $key || (int) $current->assignee_id !== $operator->id)) {
        throw new RuntimeException('El resultado final no corresponde al responsable vencedor.');
    }
    echo $expiredFirst ? "AC11: reasignación tras caducar invalida la renovación tardía.\n" : "AC11: renovación anterior a caducar impide la reasignación en curso.\n";
}
