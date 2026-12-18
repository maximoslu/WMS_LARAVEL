<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class StockReconciliationConnectionTest extends TestCase
{
    #[DataProvider('rejectedConnections')]
    public function test_capture_rejects_connections_outside_the_synthetic_scope(array $overrides, string $error): void
    {
        $destination = sys_get_temp_dir().DIRECTORY_SEPARATOR.'om008-'.bin2hex(random_bytes(8)).'.ndjson';
        $process = new Process([PHP_BINARY, dirname(__DIR__).'/Support/reconcile-stock.php', 'capture', $destination], env: $overrides + [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'wms_om008_hilo4',
            'DB_HOST' => 'localhost',
            'DB_PORT' => '3306',
            'DB_SOCKET' => '/om008-seed/mysql.sock',
            'DB_USERNAME' => 'om008-laboratory',
            'DB_PASSWORD' => false,
            'DB_URL' => false,
            'DATABASE_URL' => false,
        ]);

        $this->assertSame(1, $process->run());
        $this->assertStringContainsString($error, $process->getErrorOutput());
        $this->assertSame('', $process->getOutput());
        $this->assertFileDoesNotExist($destination);
    }

    public static function rejectedConnections(): array
    {
        $scope = 'El alcance debe ser una base OM-008 sintética';
        $environment = 'Configura el entorno sintético sin URL de conexión';

        return [
            'environment' => [['APP_ENV' => 'production'], $environment],
            'URL override' => [['DB_URL' => 'mysql://localhost/wms_om008_hilo4'], $environment],
            'schema' => [['DB_DATABASE' => 'wms_om008_other'], $scope],
            'host' => [['DB_HOST' => 'remote.invalid'], $scope],
            'unset host' => [['DB_HOST' => false], $scope],
            'socket outside lab' => [['DB_SOCKET' => '/var/run/mysqld/mysqld.sock'], $scope],
            'socket variant' => [['DB_SOCKET' => '/om008-seed//mysql.sock'], $scope],
            'socket without mysql' => [['DB_CONNECTION' => 'sqlite'], $scope],
            'loopback invalid port' => [['DB_SOCKET' => '', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '65536'], $scope],
            'loopback requires numeric local host' => [['DB_SOCKET' => ''], $scope],
        ];
    }
}
