<?php

// Test-only sandbox. No web routes, production credentials or operational data.
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

$root = dirname(__DIR__, 2);
$allowedDatabases = ['wms_ubika_u00', 'wms_ubika_u00_tests', 'wms_ubika_u00_restore'];
$database = (string) getenv('DB_DATABASE');
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_PORT') !== '33307' || ! in_array($database, $allowedDatabases, true)
    || getenv('DB_URL') || getenv('DB_PREFIX') || is_file($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('U00 refused: only the dedicated local testing sandbox is allowed.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || (string) config('database.connections.mysql.port') !== '33307'
    || config('database.connections.mysql.database') !== $database
    || config('database.connections.mysql.url') || config('database.connections.mysql.prefix')) {
    throw new RuntimeException('U00 refused: effective Laravel configuration differs from the sandbox.');
}
Http::preventStrayRequests();
Mail::fake();
Notification::fake();
Bus::fake();
config(['deca.dispatch.enabled' => false, 'services.brevo.key' => '', 'services.openai.api_key' => '']);
$evidence = storage_path('app/private/u00');
if (! is_dir($evidence)) {
    mkdir($evidence, 0700, true);
}
$action = $argv[1] ?? 'check';

if ($action === 'init') {
    foreach ($allowedDatabases as $name) {
        DB::statement('CREATE DATABASE IF NOT EXISTS `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }
} elseif ($action === 'seed') {
    if ($database !== 'wms_ubika_u00') {
        throw new RuntimeException('Seed requires the U00 fixture database.');
    }
    Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
    if (Client::query()->exists()) {
        throw new RuntimeException('Fixture database is not empty; existing data will not be overwritten.');
    }
    Artisan::call('db:seed', ['--class' => RoleSeeder::class, '--force' => true]);
    $operator = User::factory()->create([
        'name' => 'Operario ficticio U00', 'email' => 'operario-u00@example.test',
        'role_id' => Role::query()->where('slug', Role::SUPERADMIN)->value('id'),
    ]);
    $summary = [];
    DB::transaction(function () use ($operator, &$summary): void {
        foreach (['U00-ALIMENTACION' => 1350, 'U00-EDITORIAL' => 650] as $code => $quantity) {
            $client = Client::factory()->create(['code' => $code, 'name' => 'FICTICIO '.$code]);
            $warehouse = Warehouse::factory()->create(['client_id' => $client->id, 'code' => $code, 'name' => 'Nave ficticia U00']);
            $location = Location::factory()->create(['warehouse_id' => $warehouse->id, 'code' => 'U00-A-01']);
            $item = Item::factory()->create(['client_id' => $client->id, 'sku' => 'U00-SKU', 'description' => 'Articulo ficticio', 'units_per_pallet' => 100]);
            $receipt = GoodsReceipt::factory()->create([
                'client_id' => $client->id, 'created_by' => $operator->id, 'received_at' => '2026-12-09',
                'receipt_number' => $code.'-ENT', 'document_path' => 'u00-fixtures/'.$code.'.txt',
                'document_original_name' => $code.'.txt', 'document_mime' => 'text/plain',
            ]);
            GoodsReceiptLine::factory()->create([
                'goods_receipt_id' => $receipt->id, 'item_id' => $item->id, 'sku' => $item->sku,
                'description' => $item->description, 'lot' => 'U00-LOTE-COMPARTIDO',
                'quantity_units' => $quantity, 'units_per_pallet' => 100,
                'pallet_count' => intdiv($quantity, 100), 'pico_units' => $quantity % 100,
                'location_id' => $location->id,
            ]);
            app(GoodsReceiptConfirmationService::class)->confirm($receipt, $operator);
            $stock = StockPallet::query()->where('client_id', $client->id)->firstOrFail();
            $request = MerchandiseRequest::factory()->create(['client_id' => $client->id, 'requested_by' => $operator->id, 'status' => MerchandiseRequest::STATUS_PENDING]);
            $requestLine = MerchandiseRequestLine::factory()->create([
                'merchandise_request_id' => $request->id, 'item_id' => $item->id, 'stock_pallet_id' => $stock->id,
                'lot' => $stock->lot, 'units_per_pallet' => 100, 'requested_pallets' => 3, 'requested_units' => 300,
            ]);
            $dispatch = GoodsDispatch::factory()->create([
                'client_id' => $client->id, 'created_by' => $operator->id,
                'merchandise_request_id' => $request->id, 'type' => GoodsDispatch::TYPE_REQUEST,
            ]);
            $line = GoodsDispatchLine::factory()->create([
                'goods_dispatch_id' => $dispatch->id, 'item_id' => $item->id, 'stock_pallet_id' => $stock->id,
                'source_request_line_id' => $requestLine->id, 'sku' => $item->sku, 'description' => $item->description,
                'lot' => $stock->lot, 'units_per_pallet' => 100, 'pallets' => 3, 'requested_pallets' => 3, 'requested_units' => 300,
            ]);
            $workflow = app(GoodsDispatchWorkflowService::class);
            $workflow->confirmLoading($dispatch, [[
                'line_id' => $line->id, 'line_type' => 'pallet', 'loaded_pallets' => 2,
                'loaded_partial_units' => 0, 'allocations' => [[
                    'stock_pallet_id' => $stock->id, 'units_per_pallet' => 100,
                    'loaded_pallets' => 2, 'loaded_partial_units' => 0, 'selected_peaks' => [],
                    'lot' => $stock->lot, 'location_text' => $location->code,
                ]],
            ]], $operator);
            $workflow->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $operator, 'leave_pending');
            $workflow->changeStatus($dispatch->fresh(), GoodsDispatch::STATUS_SENT, $operator, 'leave_pending');
            $remaining = (int) StockPallet::query()->where('client_id', $client->id)->sum('quantity_units');
            $ledger = (int) InventoryMovement::query()->where('client_id', $client->id)->sum('units_delta');
            $pending = app(MerchandiseRequestFulfillmentService::class)->summary($request->fresh())['pending_units'];
            if ($remaining !== $quantity - 200 || $ledger !== $remaining || $pending !== 100) {
                throw new RuntimeException('Fixture stock, ledger or partial fulfillment failed reconciliation.');
            }
            $summary[$code] = ['received' => $quantity, 'dispatched' => 200, 'stock' => $remaining, 'ledger' => $ledger, 'pending_order' => $pending];
        }
    });
    $files = storage_path('app/private/u00-fixtures');
    if (! is_dir($files)) {
        mkdir($files, 0700, true);
    }
    foreach (array_keys($summary) as $code) {
        file_put_contents($files.'/'.$code.'.txt', 'Documento ficticio U00: '.$code."\n");
    }
    file_put_contents($evidence.'/reconciliation.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
} elseif (in_array($action, ['manifest-source', 'manifest-restore', 'restore-empty'], true)) {
    $expectedDb = $action === 'manifest-source' ? 'wms_ubika_u00' : 'wms_ubika_u00_restore';
    if ($database !== $expectedDb) {
        throw new RuntimeException('Unexpected database for manifest or restore.');
    }
    $tables = DB::select('SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [$database]);
    if ($action === 'restore-empty') {
        if ($tables !== []) {
            throw new RuntimeException('Restore target is not empty; no tables will be replaced.');
        }
    } else {
        $manifest = ['tables' => [], 'files' => []];
        foreach ($tables as $table) {
            $rows = array_map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR), DB::table($table->name)->get()->all());
            sort($rows, SORT_STRING);
            $manifest['tables'][$table->name] = ['rows' => count($rows), 'sha256' => hash('sha256', implode("\n", $rows))];
        }
        $files = storage_path($action === 'manifest-source' ? 'app/private/u00-fixtures' : 'app/private/u00/restore-files');
        foreach (glob($files.'/*.txt') as $path) {
            $manifest['files'][basename($path)] = hash_file('sha256', $path);
        }
        ksort($manifest['files']);
        if ($action === 'manifest-restore') {
            $source = json_decode(file_get_contents($evidence.'/manifest-source.json'), true, flags: JSON_THROW_ON_ERROR);
            if ($source !== $manifest || count($manifest['files']) !== 2) {
                throw new RuntimeException('Restore mismatch: table counts/checksums or attachments differ.');
            }
        }
        file_put_contents($evidence.'/'.$action.'.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        echo $action.': '.count($manifest['tables']).' tables and '.count($manifest['files'])." files verified.\n";
    }
} elseif ($action !== 'check') {
    throw new RuntimeException('Unknown U00 sandbox action.');
}
echo 'U00 OK: '.$action.' / '.$database.' / MySQL '.DB::selectOne('SELECT VERSION() AS version')->version."\n";
