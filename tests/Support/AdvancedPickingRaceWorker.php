<?php

use App\Models\PickingReplenishmentRule;
use App\Models\User;
use App\Services\Stock\PickingReplenishments;
use App\Services\Stock\PickingWaves;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33691
    || config('database.connections.mysql.url') || config('database.connections.mysql.database') !== 'wms_u11_race') {
    exit(4);
}
config(['wms.picking_laboratory' => true, 'wms.picking_waves_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
[$actorId, $command, $encoded] = array_slice($argv, 1);
$actor = User::query()->findOrFail($actorId);
$data = json_decode(base64_decode($encoded, true), true, flags: JSON_THROW_ON_ERROR);
try {
    if ($command === 'wave') {
        echo app(PickingWaves::class)->create($actor, $data)->id;
    } else {
        $rule = PickingReplenishmentRule::query()->findOrFail($data['rule']);
        echo app(PickingReplenishments::class)->plan($actor, $rule, $data['key'])->id;
    }
} catch (ValidationException $error) {
    if ($command !== 'wave' || $error->getMessage() !== 'El carro aún tiene una oleada abierta en esta nave.') {
        throw $error;
    }
    echo 'carro-ocupado';
}
