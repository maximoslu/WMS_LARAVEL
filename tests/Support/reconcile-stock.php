<?php

require __DIR__.'/StockReconciliationCoverage.php';
require __DIR__.'/StockReconciliation.php';

use Tests\Support\StockReconciliation;

function reconciliationConnection(): PDO
{
    if (getenv('APP_ENV') !== 'testing' || getenv('DB_URL') || getenv('DATABASE_URL')) {
        throw new RuntimeException('Configura el entorno sintético sin URL de conexión.');
    }

    $driver = getenv('DB_CONNECTION');
    $database = (string) getenv('DB_DATABASE');
    $socket = (string) getenv('DB_SOCKET');
    if ($driver === 'sqlite' && $socket === '' && is_file($database)
        && preg_match('/^wms_om008_[a-z0-9_]+\.sqlite$/D', basename($database))) {
        return new PDO('sqlite:'.$database, options: [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
    }

    $host = getenv('DB_HOST');
    $port = filter_var(getenv('DB_PORT'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $mysqlTransport = null;
    if ($driver === 'mysql' && $socket === '' && $host === '127.0.0.1' && $port !== false
        && preg_match('/^wms_om008_[a-z0-9_]+$/D', $database)) {
        $mysqlTransport = "host=127.0.0.1;port=$port";
    } elseif ($driver === 'mysql' && $database === 'wms_om008_hilo4'
        && in_array($host, ['localhost', '127.0.0.1'], true)
        && in_array($socket, ['/om008-seed/mysql.sock', '/om002-socket/mysql.sock'], true)) {
        $mysqlTransport = "unix_socket=$socket";
    }

    $user = (string) getenv('DB_USERNAME');
    if ($mysqlTransport !== null && $user !== '') {
        return new PDO("mysql:$mysqlTransport;dbname=$database;charset=utf8mb4", $user, (string) getenv('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    throw new RuntimeException('El alcance debe ser una base OM-008 sintética, con MySQL en loopback, un socket acordado de Hilo 4 o un archivo SQLite ya creado.');
}

function reconciliationOutput(string $path)
{
    // Use exclusive creation and require the operator's private directory, including on Windows.
    $mask = umask(0077);
    try {
        $stream = @fopen($path, 'xb');
        if ($stream === false) {
            throw new RuntimeException('No se puede crear el destino privado o ya existe.');
        }

        return $stream;
    } finally {
        umask($mask);
    }
}

$created = null;
$output = null;
try {
    if (($argv[1] ?? null) === 'capture' && ($argc === 3 || $argc === 4)) {
        $pdo = reconciliationConnection();
        $output = reconciliationOutput($argv[2]);
        $created = $argv[2];
        StockReconciliation::capture($pdo, $argv[3] ?? 'classic', $output);
        fclose($output);
        fwrite(STDOUT, "Captura terminada.\n");
        exit(0);
    }

    if (($argv[1] ?? null) === 'compare' && ($argc === 4 || $argc === 5)) {
        $before = @fopen($argv[2], 'rb');
        $after = @fopen($argv[3], 'rb');
        if ($before === false || $after === false) {
            throw new RuntimeException('No se pueden abrir las capturas.');
        }
        if ($argc === 5) {
            $output = reconciliationOutput($argv[4]);
            $created = $argv[4];
        }
        $differences = StockReconciliation::compare($before, $after, $output);
        if ($output !== null) {
            fclose($output);
        }
        fwrite(STDOUT, json_encode((object) $differences, JSON_THROW_ON_ERROR)."\n");
        exit($differences === [] ? 0 : 2);
    }

    throw new RuntimeException('Uso: capture <destino> [classic|expanded] o compare <antes> <después> [diferencias].');
} catch (Throwable $exception) {
    if (is_resource($output)) {
        fclose($output);
    }
    if ($created !== null) {
        @unlink($created);
    }
    // Driver and parser diagnostics can include private connection or snapshot details.
    $message = get_class($exception) === RuntimeException::class ? $exception->getMessage() : 'Lectura o formato de conciliación fallidos.';
    fwrite(STDERR, "$message\n");
    exit(1);
}
