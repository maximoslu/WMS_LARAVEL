<?php

use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Stock\StockReservations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_DATABASE') !== 'wms_u035_test'
    || getenv('DB_PORT') !== '33320' || getenv('DB_URL')) {
    fwrite(STDERR, "Este ensayo exige el contenedor ficticio de U03.5.\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
});

if (($argv[1] ?? null) === 'worker') {
    [, , $orderId, $lineId, $batchId, $actorId, $operationKey, $hold] = $argv;
    try {
        echo 'ready'.PHP_EOL;
        DB::transaction(function () use ($orderId, $lineId, $batchId, $actorId, $operationKey, $hold): void {
            $entry = app(StockReservations::class)->revise(
                MerchandiseRequest::findOrFail($orderId), (int) $lineId, (int) $batchId,
                70, $operationKey, User::findOrFail($actorId),
            );
            echo 'reserved:'.$entry->id.PHP_EOL;
            flush();
            usleep((int) $hold);
        });
    } catch (ValidationException) {
        echo 'unavailable'.PHP_EOL;
    }

    exit;
}

foreach ([false, true] as $retry) {
    $client = Client::factory()->create();
    $client->forceFill(['stock_reservations_enabled_at' => now()])->save();
    $item = Item::factory()->for($client)->create();
    $batch = StockPallet::factory()->for($item)->create(['quantity_units' => 100, 'lot' => 'CONCURRENCY-TEST']);
    [$first, $second] = MerchandiseRequest::factory()->for($client)->count(2)->create()->all();
    $lineData = [
        'item_id' => $item->id, 'lot' => $batch->lot,
        'requested_pallets' => 1, 'units_per_pallet' => 100, 'requested_units' => 100,
    ];
    $firstLine = $first->lines()->create($lineData);
    $secondLine = $second->lines()->create($lineData);
    $key = (string) Str::uuid();
    $command = [PHP_BINARY, __FILE__, 'worker'];
    $producer = new Process([...$command, (string) $first->id, (string) $firstLine->id, (string) $batch->id, (string) $first->requested_by, $key, '1800000'], $root);
    $producer->start();
    if (! $producer->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'reserved:'))) {
        throw new RuntimeException('La primera sesión no obtuvo el bloqueo.');
    }

    $contender = new Process([
        ...$command, (string) ($retry ? $first->id : $second->id), (string) ($retry ? $firstLine->id : $secondLine->id),
        (string) $batch->id, (string) $first->requested_by, $retry ? $key : (string) Str::uuid(), '0',
    ], $root);
    $contender->mustRun();
    $producer->wait();
    $entry = StockReservation::query()->where('stock_pallet_id', $batch->id)->sole();
    if (! $producer->isSuccessful() || $entry->remaining_units !== 70 || $entry->events()->count() !== 1
        || (int) $batch->fresh()->quantity_units !== 100
        || ! str_contains($contender->getOutput(), $retry ? 'reserved:'.$entry->id : 'unavailable')) {
        throw new RuntimeException('La reserva no se serializó correctamente.');
    }
    echo $retry ? "Una sola reserva para un reintento concurrente.\n" : "Una sola reserva concedida a dos pedidos concurrentes.\n";
}
