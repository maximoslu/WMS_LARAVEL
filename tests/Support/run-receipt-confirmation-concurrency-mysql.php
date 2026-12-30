<?php

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2);
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33505'
    || getenv('DB_DATABASE') !== 'wms_om0202_inc005' || getenv('DB_USERNAME') !== 'wms_inc005'
    || getenv('DB_URL') || getenv('DB_SOCKET') || getenv('APP_CONFIG_CACHE') || is_file($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige el MySQL privado de INC-005.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.inc005-race');
$app->make(Kernel::class)->bootstrap();
$service = app(GoodsReceiptConfirmationService::class);

if (($argv[1] ?? null) === 'confirm') {
    $receipt = GoodsReceipt::query()->findOrFail((int) $argv[2]);
    if ($receipt->status !== GoodsReceipt::STATUS_DRAFT) {
        throw new RuntimeException('El segundo proceso debe leer el borrador anterior al commit.');
    }
    echo "borrador\n";
    fflush(STDOUT);
    try {
        $service->confirm($receipt, $receipt->creator);
    } catch (ValidationException $exception) {
        if (str_contains($exception->errors()['goods_receipt'][0] ?? '', 'ya esta confirmada')) {
            echo "confirmación repetida rechazada\n";
            exit;
        }
        throw $exception;
    }

    throw new RuntimeException('La segunda confirmación no debe contabilizar existencias.');
}

$database = DB::selectOne('SELECT DATABASE() AS name, @@port AS port, @@transaction_isolation AS isolation_level, @@performance_schema AS monitor');
if ($database->name !== 'wms_om0202_inc005' || (int) $database->port !== 33505
    || $database->isolation_level !== 'REPEATABLE-READ' || (int) $database->monitor !== 1) {
    throw new RuntimeException('El servidor no corresponde al ensayo InnoDB.');
}

$client = Client::factory()->create();
$actor = User::factory()->create();
$warehouse = Warehouse::factory()->for($client)->create();
$location = Location::factory()->for($warehouse)->create(['code' => 'INC005-SLOT']);
$item = Item::factory()->for($client)->create(['units_per_pallet' => 10]);
$receipt = GoodsReceipt::factory()->for($client)->create([
    'created_by' => $actor->id, 'notify_on_confirmation' => false, 'supplier_id' => null,
]);
GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
    'quantity_units' => 20, 'units_per_pallet' => 10, 'pallet_count' => 2, 'physical_pallet_count' => 2, 'pico_units' => null,
]);
$worker = new Process([PHP_BINARY, __FILE__, 'confirm', (string) $receipt->id], $root, timeout: 25);

try {
    DB::transaction(function () use ($service, $receipt, $actor, $worker): void {
        $service->confirm($receipt, $actor);
        $worker->start();
        $deadline = microtime(true) + 15;
        do {
            $waiting = DB::selectOne(<<<'SQL'
                SELECT EXISTS (
                    SELECT 1
                    FROM performance_schema.data_lock_waits AS waits
                    JOIN performance_schema.threads AS holder ON holder.THREAD_ID = waits.BLOCKING_THREAD_ID
                    JOIN performance_schema.data_locks AS requested ON requested.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID
                    WHERE holder.PROCESSLIST_ID = CONNECTION_ID() AND requested.OBJECT_SCHEMA = DATABASE()
                        AND requested.OBJECT_NAME = 'goods_receipts' AND requested.LOCK_TYPE = 'RECORD'
                ) AS waiting
                SQL);
            if ((int) $waiting->waiting === 1 && str_contains($worker->getOutput(), 'borrador')) {
                return;
            }
            usleep(25000);
        } while (microtime(true) < $deadline && $worker->isRunning());

        throw new RuntimeException('No se observó la espera sobre el borrador. '.$worker->getErrorOutput());
    });
    $worker->wait();
    if (! $worker->isSuccessful() || ! str_contains($worker->getOutput(), 'confirmación repetida rechazada')) {
        throw new RuntimeException('El segundo proceso no recibió el rechazo de confirmación. '.$worker->getErrorOutput());
    }
    $batch = StockPallet::query()->where('goods_receipt_id', $receipt->id)->sole();
    $movement = InventoryMovement::query()->where('source_type', $receipt->getMorphClass())->where('source_id', $receipt->id)->sole();
    if ($receipt->fresh()->status !== GoodsReceipt::STATUS_CONFIRMED || $batch->quantity_units !== 20 || $movement->units_delta !== 20) {
        throw new RuntimeException('El saldo o la trazabilidad del borrador no cuadran.');
    }
    echo "INC-005 MySQL. Espera efectiva sobre goods_receipts, una confirmación, un movimiento y 20 unidades.\n";
} finally {
    if ($worker->isRunning()) {
        $worker->stop();
    }
}
