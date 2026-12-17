<?php

use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\PilotRetirement;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33655
    || config('database.connections.mysql.database') !== 'wms_u05i_h2_race' || config('database.connections.mysql.url')) {
    throw new RuntimeException('Este ensayo exige el MySQL aislado de HILO 2.');
}
config(['wms.putaway_laboratory' => true]);
$input = json_decode(base64_decode($argv[1], true), true, flags: JSON_THROW_ON_ERROR);
$actor = User::query()->findOrFail($input['user']);
try {
    $commands = app(TaskCommands::class);
    if (isset($input['retirement'])) {
        $action = $input['retirement'];
        $receipt = app(PilotRetirement::class)->execute(
            $actor, $action['client_id'], $action['warehouse_id'], $action['action'], $action['key'], $action['data']
        );
        echo json_encode($receipt, JSON_THROW_ON_ERROR);
    } elseif (isset($input['creation'])) {
        $commands->create($actor, $input['creation']);
        echo 'created';
    } else {
        $commands->execute($actor, $input['task'], $input['body'], $input['session']);
        echo 'issued';
    }
} catch (ValidationException $exception) {
    echo 'rejected';
} catch (HttpException $exception) {
    if ($exception->getStatusCode() === 409 && $exception->getMessage() === 'El piloto está cerrado para este cliente y nave.') {
        echo 'closed';
    } else {
        throw $exception;
    }
}
