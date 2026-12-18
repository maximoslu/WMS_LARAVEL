<?php

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$root = dirname(__DIR__, 2);
[$schema, $expectedMigrations, $archivePath] = match (getenv('DB_PORT')) {
    '33709' => ['wms_joint4_release_upgrade', 120, 'storage/logs/corte4-main-migrations/database/migrations'],
    '33710' => ['wms_joint5_release_upgrade_final', 126, 'storage/logs/corte5-main-migrations/database/migrations'],
    default => [null, 0, null],
};
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || is_file($root.'/.env')
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== '127.0.0.1'
    || $schema === null || getenv('DB_DATABASE') !== $schema
    || getenv('DB_URL') || getenv('DB_SOCKET')) {
    throw new RuntimeException('Este ensayo exige el esquema MySQL aislado de actualización.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new RuntimeException('Este ensayo exige configuración sin compilar.');
}
$artisan = $app->make(Kernel::class);
$artisan->bootstrap();

$run = function (string $command, array $params = []) use ($artisan): void {
    $result = $artisan->call($command, $params + ['--force' => true]);
    echo $artisan->output();
    if ($result !== 0) {
        throw new RuntimeException($command.' falló.');
    }
};
$run('migrate', ['--path' => $archivePath]);
$beforeCount = DB::table('migrations')->count();
if ($beforeCount !== 90 || Client::query()->exists()) {
    throw new RuntimeException('El punto de partida debe contener solo el esquema limpio de main.');
}

app(RoleSeeder::class)->run();
$profiles = [
    ['UNIDADES', MerchandiseManagementMode::Units, null, null],
    ['LOTES', MerchandiseManagementMode::Units, 'LOT-1', null],
    ['UBICACIONES', MerchandiseManagementMode::Pallets, 'LOT-1', 'Calle 7'],
    ['HUECOS', MerchandiseManagementMode::Pallets, 'LOT-1', 'A-03-01'],
    ['PALES', MerchandiseManagementMode::Pallets, 'LOT-1', null],
    ['MIXTO', MerchandiseManagementMode::UnitsAndPallets, 'LOT-1', 'B-05-01'],
    ['DELIVERY', MerchandiseManagementMode::Pallets, 'LOT-1', 'MUELLE-01'],
];
foreach ($profiles as [$profile, $mode, $lot, $locationCode]) {
    $client = Client::factory()->create(['code' => 'LAB-'.$profile, 'name' => 'Laboratorio '.$profile, 'merchandise_management_mode' => $mode]);
    $client->forceFill(['stock_reservations_enabled_at' => now(), 'delivery_address' => 'Destino ficticio'])->save();
    $customer = User::factory()->for($client)->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create();
    $item = Item::factory()->for($client)->create(['units_per_pallet' => $mode === MerchandiseManagementMode::Units ? 0 : 20]);
    $warehouse = Warehouse::factory()->for($client)->create();
    $location = $locationCode === null ? null : Location::factory()->for($warehouse)->create(['code' => $locationCode]);
    $batch = StockPallet::factory()->for($item)->create([
        'lot' => $lot, 'quantity_units' => 137, 'units_per_pallet' => $item->units_per_pallet,
        'full_pallets' => $item->units_per_pallet ? 6 : 0, 'peak_1' => $item->units_per_pallet ? 17 : 0,
        'location_id' => $location?->id, 'location_text' => $locationCode,
    ]);
    $order = MerchandiseRequest::factory()->for($client)->create(['requested_by' => $customer->id]);
    $line = $order->lines()->create([
        'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'lot' => $lot, 'line_type' => 'unit',
        'units_per_pallet' => 0, 'requested_units' => 11, 'requested_pallets' => 0,
    ]);
    $batch->reservations()->create([
        'client_id' => $client->id, 'merchandise_request_id' => $order->id,
        'merchandise_request_line_id' => $line->id, 'remaining_units' => 11,
    ]);
}

$columns = [];
foreach (['clients', 'users', 'roles', 'items', 'warehouses', 'locations', 'stock_pallets', 'merchandise_requests',
    'merchandise_request_lines', 'stock_reservations', 'inventory_movements'] as $table) {
    $columns[$table] = Schema::getColumnListing($table);
}
$snapshot = static function () use ($columns): array {
    $hashes = [];
    foreach ($columns as $table => $keys) {
        $hashes[$table] = hash('sha256', json_encode(DB::table($table)->select($keys)->orderBy('id')->get(), JSON_THROW_ON_ERROR));
    }

    return $hashes;
};
$before = $snapshot();
$run('migrate');
$afterCount = DB::table('migrations')->count();
if ($afterCount !== $expectedMigrations || $before !== $snapshot()
    || (int) DB::table('stock_pallets')->sum('quantity_units') !== 959
    || (int) DB::table('stock_reservations')->sum('remaining_units') !== 77
    || DB::table('clients')->whereNotNull('logistics_preparation')->exists()
    || DB::table('merchandise_request_lines')->whereNotNull('logistics_authorization')->exists()
    || DB::table('inventory_movements')->exists()) {
    throw new RuntimeException('El histórico sintético ha cambiado o hay migraciones sin aplicar.');
}

echo 'Actualización: 90 → '.$expectedMigrations.'; siete perfiles; 959 unidades, 77 reservadas, cero movimientos y 11 tablas históricas idénticas.'.PHP_EOL;
$run('migrate:rollback');
if (DB::table('migrations')->count() !== 90 || $before !== $snapshot()) {
    throw new RuntimeException('La reversión en esquema desechable ha cambiado el histórico.');
}
$run('migrate');
if (DB::table('migrations')->count() !== $expectedMigrations || $before !== $snapshot()) {
    throw new RuntimeException('Fallo al volver a aplicar el corte.');
}
echo 'Reversión y reaplicación conformes sobre el esquema sintético previo a la activación.'.PHP_EOL;
