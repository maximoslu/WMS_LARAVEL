<?php

use App\Models\Item;
use App\Models\LogisticUnit;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Stock\LogisticUnits;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_DATABASE') !== 'wms_u034_test'
    || getenv('DB_PORT') !== '33319' || getenv('DB_URL')) {
    fwrite(STDERR, "Este ensayo exige el contenedor ficticio de U03.4.\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (($argv[1] ?? null) === 'worker') {
    [, , $batchId, $userId, $key, $pause] = $argv;
    try {
        DB::transaction(function () use ($batchId, $userId, $key, $pause): void {
            $batch = StockPallet::query()->lockForUpdate()->findOrFail($batchId);
            $unit = app(LogisticUnits::class)->issue($batch, 1, [], $key, User::findOrFail($userId));
            echo 'locked:'.$unit->code.PHP_EOL;
            flush();
            usleep((int) $pause);
        });
    } catch (ValidationException) {
        echo 'unavailable'.PHP_EOL;
    }

    exit;
}

$item = Item::factory()->create(['units_per_pallet' => 100]);
$actor = User::factory()->create();

foreach ([true, false] as $sameKey) {
    $batch = StockPallet::factory()->for($item)->create([
        'client_id' => $item->client_id, 'quantity_units' => 25, 'units_per_pallet' => 100,
        'peak_1' => 25, 'warehouse_pallets' => 1,
    ]);
    $key = (string) Str::uuid();
    $command = [PHP_BINARY, __FILE__, 'worker', (string) $batch->id, (string) $actor->id];
    $holdingLock = new Process([...$command, $key, '1500000'], $root);
    $holdingLock->start();
    $locked = $holdingLock->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'locked:'));
    if (! $locked) {
        throw new RuntimeException('No se pudo adquirir el bloqueo inicial.');
    }
    $contender = new Process([...$command, $sameKey ? $key : (string) Str::uuid(), '0'], $root);
    $contender->mustRun();
    $holdingLock->wait();
    $unit = LogisticUnit::query()->where('stock_pallet_id', $batch->id)->sole();
    $expected = $sameKey ? 'locked:'.$unit->code : 'unavailable';
    if (trim($contender->getOutput()) !== $expected || ! $holdingLock->isSuccessful() || $unit->events()->count() !== 1
        || $batch->fresh()->quantity_units !== 25) {
        throw new RuntimeException('Resultado de concurrencia inesperado.');
    }
    echo $sameKey ? "Reintento concurrente: una única matrícula.\n" : "Claves distintas: una única ocupación del pico.\n";
}
