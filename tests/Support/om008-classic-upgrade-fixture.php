<?php

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Stock\StockReservations;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = getcwd();
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33710'
    || ! preg_match('/^wms_om008_maestro_[a-z0-9_]+$/D', (string) getenv('DB_DATABASE'))
    || getenv('DB_URL') || getenv('DB_SOCKET') || is_file($root.'/.env')
    || is_file($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige un MySQL sintético y un checkout de laboratorio.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new RuntimeException('La configuración de laboratorio debe comenzar sin caché.');
}
$app->make(Kernel::class)->bootstrap();

if (DB::table('migrations')->count() !== 90 || Client::query()->exists()) {
    throw new RuntimeException('La siembra inicial exige un esquema clásico nuevo de 90 migraciones.');
}

DB::transaction(function (): void {
    (new RoleSeeder)->run();
    $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
    foreach (['EDEL' => 15, 'TIAUTO' => 12, 'UNITS' => 8] as $alias => $quantity) {
        $client = Client::factory()->create([
            'code' => 'LAB-OM008-'.$alias,
            'name' => 'Cliente ficticio OM-008 '.$alias,
            'merchandise_management_mode' => 'units',
            'stock_reservations_enabled_at' => now(),
        ]);
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'LAB-'.$alias]);
        $location = Location::factory()->for($warehouse)->create(['code' => 'LAB-01']);
        $item = Item::factory()->for($client)->create([
            'sku' => 'LAB-ITEM-'.$alias, 'units_per_pallet' => 0, 'merchandise_management_mode' => 'units',
        ]);
        $supplier = Supplier::factory()->for($client)->create();
        $receipt = GoodsReceipt::factory()->for($client)->for($supplier)->create([
            'receipt_number' => 'LAB-ENT-'.$alias, 'received_at' => '2026-12-01', 'created_by' => $admin->id,
        ]);
        $receipt->lines()->create([
            'item_id' => $item->id, 'location_id' => $location->id, 'sku' => $item->sku,
            'description' => $item->description, 'lot' => 'LAB-LOTE-'.$alias,
            'quantity_units' => $quantity, 'units_per_pallet' => 0, 'pallet_count' => 0, 'pico_units' => 0,
        ]);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
        $batch = StockPallet::query()->where('item_id', $item->id)->sole();
        $order = MerchandiseRequest::factory()->for($client)->create(['requested_by' => $admin->id]);
        $line = $order->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'line_type' => 'unit',
            'requested_units' => 2, 'requested_pallets' => 0, 'units_per_pallet' => 0,
        ]);
        app(StockReservations::class)->revise($order, $line->id, $batch->id, 2, (string) Str::uuid(), $admin);

        if ($alias === 'TIAUTO') {
            StockPallet::factory()->for($client)->for($item)->create([
                'location_id' => $location->id, 'lot' => 'LAB-NEGATIVO-HISTORICO',
                'quantity_units' => -3, 'units_per_pallet' => 0, 'full_pallets' => 0,
                'warehouse_pallets' => 0, 'peaks_count' => 0, 'peak_1' => 0,
            ]);
        }
    }
});

echo json_encode([
    'clientes_ficticios' => DB::table('clients')->count(),
    'partidas' => DB::table('stock_pallets')->count(),
    'saldo_fisico' => (int) DB::table('stock_pallets')->sum('quantity_units'),
    'saldo_reservado' => (int) DB::table('stock_reservations')->sum('remaining_units'),
    'negativos' => DB::table('stock_pallets')->where('quantity_units', '<', 0)->count(),
    'movimientos' => DB::table('inventory_movements')->count(),
], JSON_THROW_ON_ERROR).PHP_EOL;
