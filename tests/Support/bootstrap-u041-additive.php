<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

// Bootstrap PHPUnit on already migrated disposable databases. RefreshDatabase
// will use transactions and the same SQLite PDO throughout the suite.
$root = dirname(__DIR__, 2);
require_once $root.'/vendor/autoload.php';
$driver = getenv('DB_CONNECTION');
$database = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_URL') || getenv('DB_SOCKET') || ! (
    ($driver === 'sqlite' && $database === ':memory:')
    || ($driver === 'mysql' && getenv('DB_HOST') === '127.0.0.1' && (
        (getenv('DB_PORT') === '33324' && in_array($database, ['wms_u041_test', 'wms_u041_clean'], true))
        || (getenv('DB_PORT') === '33325' && in_array($database, ['wms_u042_test', 'wms_u042_clean'], true))
        || (getenv('DB_PORT') === '33326' && in_array($database, ['wms_u043_h1', 'wms_u043_h1_clean'], true))
        || (getenv('DB_PORT') === '33327' && $database === 'wms_u045_h1')
        || (getenv('DB_PORT') === '33328' && in_array($database, ['wms_u051_h1', 'wms_u051_h1_regression'], true))
        || (getenv('DB_PORT') === '33452' && in_array($database, ['wms_u052_h2', 'wms_u052_h2_race'], true))
        || (getenv('DB_PORT') === '33455' && in_array($database, ['wms_u055_h2', 'wms_u055_h2_focus', 'wms_u055_h2_race'], true))
        || (getenv('DB_PORT') === '33553' && in_array($database, ['wms_u053_h4', 'wms_u053_h4_final'], true))
        || (getenv('DB_PORT') === '33563' && $database === 'wms_quarantine_h4')
        || (getenv('DB_PORT') === '33678' && $database === 'wms_joint_tests_h3')
        || (getenv('DB_PORT') === '33688' && in_array($database, ['wms_joint2_tests', 'wms_joint2_pick'], true))
        || (getenv('DB_PORT') === '33708' && in_array($database, ['wms_joint3_tests', 'wms_joint3_focus'], true))
        || (getenv('DB_PORT') === '33709' && in_array($database, ['wms_joint4_tests', 'wms_joint4_focus'], true))
        || (getenv('DB_PORT') === '33710' && in_array($database, ['wms_joint5_tests', 'wms_joint5_focus'], true))
        || (getenv('DB_PORT') === '33655' && in_array($database, ['wms_u05i_h2', 'wms_u05i_h2_race', 'wms_u05i_h2_additive'], true))
    ))
)) {
    throw new RuntimeException('Este bootstrap exige una base desechable de U04 y sin DB_URL.');
}

$app = require $root.'/bootstrap/app.php';
if ($app->configurationIsCached() || file_exists($root.'/.env')) {
    throw new RuntimeException('Este bootstrap exige un checkout de pruebas sin .env ni configuración compilada.');
}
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
