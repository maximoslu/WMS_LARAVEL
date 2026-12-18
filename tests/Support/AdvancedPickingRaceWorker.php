<?php

use App\Models\MerchandiseRequest;
use App\Models\PickingReplenishmentRule;
use App\Models\User;
use App\Services\Logistics\PalletPreparationAuthorization;
use App\Services\Stock\CrossDocking;
use App\Services\Stock\PickingReplenishments;
use App\Services\Stock\PickingWaves;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || config('database.connections.mysql.url') || ! in_array([
        (int) config('database.connections.mysql.port'), config('database.connections.mysql.database'),
    ], [[33691, 'wms_u11_race'], [33692, 'wms_u11c_race_v2']], true)) {
    exit(4);
}
config(['wms.picking_laboratory' => true, 'wms.picking_waves_laboratory' => true, 'wms.picking_replenishment_laboratory' => true]);
[$actorId, $command, $encoded] = array_slice($argv, 1);
$actor = User::query()->findOrFail($actorId);
$data = json_decode(base64_decode($encoded, true), true, flags: JSON_THROW_ON_ERROR);
try {
    if ($command === 'wave') {
        echo app(PickingWaves::class)->create($actor, $data)->id;
    } elseif ($command === 'authorization') {
        echo app(PalletPreparationAuthorization::class)->authorize($actor, MerchandiseRequest::query()->findOrFail($data['order']),
            $data['line'], $data['warehouse'], [$data['code']], 'Palé entero pactado', $data['key'])['authorized_units'];
    } elseif ($command === 'crossdock') {
        config(['wms.order_process_laboratory' => true]);
        echo app(CrossDocking::class)->link($actor, $data['order'], $data['line'], $data['movement'], 75, $data['key']);
    } else {
        $rule = PickingReplenishmentRule::query()->findOrFail($data['rule']);
        echo app(PickingReplenishments::class)->plan($actor, $rule, $data['key'])->id;
    }
} catch (ValidationException $error) {
    echo match ([$command, $error->getMessage()]) {
        ['wave', 'El carro aún tiene una oleada abierta en esta nave.'] => 'carro-ocupado',
        ['authorization', 'La partida no tiene suficientes unidades elegibles y libres.'],
        ['authorization', 'La matrícula debe estar libre y reservarse con todo su contenido.'] => 'existencia-reservada',
        ['crossdock', 'La cantidad supera el saldo del pedido o de la entrada, o fracciona un palé completo.'] => 'entrada-reservada',
        default => throw $error,
    };
}
