<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

// Bootstrap PHPUnit on already migrated disposable databases. RefreshDatabase
// will use transactions and the same SQLite PDO throughout the suite.
$root = dirname(__DIR__, 2);
require_once $root.'/vendor/autoload.php';
$driver = getenv('DB_CONNECTION');
$database = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_URL') || ! (
    ($driver === 'sqlite' && $database === ':memory:')
    || ($driver === 'mysql' && getenv('DB_HOST') === '127.0.0.1' && (
        (getenv('DB_PORT') === '33324' && in_array($database, ['wms_u041_test', 'wms_u041_clean'], true))
        || (getenv('DB_PORT') === '33325' && in_array($database, ['wms_u042_test', 'wms_u042_clean'], true))
        || (getenv('DB_PORT') === '33326' && in_array($database, ['wms_u043_h1', 'wms_u043_h1_clean'], true))
        || (getenv('DB_PORT') === '33327' && $database === 'wms_u045_h1')
        || (getenv('DB_PORT') === '33328' && in_array($database, ['wms_u051_h1', 'wms_u051_h1_regression'], true))
        || (getenv('DB_PORT') === '33452' && in_array($database, ['wms_u052_h2', 'wms_u052_h2_race'], true))
    ))
)) {
    throw new RuntimeException('Este bootstrap exige una base desechable de U04 y sin DB_URL.');
}

$app = require $root.'/bootstrap/app.php';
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
