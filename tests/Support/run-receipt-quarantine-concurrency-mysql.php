<?php

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\MerchandiseRequest;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2);
$lab = [getenv('DB_PORT'), getenv('DB_DATABASE')];
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || ! in_array($lab, [['33553', 'wms_u053_h4'], ['33563', 'wms_quarantine_h4'], ['33656', 'wms_u054_admin_race_h3']], true)
    || getenv('DB_URL') || getenv('DB_SOCKET') || file_exists($root.'/.env')) {
    throw new RuntimeException('Este ensayo exige el contenedor ficticio de U05.3.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new RuntimeException('El checkout de prueba debe estar sin configuración compilada.');
}
$app->make(Kernel::class)->bootstrap();

function reserve(int $orderId, int $lineId, int $batchId, int $actorId): void
{
    app(StockReservations::class)->revise(
        MerchandiseRequest::findOrFail($orderId), $lineId, $batchId, 5, (string) Str::uuid(), User::findOrFail($actorId),
    );
}

function mustRejectReservation(ValidationException $exception): void
{
    if (! str_contains($exception->errors()['reservation'][0] ?? '', 'unidades elegibles y libres')) {
        throw $exception;
    }

    echo 'reserva sin capacidad'.PHP_EOL;
}

$mode = $argv[1] ?? null;
if ($mode === 'release') {
    [, , $receiptId, $caseId, $actorId, $key] = $argv;
    try {
        app(ReceiptQuarantine::class)->release(
            User::findOrFail($actorId), GoodsReceipt::findOrFail($receiptId), ReceiptQuarantineCase::findOrFail($caseId), 'Revisión ficticia', $key,
        );
        echo 'liberación recuperada'.PHP_EOL;
    } catch (ValidationException $exception) {
        if (! str_contains($exception->errors()['reason'][0] ?? '', 'zona acreditada de cuarentena')) {
            throw $exception;
        }
        echo 'liberación rechazada por cuarentena'.PHP_EOL;
    }
    exit;
}

if ($mode === 'reserve') {
    [, , $orderId, $lineId, $batchId, $actorId] = $argv;
    try {
        reserve((int) $orderId, (int) $lineId, (int) $batchId, (int) $actorId);
        echo 'reserva concedida'.PHP_EOL;
    } catch (ValidationException $exception) {
        mustRejectReservation($exception);
    }
    exit;
}

(new RoleSeeder)->run();
Storage::fake('local');
$client = Client::factory()->create(['stock_reservations_enabled_at' => now()]);
$item = Item::factory()->for($client)->create(['units_per_pallet' => 100]);
$warehouse = Warehouse::factory()->for($client)->create();
$location = Location::factory()->for($warehouse)->create();
$admin = User::factory()->create(['role_id' => Role::query()->where('slug', Role::SUPERADMIN)->valueOrFail('id')]);
$receipt = GoodsReceipt::factory()->for($client)->create();
$line = GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->create([
    'sku' => $item->sku, 'quantity_units' => 5, 'units_per_pallet' => 100, 'pallet_count' => 0, 'pico_units' => 5,
    'lot' => 'CUARENTENA-CONCURRENCIA',
]);
$case = app(ReceiptQuarantine::class)->record(
    $admin, $receipt, $line, 5, 'Caja rota',
    UploadedFile::fake()->createWithContent('prueba.pdf', "%PDF-1.4\n% Evidencia ficticia\n"), (string) Str::uuid(),
);
$receipt = app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
$case->refresh();
$batch = StockPallet::query()->findOrFail($case->stock_pallet_id);
$command = [PHP_BINARY, __FILE__];
$key = (string) Str::uuid();
$retry = new Process([...$command, 'release', (string) $receipt->id, (string) $case->id, (string) $admin->id, $key], $root, timeout: 25);

if ($mode === 'segregated') {
    $profile = LocationCapacitySetting::query()->create([
        'location_id' => $location->id,
        'version' => 1,
        'facts' => ['use' => ['status' => 'accredited', 'value' => 'available']],
    ]);
    DB::transaction(function () use ($profile, $location, $retry): void {
        app(LocationCapacityLock::class)->acquire([$location->id], $location->warehouse_id);
        $profile->update(['version' => 2, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']]]);
        $retry->start();
        $deadline = microtime(true) + 15;
        do {
            foreach (collect(DB::select('SHOW FULL PROCESSLIST'))->pluck('Info')->filter() as $sql) {
                if (str_contains($sql, 'from `locations`') && str_contains($sql, 'for update')) {
                    echo 'Liberación esperando el bloqueo de la ubicación'.PHP_EOL;

                    return;
                }
            }
            usleep(50_000);
        } while ($retry->isRunning() && microtime(true) < $deadline);

        throw new RuntimeException('No se observó la espera sobre la ubicación: '.$retry->getErrorOutput());
    });
    $retry->wait();
    $batch->refresh();
    if (! $retry->isSuccessful() || trim($retry->getOutput()) !== 'liberación rechazada por cuarentena'
        || $case->fresh()->status !== ReceiptQuarantineCase::HELD || $batch->blocked_reason !== $case->batchMarker()
        || (int) $batch->quantity_units !== 5 || (int) $batch->location_id !== $location->id
        || InventoryMovement::query()->where('client_id', $client->id)->pluck('movement_type')->all() !== [InventoryMovement::RECEIPT]
        || AuditLog::query()->where('client_id', $client->id)->where('event', 'receipt_quarantine_released')->exists()) {
        throw new RuntimeException('La relectura no conservó la retención, la ocupación o el historial: '.$retry->getErrorOutput());
    }
    echo 'Acreditación concurrente aplicada y liberación rechazada sin alterar stock ni auditoría'.PHP_EOL;
    exit;
}

$orders = MerchandiseRequest::factory()->for($client)->count(2)->create();
$reservations = [];
foreach ($orders as $order) {
    $orderLine = $order->lines()->create([
        'item_id' => $item->id, 'lot' => $batch->lot, 'units_per_pallet' => 100, 'requested_pallets' => 0, 'requested_units' => 5,
    ]);
    try {
        reserve($order->id, $orderLine->id, $batch->id, $admin->id);
        throw new RuntimeException('Se reservó stock en cuarentena.');
    } catch (ValidationException $exception) {
        mustRejectReservation($exception);
    }
    $reservations[] = new Process([
        ...$command, 'reserve', (string) $order->id, (string) $orderLine->id, (string) $batch->id, (string) $admin->id,
    ], $root, timeout: 25);
}

$workers = [$retry, ...$reservations];
DB::transaction(function () use ($admin, $receipt, $case, $key, $workers): void {
    app(ReceiptQuarantine::class)->release($admin, $receipt, $case, 'Revisión ficticia', $key);
    foreach ($workers as $worker) {
        $worker->start();
    }
    $deadline = microtime(true) + 10;
    do {
        $statements = collect(DB::select('SHOW FULL PROCESSLIST'))->pluck('Info')->filter();
        $waitingToRelease = $statements->filter(fn ($sql) => str_contains($sql, 'from `goods_receipts`') && str_contains($sql, 'for update'))->count();
        $waitingToReserve = $statements->filter(fn ($sql) => str_contains($sql, 'from `stock_pallets`') && str_contains($sql, 'for update'))->count();
        if ($waitingToRelease === 1 && $waitingToReserve === 2) {
            echo 'Tres conexiones esperando los bloqueos de albarán y stock'.PHP_EOL;

            return;
        }
        usleep(50_000);
    } while (microtime(true) < $deadline);

    throw new RuntimeException('No se observaron las tres conexiones concurrentes.');
});

foreach ($workers as $worker) {
    $worker->wait();
    if (! $worker->isSuccessful()) {
        throw new RuntimeException($worker->getErrorOutput());
    }
}
$results = array_map(fn (Process $worker) => trim($worker->getOutput()), $reservations);
sort($results);
$movements = InventoryMovement::query()->where('client_id', $client->id)->orderBy('id')->get();
if ($results !== ['reserva concedida', 'reserva sin capacidad'] || trim($retry->getOutput()) !== 'liberación recuperada'
    || $movements->pluck('movement_type')->all() !== [InventoryMovement::RECEIPT, InventoryMovement::UNBLOCK]
    || (int) $movements->sum('units_delta') !== 5 || (int) $batch->fresh()->quantity_units !== 5
    || (int) StockReservation::query()->where('stock_pallet_id', $batch->id)->sole()->remaining_units !== 5
    || AuditLog::query()->where('client_id', $client->id)->where('event', 'receipt_quarantine_released')->count() !== 1) {
    throw new RuntimeException('Saldo, auditoría o serialización de la liberación y reservas incorrectos.');
}
echo 'Una entrada, una liberación auditada, una reserva de cinco y saldo físico intacto'.PHP_EOL;
