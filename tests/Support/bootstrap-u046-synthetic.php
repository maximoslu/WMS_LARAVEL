<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

$driver = getenv('DB_CONNECTION');
$database = getenv('DB_DATABASE');
$safeDatabase = ($driver === 'sqlite' && $database === ':memory:')
    || ($driver === 'mysql' && in_array($database, ['wms_u046_synthetic', 'wms_u046_acceptance'], true)
        && getenv('DB_HOST') === '127.0.0.1' && getenv('DB_PORT') === '33446'
        && getenv('DB_USERNAME') === 'root' && ! getenv('DB_PASSWORD'));

$root = dirname(__DIR__, 2);
if (getenv('APP_ENV') !== 'testing' || ! $safeDatabase || getenv('DB_URL') || getenv('DB_SOCKET')
    || getenv('APP_CONFIG_CACHE') !== false || getenv('APP_ROUTES_CACHE') !== false || file_exists($root.'/.env') || file_exists($root.'/.env.u046-isolated') || file_exists($root.'/.env.u046-isolated.testing')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este bootstrap exige exclusivamente el laboratorio desechable de U04.6.');
}

require_once $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.u046-isolated');
$kernel = $app->make(Kernel::class);
try {
    if ($kernel->call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException($kernel->output());
    }
} finally {
    restore_error_handler();
    restore_exception_handler();
}

if ($driver === 'sqlite') {
    RefreshDatabaseState::$inMemoryConnections[$driver] = $app['db']->connection()->getPdo();
}
RefreshDatabaseState::$migrated = true;
