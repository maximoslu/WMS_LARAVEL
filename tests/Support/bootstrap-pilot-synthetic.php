<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

$app = require __DIR__.'/pilot-synthetic-app.php';
$driver = getenv('DB_CONNECTION');

try {
    $kernel = $app->make(Kernel::class);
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
