<?php

use App\Models\StockInventorySession;
use App\Models\User;
use App\Services\Stock\BlindStockCount;
use Illuminate\Contracts\Console\Kernel;
use Tests\Support\BlindInventoryFixture as Fixture;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33679
    || config('database.connections.mysql.database') !== 'wms_u07_inventory_test' || config('database.connections.mysql.url')) {
    throw new RuntimeException('Este ensayo exige el MySQL local aislado del Hilo 5.');
}

$actor = User::query()->findOrFail($argv[1]);
$session = StockInventorySession::query()->findOrFail($argv[2]);
$line = $session->countLines()->findOrFail($argv[3]);
echo app(BlindStockCount::class)->decide($actor, $session, $line, Fixture::approval());
