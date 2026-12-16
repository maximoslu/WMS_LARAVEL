<?php

use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 2);
$driver = getenv('DB_CONNECTION');
$database = getenv('DB_DATABASE');
$safeDatabase = ($driver === 'sqlite' && $database === ':memory:')
    || ($driver === 'mysql' && in_array($database, ['wms_pilot_hilo1_test', 'wms_pilot_hilo1_verify'], true)
        && getenv('DB_HOST') === '127.0.0.1' && getenv('DB_PORT') === '33456'
        && getenv('DB_USERNAME') === 'wms_lab');

if (getenv('APP_ENV') !== 'testing' || ! $safeDatabase || getenv('DB_URL') || getenv('DB_SOCKET')
    || getenv('APP_CONFIG_CACHE') !== false || file_exists($root.'/.env') || file_exists($root.'/.env.pilot-isolated') || file_exists($root.'/.env.pilot-isolated.testing')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige exclusivamente el laboratorio desechable del perÃ­metro piloto.');
}

require_once $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.pilot-isolated');
$app->make(Kernel::class)->bootstrap();

$connection = $app['config']->get("database.connections.$driver");
if ($app['config']->get('database.default') !== $driver || $connection['database'] !== $database
    || ! empty($connection['url']) || ($driver === 'mysql' && ($connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 33456))) {
    throw new RuntimeException('La configuración resuelta no corresponde al laboratorio.');
}

return $app;
