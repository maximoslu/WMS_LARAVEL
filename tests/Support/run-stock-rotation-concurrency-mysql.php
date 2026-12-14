<?php

use App\Enums\StockRotationPolicy;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_DATABASE') !== 'wms_u036_test'
    || getenv('DB_PORT') !== '33321' || getenv('DB_URL')) {
    fwrite(STDERR, "Este ensayo exige el contenedor ficticio de U03.6.\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, $failure::class.': '.$failure->getMessage().PHP_EOL);
    exit(1);
});

if (($argv[1] ?? null) === 'worker') {
    [, , $lineId, $batchId, $actorId, $pause] = $argv;
    $line = GoodsDispatchLine::query()->findOrFail($lineId);
    $batch = StockPallet::query()->findOrFail($batchId);
    $actor = User::query()->findOrFail($actorId);
    $payload = [[
        'line_id' => $line->id, 'item_id' => $batch->item_id, 'stock_pallet_id' => $batch->id,
        'line_type' => 'pallet', 'stock_peak_index' => null, 'units_per_pallet' => 100,
        'lot' => $batch->lot, 'loaded_pallets' => 1,
        'allocations' => [[
            'stock_pallet_id' => $batch->id, 'lot' => $batch->lot, 'units_per_pallet' => 100,
            'loaded_pallets' => 1, 'loaded_partial_units' => 0,
        ]],
    ]];

    try {
        DB::transaction(function () use ($line, $payload, $actor, $pause): void {
            app(GoodsDispatchWorkflowService::class)->confirmLoading($line->dispatch, $payload, $actor);
            echo 'prepared'.PHP_EOL;
            flush();
            usleep((int) $pause);
        });
    } catch (ValidationException $failure) {
        if (! isset($failure->errors()['stock_rotation'])) {
            throw $failure;
        }
        echo 'unavailable'.PHP_EOL;
    }

    exit;
}

foreach (StockRotationPolicy::cases() as $policy) {
    $client = Client::factory()->create(['stock_rotation_policy' => $policy]);
    $item = Item::factory()->for($client)->create();
    $actor = User::factory()->create();
    $batch = StockPallet::factory()->for($item)->create(['quantity_units' => 100, 'units_per_pallet' => 100, 'peak_1' => 0]);
    $lines = [];
    foreach (MerchandiseRequest::factory()->for($client)->count(2)->create() as $order) {
        $demand = $order->lines()->create([
            'item_id' => $item->id, 'lot' => $batch->lot, 'requested_pallets' => 1,
            'units_per_pallet' => 100, 'requested_units' => 100,
        ]);
        $dispatch = GoodsDispatch::factory()->for($client)->create(['merchandise_request_id' => $order->id]);
        $lines[] = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create([
            'source_request_line_id' => $demand->id, 'lot' => $batch->lot, 'units_per_pallet' => 100,
        ]);
    }

    $movementsBefore = InventoryMovement::query()->count();
    $command = [PHP_BINARY, __FILE__, 'worker'];
    $producer = new Process([...$command, (string) $lines[0]->id, (string) $batch->id, (string) $actor->id, '1800000'], $root);
    $producer->start();
    if (! $producer->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'prepared'))) {
        throw new RuntimeException($producer->getErrorOutput() ?: 'La primera preparación no pudo confirmarse.');
    }

    $contender = new Process([...$command, (string) $lines[1]->id, (string) $batch->id, (string) $actor->id, '0'], $root);
    $contender->mustRun();
    $producer->wait();
    if (! $producer->isSuccessful() || trim($contender->getOutput()) !== 'unavailable'
        || $lines[0]->fresh()->loadedUnitsTotal() !== 100 || $lines[1]->fresh()->confirmed_at !== null
        || (int) $batch->fresh()->quantity_units !== 100 || InventoryMovement::query()->count() !== $movementsBefore) {
        throw new RuntimeException('Las preparaciones concurrentes no conservaron el stock ni la exclusividad de la carga.');
    }

    echo $policy->label().": dos procesos, dos pedidos y una sola preparación; 100 unidades físicas, cero movimientos.\n";
}
