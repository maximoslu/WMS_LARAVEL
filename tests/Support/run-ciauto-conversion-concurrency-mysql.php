<?php

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Stock\CiAutoUnitConversionPlan;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require dirname(__DIR__, 2).'/vendor/autoload.php';

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33317'
    || getenv('DB_DATABASE') !== 'wms_ciauto_test' || getenv('DB_URL')) {
    throw new RuntimeException('Este ensayo exige el MySQL ficticio de CiAuto.');
}

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

(new RoleSeeder)->run();
$key = bin2hex(random_bytes(6));
$client = Client::factory()->create(['code' => 'TEST-'.$key]);
$actor = User::factory()->create(['role_id' => Role::query()->where('slug', Role::ADMINISTRACION)->sole()->id]);
$item = Item::factory()->for($client)->create(['sku' => 'P-CONCURRENCY']);
$batch = StockPallet::factory()->for($client)->for($item)->create([
    'quantity_units' => 150, 'units_per_pallet' => 10, 'peak_1' => 0, 'warehouse_pallets' => 15,
]);
$fingerprint = app(CiAutoUnitConversionPlan::class)->inspect($client->id, $client->code)['fingerprint'];

$command = [
    PHP_BINARY, base_path('artisan'), 'wms:ciauto-units:convert', (string) $client->id, $client->code,
    '--actor='.$actor->id, '--expect='.$fingerprint, '--execute', '--no-ansi',
];
$workers = [];
try {
    // Queue both processes at the same database row before releasing the conversion.
    DB::beginTransaction();
    Client::query()->lockForUpdate()->findOrFail($client->id);
    for ($index = 0; $index < 2; $index++) {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
        if (! is_resource($process)) {
            throw new RuntimeException('No se pudo iniciar un proceso de conversión.');
        }
        fclose($pipes[0]);
        $workers[] = [$process, $pipes];
    }
    usleep(650000);
    foreach ($workers as [$process]) {
        if (! proc_get_status($process)['running']) {
            throw new RuntimeException('Una ejecución terminó antes de liberar el bloqueo.');
        }
    }
    DB::commit();

    $reports = [];
    foreach ($workers as [$process, $pipes]) {
        stream_set_timeout($pipes[1], 15);
        $output = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $reports[] = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    }
    $workers = [];

    $replays = array_count_values(array_map(fn (array $report) => (int) $report['replayed'], $reports));
    if ($replays !== [0 => 1, 1 => 1] && $replays !== [1 => 1, 0 => 1]) {
        throw new RuntimeException('Se esperaba una conversión y un reintento.');
    }
    $eventCount = AuditLog::query()->where('client_id', $client->id)->where('event', 'ciauto_units_converted')->count();
    $final = $batch->fresh();
    if ($eventCount !== 1 || $final->quantity_units !== 150 || $final->warehouse_pallets !== '15.00') {
        throw new RuntimeException('La conversión concurrente produjo una discrepancia de saldo, ocupación o auditoría.');
    }

    echo "MySQL: una conversión, un reintento, una auditoría, 150 unidades y 15 plazas de palé conservadas.\n";
} finally {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    foreach ($workers as [$process, $pipes]) {
        if (is_resource($pipes[1])) {
            fclose($pipes[1]);
        }
        if (is_resource($pipes[2])) {
            fclose($pipes[2]);
        }
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    }
    Storage::disk('local')->delete("ciauto-conversions/{$client->id}/{$fingerprint}.json");
    AuditLog::query()->where('client_id', $client->id)->delete();
    $batch->delete();
    $item->delete();
    $client->delete();
    $actor->delete();
}
