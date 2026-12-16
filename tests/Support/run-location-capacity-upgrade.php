<?php

use App\Models\Client;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Schema;

if (getenv('DB_CONNECTION') === 'mysql' && getenv('DB_DATABASE') !== 'wms_u054_upgrade_legacy') {
    throw new RuntimeException('Este ensayo exige un esquema U05.4 de actualización vacío y desechable.');
}

$app = require __DIR__.'/u054-synthetic-app.php';
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
});

if (Schema::hasTable('migrations')) {
    throw new RuntimeException('El laboratorio de actualización ya tiene un esquema.');
}

$kernel = $app->make(Kernel::class);
$files = glob(database_path('migrations/*.php'));
$new = database_path('migrations/2026_12_16_100000_create_location_capacity_settings.php');
$previous = array_values(array_filter($files, static fn (string $file): bool => basename($file) < basename($new)));

if ($kernel->call('migrate', ['--force' => true, '--realpath' => true, '--path' => $previous]) !== 0
    || Schema::hasTable('location_capacity_settings')) {
    throw new RuntimeException('No se pudo preparar el esquema anterior. '.$kernel->output());
}

$client = Client::factory()->create();
$warehouse = Warehouse::factory()->for($client)->create();
$old = Location::factory()->for($warehouse)->create(['code' => '7', 'name' => 'Ubicación heredada']);
$before = $old->fresh()->getAttributes();

if ($kernel->call('migrate', ['--force' => true, '--realpath' => true, '--path' => [$new]]) !== 0) {
    throw new RuntimeException($kernel->output());
}

if ($old->fresh()->getAttributes() !== $before || LocationCapacitySetting::query()->count() !== 0) {
    throw new RuntimeException('Se alteró el identificador de la ubicación histórica o se generó una acreditación.');
}

echo 'Actualización correcta. Ubicación histórica intacta y cero acreditaciones automáticas.'.PHP_EOL;
