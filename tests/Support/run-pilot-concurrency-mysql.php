<?php

use App\Models\InventoryMovement;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Locations\Pilot\GuidedPilotTransfer;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\PilotScenario;

$app = require __DIR__.'/pilot-synthetic-app.php';
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});
if (DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('Este ensayo exige MySQL aislado.');
}

$confirm = static fn (User $actor, array $order): InventoryMovement => app(GuidedPilotTransfer::class)->confirm(
    $actor, $order['task'], $order['step'], $order['assignment'], $order['session'], $order['operation'],
);

if (($argv[1] ?? '') === 'worker') {
    $actor = User::query()->findOrFail((int) $argv[2]);
    $order = json_decode(base64_decode($argv[3], true), true, flags: JSON_THROW_ON_ERROR);
    $destinationId = (int) $argv[4];
    try {
        DB::transaction(function () use ($confirm, $actor, $order, $destinationId): void {
            $before = StockPallet::query()->where('location_id', $destinationId)->sum('quantity_units');
            if ((int) $before !== 0) {
                throw new RuntimeException('La instantánea del segundo escritor debería ver el destino vacío.');
            }
            fwrite(STDOUT, "LISTO\n");
            fflush(STDOUT);
            $confirm($actor, $order);
        });
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() === 409 && $exception->getMessage() === 'La capacidad residual es insuficiente.') {
            fwrite(STDOUT, "AFORO_RECHAZADO\n");
            exit(0);
        }

        throw $exception;
    }

    throw new RuntimeException('El segundo traslado no debía confirmar.');
}

$kernel = $app->make(Kernel::class);
if ($kernel->call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException($kernel->output());
}

['actor' => $actor, 'origin' => $origin, 'destination' => $destination, 'orders' => [$first, $second]] = PilotScenario::create(2, separateActors: true);
$worker = new Process([PHP_BINARY, __FILE__, 'worker', (string) $second['actor'], base64_encode(json_encode($second, JSON_THROW_ON_ERROR)), (string) $destination->id]);
$worker->setTimeout(55);

DB::beginTransaction();
try {
    $movement = $confirm($actor, $first);
    $worker->start();
    if (! $worker->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'LISTO'))) {
        throw new RuntimeException($worker->getErrorOutput());
    }

    $deadline = microtime(true) + 12;
    do {
        $waits = (int) DB::scalar("SELECT COUNT(*) FROM performance_schema.data_lock_waits w
            JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID
            WHERE l.OBJECT_SCHEMA = DATABASE() AND l.OBJECT_NAME = 'locations'");
        if ($waits > 0) {
            break;
        }
        usleep(30_000);
    } while (microtime(true) < $deadline && $worker->isRunning());
    if ($waits === 0) {
        throw new RuntimeException('No se observó la espera del segundo escritor sobre locations.');
    }
    DB::commit();
    fwrite(STDOUT, "Espera acreditada sobre locations. Primera transacci�n confirmada.\n");

    if ($worker->wait() !== 0 || ! str_contains($worker->getOutput(), 'AFORO_RECHAZADO')) {
        throw new RuntimeException($worker->getErrorOutput().$worker->getOutput());
    }
    if ((int) StockPallet::query()->whereKey($first['batch'])->value('location_id') !== $destination->id
        || (int) StockPallet::query()->whereKey($second['batch'])->value('location_id') !== $origin->id
        || InventoryMovement::query()->where('source', 'pilot_putaway')->whereIn('source_id', [$first['task'], $second['task']])->count() !== 1
        || $movement->units_delta !== 0) {
        throw new RuntimeException('El saldo o número de movimientos no coincide.');
    }
    fwrite(STDOUT, "MySQL: espera sobre locations, instantánea previa, segundo traslado rechazado y un solo movimiento.\n");
} finally {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    if ($worker->isRunning()) {
        $worker->stop();
    }
}
