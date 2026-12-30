<?php

namespace Tests;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        if ($this->usesMemoryDatabase() || getenv('WMS_QA_MOBILE_ADDITIVE') === '1') {
            $this->prepareAdditiveDatabase();
        }

        return parent::setUpTraits();
    }

    private function usesMemoryDatabase(): bool
    {
        return $this->app->environment('testing')
            && config('database.default') === 'sqlite'
            && config('database.connections.sqlite.database') === ':memory:';
    }

    private function prepareAdditiveDatabase(): void
    {
        if (! $this->usesMemoryDatabase() || filled(config('database.connections.sqlite.url'))) {
            throw new RuntimeException('La regresión aditiva solo admite SQLite en memoria con APP_ENV=testing.');
        }

        $this->app['events']->listen(CommandStarting::class, static function (CommandStarting $event): void {
            if (in_array($event->command, ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe'], true)) {
                throw new RuntimeException('La regresión móvil requiere migraciones aditivas.');
            }
        });

        if (! isset(class_uses_recursive(static::class)[RefreshDatabase::class]) || RefreshDatabaseState::$migrated) {
            return;
        }

        $kernel = $this->app->make(Kernel::class);
        $seedOptions = array_intersect_key($this->migrateFreshUsing(), array_flip(['--seed', '--seeder']));
        $status = $kernel->call('migrate', ['--force' => true] + $seedOptions);
        $kernel->setArtisan(null);

        if ($status !== 0) {
            throw new RuntimeException('No se pudo migrar la base de pruebas en memoria.');
        }

        RefreshDatabaseState::$inMemoryConnections['sqlite'] = $this->app['db']->connection('sqlite')->getPdo();
        RefreshDatabaseState::$migrated = true;
    }
}
