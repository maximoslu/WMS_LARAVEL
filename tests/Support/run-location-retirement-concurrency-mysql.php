<?php

use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Locations\LocationRetirement;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2);
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33484'
    || getenv('DB_DATABASE') !== 'wms_om0202_inc004' || getenv('DB_USERNAME') !== 'wms_inc004'
    || getenv('DB_URL') || getenv('DATABASE_URL') || getenv('DB_SOCKET')
    || file_exists($root.'/.env') || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige el MySQL aislado de INC-004.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (($argv[1] ?? null) === 'insert') {
    try {
        StockPallet::factory()->create(['location_id' => (int) $argv[2], 'item_id' => (int) $argv[3], 'client_id' => (int) $argv[4]]);
    } catch (QueryException $exception) {
        if (str_contains($exception->getMessage(), 'WMS_LOCATION_RETIRED')) {
            echo 'ubicación retirada: escritura rechazada'.PHP_EOL;
            exit(0);
        }
        throw $exception;
    }

    throw new RuntimeException('Una partida concurrente entró en la ubicación retirada.');
}

function assertRetirementRace(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

app(RoleSeeder::class)->run();
$rootUser = User::factory()->create(['role_id' => Role::query()->where('slug', Role::SUPERADMIN)->value('id'), 'client_id' => null]);
$client = Client::factory()->create();
$warehouse = Warehouse::factory()->for($client)->create();
$location = Location::factory()->for($warehouse)->create();
$item = Item::factory()->for($client)->create();
$batch = StockPallet::factory()->for($item)->for($location)->create(['client_id' => $client->id, 'quantity_units' => 80]);
$worker = new Process([PHP_BINARY, __FILE__, 'insert', (string) $location->id, (string) $item->id, (string) $client->id], $root, timeout: 25);

try {
    DB::transaction(function () use ($rootUser, $warehouse, $location, $worker): void {
        Warehouse::query()->lockForUpdate()->findOrFail($warehouse->id);
        $selection = Location::query()->whereKey($location->id)->lockForUpdate()->get();
        $worker->start();
        $deadline = microtime(true) + 10;
        do {
            $wait = DB::selectOne(<<<'SQL'
                SELECT EXISTS (
                    SELECT 1
                    FROM performance_schema.data_lock_waits AS waits
                    JOIN performance_schema.threads AS holder ON holder.THREAD_ID = waits.BLOCKING_THREAD_ID
                    JOIN performance_schema.data_locks AS requested ON requested.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID
                    WHERE holder.PROCESSLIST_ID = CONNECTION_ID()
                      AND requested.OBJECT_SCHEMA = DATABASE()
                      AND requested.OBJECT_NAME = 'locations'
                ) AS waiting
                SQL);
            if ((int) $wait->waiting === 1) {
                app(LocationRetirement::class)->retire($rootUser, $selection, true);

                return;
            }
            usleep(25000);
        } while (microtime(true) < $deadline && $worker->isRunning());
        throw new RuntimeException('No se observó la espera sobre la ubicación: '.$worker->getErrorOutput());
    });

    assertRetirementRace($worker->wait() === 0, $worker->getErrorOutput());
    assertRetirementRace(str_contains($worker->getOutput(), 'escritura rechazada'), 'Falta el rechazo concurrente.');
    DB::transaction(function () use ($rootUser, $warehouse, $location): void {
        Warehouse::query()->lockForUpdate()->findOrFail($warehouse->id);
        $selection = Location::query()->whereKey($location->id)->lockForUpdate()->get();
        assertRetirementRace(app(LocationRetirement::class)->retire($rootUser, $selection, true)['locations'] === 0, 'El reintento retiró otra vez.');
    });
    $fresh = $batch->fresh();
    $ledger = InventoryMovement::query()->where('stock_pallet_id', $batch->id)->sole();
    assertRetirementRace($fresh->unlocated_warehouse_id === $warehouse->id && $fresh->location_id === null
        && $fresh->quantity_units === 80 && (int) $ledger->units_delta === 0
        && $ledger->from_location_id === $location->id && $ledger->to_warehouse_id === $warehouse->id,
        'El saldo, la nave o el movimiento no concilian.');
    echo "Espera InnoDB observada; escritura concurrente rechazada; reintento sin efecto; 80 unidades y delta 0.\n";
} finally {
    if ($worker->isRunning()) {
        $worker->stop();
    }
}
