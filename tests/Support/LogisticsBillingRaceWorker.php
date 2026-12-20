<?php

use App\Models\Client;
use App\Models\User;
use App\Services\DailyOperations\LogisticsBilling;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1'
    || ! in_array(getenv('DB_DATABASE').':'.getenv('DB_PORT'), ['wms_billing_h2_race:33694', 'wms_economy_h2:33728'], true)
    || getenv('DB_URL') || getenv('DB_SOCKET') || file_exists($root.'/.env') || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige el MySQL ficticio de U09.');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[, $client, $user, $service, $key] = $argv;
$actor = User::query()->findOrFail($user);
$customer = Client::query()->findOrFail($client);
$billing = app(LogisticsBilling::class);
$billing->refresh($customer, '2026-11-01', $actor);
$billing->addExtra($customer, DB::table('billing_services')->find($service), [
    'performed_on' => '2026-11-01', 'operation_key' => $key, 'quantity' => '1,5',
    'reference' => 'PARTE-CARRERA', 'evidence' => 'Ensayo concurrente',
], $actor);
echo 'reconciled';
