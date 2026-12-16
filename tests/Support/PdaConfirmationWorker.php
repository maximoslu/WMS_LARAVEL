<?php

use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Pda\PdaConfirmation;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33327
    || config('database.connections.mysql.database') !== 'wms_u045_h1_race' || config('database.connections.mysql.url')) {
    throw new RuntimeException('Este ensayo exige el MySQL aislado de U04.5.');
}

$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$user = User::query()->findOrFail($input['user']);
fwrite(STDOUT, "ready\n");
try {
    $result = app(TaskCommands::class)->execute($user, $input['task'], $input['body'], $input['session'],
        fn ($origin, $task, $step, $evidence) => app(PdaConfirmation::class)->validate($origin, $task, $step, $evidence, null, []));
    fwrite(STDOUT, json_encode(['status' => 200, 'result' => $result], JSON_THROW_ON_ERROR));
} catch (HttpExceptionInterface $exception) {
    fwrite(STDOUT, json_encode(['status' => $exception->getStatusCode()], JSON_THROW_ON_ERROR));
}
