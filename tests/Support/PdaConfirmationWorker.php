<?php

use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaConfirmation;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require (getenv('APP_BASE_PATH') ?: dirname(__DIR__, 2)).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = config('database.connections.mysql.database');
$port = (int) config('database.connections.mysql.port');
$central = $port === 33320 && $database === getenv('WMS_C003C_DATABASE')
    && preg_match('/^wms_recovery_c003c_[a-f0-9]{12}$/D', $database) && getenv('WMS_C003C_PDA_RACE') === '1';
$legacy = $port === 33327 && $database === 'wms_u045_h1_race';
if (! app()->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || config('database.connections.mysql.url')
    || (! $central && ! $legacy)) {
    throw new RuntimeException('Este ensayo exige el MySQL aislado de PDA.');
}

$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$user = User::query()->findOrFail($input['user']);
fwrite(STDOUT, "ready\n");
try {
    $commands = app(TaskCommands::class);
    $result = ($input['action'] ?? null) === 'acquire'
        ? $commands->acquire($user, $input['task'], $input['body'], $input['session'])
        : $commands->execute($user, $input['task'], $input['body'], $input['session'],
            fn ($origin, $task, $step, $evidence) => app(PdaConfirmation::class)->validate($origin, $task, $step, $evidence, null, []));
    fwrite(STDOUT, json_encode(['status' => 200, 'result' => $result], JSON_THROW_ON_ERROR));
} catch (HttpExceptionInterface $exception) {
    fwrite(STDOUT, json_encode(['status' => $exception->getStatusCode()], JSON_THROW_ON_ERROR));
}
