<?php

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\IntegrationConnection;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Services\Stock\StockReservations;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\StockReconciliation;

$root = dirname(__DIR__, 2);
$action = $argv[1] ?? '';
$schema = getenv('DB_DATABASE');
$offline = $schema === 'wms_om008_hilo4';
$localOrigin = $schema === 'wms_om002_hilo4'
    && getenv('DB_HOST') === '127.0.0.1' && getenv('DB_PORT') === '33754' && ! getenv('DB_SOCKET');
$offlineOrigin = $offline && getenv('DB_HOST') === 'localhost'
    && getenv('DB_SOCKET') === '/om008-seed/mysql.sock' && getenv('LARAVEL_STORAGE_PATH') === '/om008-source-storage';
$seed = $action === 'seed' && ($localOrigin || $offlineOrigin);
$restoredSocket = getenv('DB_HOST') === 'localhost' && getenv('DB_SOCKET') === '/om002-socket/mysql.sock'
    && getenv('LARAVEL_STORAGE_PATH') === '/om002-storage';
$restore = $action === 'verify' && $restoredSocket;
$capture = $action === 'capture-stock' && $offline && ($offlineOrigin || $restoredSocket);
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || ! in_array($schema, ['wms_om002_hilo4', 'wms_om008_hilo4'], true) || getenv('DB_URL') || (! $seed && ! $restore && ! $capture)
    || is_file($root.'/.env') || is_file($root.'/bootstrap/cache/config.php')) {
    fwrite(STDERR, "Se requiere un laboratorio sintético autorizado.\n");
    exit(2);
}
if ($offline && (! is_readable('/proc/net/route') || count(file('/proc/net/route', FILE_SKIP_EMPTY_LINES)) !== 1)) {
    fwrite(STDERR, "El verificador de OM-008 debe ejecutarse sin rutas de red.\n");
    exit(2);
}

$testEnvironment = simplexml_load_file($root.'/phpunit.xml');
foreach ($testEnvironment->php->env as $variable) {
    if ((string) $variable['name'] === 'APP_KEY') {
        $testKey = (string) $variable['value'];
        putenv('APP_KEY='.$testKey);
        $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = $testKey;
    }
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
});

const TEST_PASSWORD = 'password';
const TEST_WEBHOOK = 'marcador de webhook ficticio OM-002';

function requireLab(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function createArrival(Client $client, Location $location, User $operator, string $code): GoodsReceipt
{
    $item = Item::factory()->for($client)->create([
        'sku' => 'LAB-OM002-'.$code,
        'description' => 'Referencia de restauración',
        'units_per_pallet' => 12,
        'merchandise_management_mode' => 'units',
    ]);
    $supplier = Supplier::factory()->for($client)->create();
    $receipt = GoodsReceipt::factory()->for($client)->for($supplier)->create([
        'receipt_number' => 'ENT-OM002-'.$code, 'received_at' => '2026-11-18', 'created_by' => $operator->id,
    ]);
    $receipt->lines()->create([
        'item_id' => $item->id, 'location_id' => $location->id, 'sku' => $item->sku,
        'description' => $item->description, 'lot' => 'LAB-LOTE-'.$code,
        'quantity_units' => 12, 'units_per_pallet' => 12, 'pallet_count' => 1, 'pico_units' => 0,
    ]);
    app(GoodsReceiptConfirmationService::class)->confirm($receipt, $operator);
    $filename = 'ENT-OM002-'.$code.'.pdf';
    $path = 'goods-receipts/'.$filename;
    $contents = Pdf::loadHTML('<html><body><h1>Albarán ficticio OM-002 '.$code.'</h1><p>12 unidades</p></body></html>')->output();
    requireLab(Storage::disk('local')->put($path, $contents), 'No se pudo guardar el albarán de ensayo');
    $receipt->update(['document_path' => $path, 'document_original_name' => $filename, 'document_mime' => 'application/pdf']);

    return $receipt;
}

function sourceFixture(): void
{
    requireLab(! Client::query()->exists() && DB::table('migrations')->count() > 0, 'El origen debe ser el esquema ficticio recién migrado');
    (new RoleSeeder)->run();
    $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
    $role = Role::query()->where('slug', Role::CLIENTE)->sole();
    $tenants = [];
    foreach (['A' => 5, 'B' => 4] as $code => $units) {
        $client = Client::factory()->create(['code' => 'LAB-OM002-'.$code, 'name' => 'Titular ficticio '.$code, 'stock_reservations_enabled_at' => now()]);
        $warehouse = Warehouse::factory()->for($client)->create(['code' => 'LAB-OM002-'.$code]);
        $location = Location::factory()->for($warehouse)->create(['code' => 'OM002-'.$code.'01']);
        $receipt = createArrival($client, $location, $admin, $code);
        $received = $receipt->lines()->sole();
        $batch = StockPallet::query()->where('item_id', $received->item_id)->sole();
        $order = MerchandiseRequest::factory()->for($client)->create(['requested_by' => $admin->id]);
        $line = $order->lines()->create(['item_id' => $received->item_id, 'sku' => $received->sku, 'line_type' => 'unit', 'requested_units' => $units,
            'requested_pallets' => 0, 'units_per_pallet' => 0]);
        app(StockReservations::class)->revise($order, $line->id, $batch->id, $units, (string) Str::uuid(), $admin);
        User::factory()->for($client)->withRole($role)->create([
            'email' => 'lab-om002-'.strtolower($code).'@example.invalid',
            'name' => 'Usuario de recuperación '.$code,
        ]);
        $tenants[$code] = $client;
    }

    $first = $tenants['A'];
    $avatar = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0uUAAAAASUVORK5CYII=', true);
    requireLab(Storage::disk('public')->put('avatars/lab-om002.png', $avatar), 'No se pudo guardar el avatar de ensayo');
    User::query()->where('email', 'lab-om002-a@example.invalid')->update(['avatar_path' => 'avatars/lab-om002.png']);
    IntegrationConnection::query()->create([
        'client_id' => $first->id, 'actor_id' => $admin->id,
        'name' => 'LAB-OM002', 'token_hash' => hash('sha256', 'solo-validacion-om002'), 'scopes' => ['items.read'],
        'webhook_secret' => TEST_WEBHOOK, 'expires_at' => now()->addDay(), 'simulate_failure' => true,
    ]);
    $billing = app(LogisticsBilling::class);
    $rate = DB::table('billing_services')->where('code', 'RECEPTION')->sole();
    $billing->addRate($first, $rate, ['unit' => 'pallet', 'price' => '1', 'minimum' => '0', 'round_step' => '1', 'surcharge' => '0', 'valid_from' => '2026-11-01'], $admin);
    $billing->refresh($first, '2026-11-01', $admin);

    $summary = fixtureSummary();
    requireExpectedHistory($summary);
    echo json_encode($summary, JSON_THROW_ON_ERROR).PHP_EOL;
}

function fixtureSummary(): array
{
    return [
        'clients' => DB::table('clients')->count(),
        'users' => DB::table('users')->count(),
        'migrations' => DB::table('migrations')->count(),
        'physical_units' => (int) DB::table('stock_pallets')->sum('quantity_units'),
        'reserved_units' => (int) DB::table('stock_reservations')->sum('remaining_units'),
        'orders' => DB::table('merchandise_requests')->count(),
        'receipt_documents' => DB::table('goods_receipts')->whereNotNull('document_path')->count(),
        'movements' => DB::table('inventory_movements')->count(),
        'audit' => DB::table('audit_logs')->count(),
        'billing_operations' => DB::table('billing_operations')->count(),
    ];
}

function requireExpectedHistory(array $summary): void
{
    requireLab($summary['clients'] === 2 && $summary['receipt_documents'] === 2 && $summary['movements'] === 2
        && $summary['physical_units'] === 24 && $summary['reserved_units'] === 9 && $summary['billing_operations'] === 1,
        'El conjunto sintético no coincide con los dos titulares y la historia esperada');
}

function verifyRecovery(): void
{
    $summary = fixtureSummary();
    requireExpectedHistory($summary);
    requireLab(! config('integrations.lab_enabled') && ! config('training.enabled'), 'Arranque con un módulo de laboratorio activo');
    $connection = IntegrationConnection::query()->where('name', 'LAB-OM002')->sole();
    requireLab($connection->webhook_secret === TEST_WEBHOOK, 'No se pudo descifrar el campo ficticio con la clave separada de pruebas');
    $kernel = app(HttpKernel::class);
    $health = Request::create('http://127.0.0.1/up');
    $response = $kernel->handle($health);
    requireLab($response->getStatusCode() === 200, 'Falló /up al arrancar sobre la copia restaurada');
    $kernel->terminate($health, $response);
    $documents = app(GoodsReceiptDocumentStorage::class);
    $receipts = GoodsReceipt::query()->whereNotNull('document_path')->orderBy('receipt_number')->get()->values();
    DB::beginTransaction();
    try {
        foreach ($receipts as $receipt) {
            $customer = User::query()->where('client_id', $receipt->client_id)->sole();
            requireLab(Hash::check(TEST_PASSWORD, $customer->password), 'Cambió el hash de una cuenta ficticia');
            Auth::guard('web')->setUser($customer);
            $url = route('client-goods-receipts.download', $receipt, false);
            $request = Request::create('http://127.0.0.1'.$url);
            $response = $kernel->handle($request);
            requireLab($response instanceof StreamedResponse && $response->getStatusCode() === 200, 'Fallo en la descarga autorizada');
            ob_start();
            try {
                $response->sendContent();
                $contents = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            requireLab(str_starts_with($contents, '%PDF') && $contents === $documents->read($receipt)['contents'], 'La descarga no coincide con su evidencia PDF');
            $kernel->terminate($request, $response);
            $foreign = $receipts->first(fn (GoodsReceipt $other): bool => $other->id !== $receipt->id);
            $denied = Request::create('http://127.0.0.1'.route('client-goods-receipts.download', $foreign, false));
            $denial = $kernel->handle($denied);
            requireLab($denial->getStatusCode() === 403, 'Falló la separación entre titulares');
            $kernel->terminate($denied, $denial);
        }
        $avatar = User::query()->where('email', 'lab-om002-a@example.invalid')->sole();
        requireLab(Storage::disk('public')->exists($avatar->avatar_path), 'No se recuperó el avatar público enlazado');
    } finally {
        DB::rollBack();
    }

    echo json_encode([
        'restored' => $summary, 'health' => 200, 'own_pdf_statuses' => [200, 200],
        'foreign_pdf_statuses' => [403, 403], 'linked_public_avatar' => true,
        'credential_hash_and_encrypted_field' => 'verified_with_synthetic_key',
    ], JSON_THROW_ON_ERROR).PHP_EOL;
}

if ($capture) {
    $snapshot = '/om008-reconciliation/'.($offlineOrigin ? 'stock-reconciliation.ndjson' : 'after.ndjson');
    $output = fopen($snapshot, 'xb');
    requireLab($output !== false, 'El destino de la conciliación no está vacío o no es accesible');
    try {
        StockReconciliation::capture(DB::connection()->getPdo(), 'expanded', $output);
    } finally {
        fclose($output);
    }
} elseif ($seed) {
    sourceFixture();
} else {
    verifyRecovery();
}
