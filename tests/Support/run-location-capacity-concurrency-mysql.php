<?php

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\StockPallet;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationEligibility;
use App\Services\Locations\Eligibility\LocationMeasures;
use App\Services\Locations\Eligibility\RecordedLocationStock;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

if (getenv('DB_CONNECTION') !== 'mysql') {
    throw new RuntimeException('Este ensayo necesita MySQL con bloqueos de fila.');
}

require __DIR__.'/u054-synthetic-app.php';
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

$service = new LocationEligibility;
$stock = new RecordedLocationStock;
$load = new LocationMeasures(['product_units' => 1]);
$profile = app(LocationAccreditation::class)->reader(static fn (Location $location, bool $currentRead): LocationMeasures => new LocationMeasures(
    ['product_units' => $stock->positiveProductUnits($location, $currentRead)],
));

if (($argv[1] ?? null) === 'contender') {
    [, , $clientId, $warehouseId, $locationId] = $argv;
    DB::transaction(function () use ($service, $load, $profile, $clientId, $warehouseId, $locationId): void {
        // This read starts the REPEATABLE READ snapshot while the other write is still uncommitted.
        $proposal = $service->proposals((int) $clientId, (int) $warehouseId, [(int) $locationId], ['rack'], 'F1', $load, $profile);
        $decision = $service->revalidate((int) $clientId, (int) $warehouseId, (int) $locationId, ['rack'], 'F1', $load, $profile);
        echo $proposal[$locationId]['reason'].' -> '.$decision['reason'].PHP_EOL;
    });

    exit;
}

$server = DB::selectOne('SELECT @@transaction_isolation AS isolation_level, @@performance_schema AS monitor');
if ($server->isolation_level !== 'REPEATABLE-READ' || (int) $server->monitor !== 1) {
    throw new RuntimeException('La carrera exige REPEATABLE READ y performance_schema.');
}

$client = Client::factory()->create();
$warehouse = Warehouse::factory()->for($client)->create();
$location = Location::factory()->for($warehouse)->create();
$item = Item::factory()->for($client)->create();
$verified = static fn (mixed $value): array => ['status' => 'accredited', 'value' => $value];
LocationCapacitySetting::query()->create([
    'location_id' => $location->id,
    'version' => 1,
    'facts' => [
        'type' => $verified('rack'), 'use' => $verified('available'), 'families' => $verified(['F1']),
        'product_units' => $verified(1), 'logistic_units' => ['status' => 'not_applicable'],
        'weight_g' => ['status' => 'not_applicable'], 'volume_cm3' => ['status' => 'not_applicable'],
        'dimensions' => ['status' => 'not_applicable'],
    ],
]);

$worker = new Process([
    PHP_BINARY, __FILE__, 'contender', (string) $client->id, (string) $warehouse->id, (string) $location->id,
], dirname(__DIR__, 2), timeout: 20);

try {
    DB::transaction(function () use ($client, $warehouse, $location, $item, $service, $load, $profile, $worker): void {
        $proposal = $service->proposals($client->id, $warehouse->id, [$location->id], ['rack'], 'F1', $load, $profile);
        if ($proposal[$location->id]['reason'] !== 'within_limits'
            || $service->revalidate($client->id, $warehouse->id, $location->id, ['rack'], 'F1', $load, $profile)['reason'] !== 'within_limits') {
            throw new RuntimeException('El primer candidato no encontró el hueco disponible.');
        }

        StockPallet::factory()->for($item)->for($location)->create(['quantity_units' => 1]);
        $worker->start();
        $deadline = microtime(true) + 10;
        do {
            $waiting = DB::selectOne(<<<'SQL'
                SELECT EXISTS (
                    SELECT 1
                    FROM performance_schema.data_lock_waits AS waits
                    JOIN performance_schema.threads AS holder ON holder.THREAD_ID = waits.BLOCKING_THREAD_ID
                    JOIN performance_schema.data_locks AS requested
                        ON requested.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID
                    WHERE holder.PROCESSLIST_ID = CONNECTION_ID()
                        AND requested.OBJECT_SCHEMA = DATABASE()
                        AND requested.OBJECT_NAME = 'locations'
                        AND requested.LOCK_TYPE = 'RECORD'
                ) AS waiting
                SQL);
            if ((int) $waiting->waiting === 1) {
                return;
            }

            usleep(25000);
        } while (microtime(true) < $deadline && $worker->isRunning());

        throw new RuntimeException('No se observó al segundo proceso esperando la fila de ubicación. '.$worker->getErrorOutput());
    });

    $worker->wait();
    if (! $worker->isSuccessful() || trim($worker->getOutput()) !== 'within_limits -> insufficient_capacity'
        || $location->stockPallets()->count() !== 1 || $stock->positiveProductUnits($location, false) !== 1) {
        throw new RuntimeException('La carrera no conservó la capacidad: '.$worker->getOutput().$worker->getErrorOutput());
    }

    echo "U05.4 MySQL: dos propuestas elegibles; bloqueo de fila observado; segunda revalidación rechazada; una unidad contabilizada.\n";
} finally {
    $worker->stop();
}
