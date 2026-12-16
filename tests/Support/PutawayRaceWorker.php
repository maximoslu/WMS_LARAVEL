<?php

use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33455
    || config('database.connections.mysql.database') !== 'wms_u055_h2_race' || config('database.connections.mysql.url')) {
    throw new RuntimeException('Este ensayo exige el MySQL aislado de HILO 2.');
}
config(['wms.putaway_laboratory' => true]);
$input = json_decode(base64_decode($argv[1], true), true, flags: JSON_THROW_ON_ERROR);
$actor = User::query()->findOrFail($input['user']);
try {
    app(TaskCommands::class)->execute($actor, $input['task'], $input['body'], $input['session']);
    echo 'issued';
} catch (ValidationException $exception) {
    echo 'rejected';
}
