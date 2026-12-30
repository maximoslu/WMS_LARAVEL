<?php

use App\Models\Location;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Services\Stock\StockBatchRelocationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\Support\DesignerPalletFixture;

$root = dirname(__DIR__, 2);
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33485'
    || getenv('DB_DATABASE') !== 'wms_om0202_inc0041' || getenv('DB_USERNAME') !== 'wms_inc0041'
    || getenv('DB_URL') || getenv('DB_SOCKET') || getenv('APP_CONFIG_CACHE') || is_file($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige el MySQL aislado de INC-004.1.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.inc0041-race');
$app->make(Kernel::class)->bootstrap();

if (($argv[1] ?? null) === 'relocate') {
    $lane = Location::findOrFail((int) $argv[2]);
    $source = Location::findOrFail((int) $argv[3]);
    $batch = $source->stockPallets()->sole();
    $capacity = app(OperationalCapacity::class);
    DB::transaction(function () use ($lane, $batch, $capacity): void {
        $proposal = $capacity->recommend($lane->warehouse, $batch->item, $capacity->stockLoad($batch), $batch->location, [$lane->id])[0];
        if ($proposal['status'] !== 'eligible') {
            throw new RuntimeException('La reubicación debe ver la última plaza en la propuesta anterior al commit.');
        }

        // The parent holds the destination row until this exact point.
        echo "eligible\n";
        fflush(STDOUT);
        try {
            $locked = app(StockBatchRelocationService::class)->lockForRelocation($batch->id, $lane);
            $locked->update(['location_id' => $lane->id, 'location_text' => $lane->code]);
        } catch (ValidationException $exception) {
            if (str_contains($exception->errors()['destination_location_id'][0] ?? '', 'No quedan plazas suficientes')) {
                echo "blocked\n";

                return;
            }
            throw $exception;
        }
        throw new RuntimeException('La reubicación ha admitido un palé por encima del límite.');
    });

    exit;
}

$server = DB::selectOne('SELECT @@transaction_isolation AS isolation_level, @@performance_schema AS monitor');
if ($server->isolation_level !== 'REPEATABLE-READ' || (int) $server->monitor !== 1) {
    throw new RuntimeException('La carrera exige REPEATABLE READ y performance_schema.');
}

[$lane, $item, $actor] = DesignerPalletFixture::lane();
$source = Location::factory()->for($lane->warehouse)->create(['code' => 'ORIGEN']);
$receipts = app(GoodsReceiptConfirmationService::class);
$receipts->confirm(DesignerPalletFixture::receipt($lane, $item, 23), $actor);
$receipts->confirm(DesignerPalletFixture::receipt($source, $item, 1, lot: 'LOT-2'), $actor);
$last = DesignerPalletFixture::receipt($lane, $item, 1);
$worker = new Process([PHP_BINARY, __FILE__, 'relocate', (string) $lane->id, (string) $source->id], $root, timeout: 20);

try {
    DB::transaction(function () use ($receipts, $last, $actor, $worker): void {
        $receipts->confirm($last, $actor);
        $worker->start();
        $deadline = microtime(true) + 10;
        do {
            $waiting = DB::selectOne(<<<'SQL'
                SELECT EXISTS (
                    SELECT 1
                    FROM performance_schema.data_lock_waits AS waits
                    JOIN performance_schema.threads AS holder ON holder.THREAD_ID = waits.BLOCKING_THREAD_ID
                    JOIN performance_schema.data_locks AS requested ON requested.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID
                    WHERE holder.PROCESSLIST_ID = CONNECTION_ID() AND requested.OBJECT_SCHEMA = DATABASE()
                        AND requested.OBJECT_NAME = 'locations' AND requested.LOCK_TYPE = 'RECORD'
                ) AS waiting
                SQL);
            if ((int) $waiting->waiting === 1 && str_contains($worker->getOutput(), 'eligible')) {
                return;
            }
            usleep(25000);
        } while (microtime(true) < $deadline && $worker->isRunning());

        throw new RuntimeException('No se observó la espera sobre la fila de ubicación. '.$worker->getErrorOutput());
    });
    $worker->wait();
    $tallies = app(PalletCapacity::class)->read([$lane->id, $source->id]);
    if (! $worker->isSuccessful() || trim(str_replace("\r", '', $worker->getOutput())) !== "eligible\nblocked"
        || $tallies[$lane->id]['occupied'] !== 24 || $tallies[$source->id]['occupied'] !== 1
        || (int) $lane->stockPallets()->sum('quantity_units') !== 240) {
        throw new RuntimeException('La carrera no conservó la capacidad. '.$worker->getOutput().$worker->getErrorOutput());
    }

    echo "INC-004.1 MySQL. La entrada ocupó la última plaza, la reubicación concurrente esperó y fue rechazada. Quedan 24 en la calle y 1 en origen.\n";
} finally {
    $worker->stop();
}
