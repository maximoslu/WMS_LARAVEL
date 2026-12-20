<?php

use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 2);
$driver = getenv('DB_CONNECTION');
$database = getenv('DB_DATABASE');
$safeDatabase = ($driver === 'sqlite' && $database === ':memory:')
    || ($driver === 'mysql' && in_array($database, ['wms_u054_synthetic', 'wms_u054_consolidated', 'wms_u054_upgrade_legacy'], true)
        && getenv('DB_HOST') === '127.0.0.1' && getenv('DB_PORT') === '33454'
        && getenv('DB_USERNAME') === 'root' && ! getenv('DB_PASSWORD'));

if (getenv('APP_ENV') !== 'testing' || ! $safeDatabase || getenv('DB_URL') || getenv('DB_SOCKET')
    || getenv('APP_CONFIG_CACHE') !== false || getenv('APP_ROUTES_CACHE') !== false
    || file_exists($root.'/.env') || file_exists($root.'/.env.u054-isolated') || file_exists($root.'/.env.u054-isolated.testing')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige exclusivamente el laboratorio desechable de U05.4.');
}

require_once $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.u054-isolated');
$app->make(Kernel::class)->bootstrap();

return $app;
