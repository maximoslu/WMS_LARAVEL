<?php

use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Services\Integrations\IntegrationQueue;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (env('WMS_U10_CONCURRENCY_DB') !== '1' || ! app()->environment('testing')
    || DB::getDriverName() !== 'mysql' || ! str_ends_with(DB::getDatabaseName(), '_u10_race')) {
    exit(2);
}

[, $action, $connectionId, $item, $gate, $index] = $argv;
$queue = app(IntegrationQueue::class);
file_put_contents($gate.'-'.$index, 'ready');
$deadline = microtime(true) + 75;
while (! is_file($gate) && microtime(true) < $deadline) {
    usleep(10_000);
    clearstatcache();
}
if (! is_file($gate)) {
    exit(3);
}

if ($action === 'carrier') {
    echo $queue->work(1, (int) $connectionId);
    exit;
}

if ($action === 'work') {
    echo $queue->work(1);
    exit;
}

$connection = IntegrationConnection::query()->findOrFail((int) $connectionId);
$operation = $queue->enqueue($connection, IntegrationOperation::ORDER, 'race-key', 'race-order', [
    'service_level' => 'standard_24h',
    'lines' => [['item_id' => (int) $item, 'line_type' => 'unit', 'quantity' => 12]],
]);
echo $operation->id;
