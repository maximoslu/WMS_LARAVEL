<?php

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InboundNotice;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\BillingDocuments;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\Integrations\BuyerOperationAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
$demoPassword = getenv('WMS_OM002_DEMO_PASSWORD');

if (PHP_SAPI !== 'cli' || file_exists($root.'/.env') || file_exists($root.'/bootstrap/cache/config.php')
    || getenv('APP_ENV') !== 'local' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33756'
    || getenv('DB_DATABASE') !== 'wms_om002_hilo6_demo' || getenv('DB_URL') || getenv('DB_SOCKET')
    || getenv('MAIL_MAILER') !== 'array' || getenv('QUEUE_CONNECTION') !== 'sync'
    || getenv('WMS_CLIENT_BILLING_ENABLED') !== 'true' || getenv('WMS_BUYER_PORTAL_ENABLED') !== 'true'
    || getenv('WMS_INTEGRATIONS_LAB_ENABLED') !== 'true'
    || ! is_string($demoPassword) || mb_strlen($demoPassword) < 16) {
    throw new RuntimeException('Este ejemplo exige el esquema MySQL aislado de OM-002, banderas locales y una contraseña ficticia de al menos 16 caracteres.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, 'No se pudo preparar la demostración ('.$failure::class.').'.PHP_EOL);

    exit(1);
});

if (DB::connection()->getDatabaseName() !== 'wms_om002_hilo6_demo'
    || Client::query()->exists() || User::query()->exists()) {
    fwrite(STDERR, 'El ejemplo requiere un esquema de demostración vacío.'.PHP_EOL);

    exit(1);
}

$manifest = DB::transaction(function () use ($demoPassword): array {
    (new RoleSeeder)->run();
    $adminRole = Role::query()->where('slug', Role::ADMINISTRACION)->sole();
    $clientRole = Role::query()->where('slug', Role::CLIENTE)->sole();
    $staff = User::factory()->for($adminRole)->create([
        'name' => 'Administración OM-002', 'email' => 'administracion-om002@example.test',
        'password' => $demoPassword,
    ]);
    $warehouse = Warehouse::factory()->create(['code' => 'OM002', 'name' => 'Nave sintética OM-002', 'client_id' => null]);
    $serviceId = DB::table('billing_services')->insertGetId([
        'code' => 'OM002-REETIQ', 'name' => 'Reetiquetado de demostración', 'source' => 'extra', 'unit' => 'hour',
    ]);
    $service = DB::table('billing_services')->find($serviceId);
    $billing = app(LogisticsBilling::class);
    $documents = app(BillingDocuments::class);
    $access = app(BuyerOperationAccess::class);
    $month = '2026-11-01';

    $customers = [
        ['atlas', 'Atlas ficticio', 'A01', '18,75', 5],
        ['litoral', 'Litoral ficticio', 'L01', '13,40', 3],
    ];
    $result = [];
    foreach ($customers as [$slug, $name, $number, $rate, $pallets]) {
        $client = Client::factory()->create([
            'name' => $name, 'code' => 'OM002-'.strtoupper($slug), 'show_stock_total_to_client' => true,
            'merchandise_management_mode' => MerchandiseManagementMode::Pallets,
        ]);
        $holder = User::factory()->for($clientRole)->for($client)->create([
            'name' => 'Titular '.$name, 'email' => $slug.'-om002@example.test',
            'password' => $demoPassword, 'portal_team_manager' => true,
        ]);
        if ($slug === 'atlas') {
            User::factory()->for($clientRole)->for($client)->create([
                'name' => 'Delegada de facturación', 'email' => 'delegada-om002@example.test',
                'password' => $demoPassword, 'portal_permissions' => ['billing'],
            ]);
        }

        $item = Item::factory()->for($client)->create([
            'sku' => 'OM002-'.$number, 'description' => 'Caja sintética '.$number, 'units_per_pallet' => 24,
        ]);
        $location = Location::factory()->for($warehouse)->create(['code' => 'OM002-'.$number]);
        $stock = StockPallet::factory()->for($client)->for($item)->for($location)->create([
            'lot' => 'LOTE-'.$number, 'quantity_units' => $pallets * 24, 'units_per_pallet' => 24,
            'full_pallets' => $pallets, 'warehouse_pallets' => $pallets, 'peaks_count' => 0, 'peak_1' => 0,
        ]);
        $notice = InboundNotice::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'created_by' => $holder->id, 'expected_on' => now()->addDay()->toDateString(),
        ]);
        $notice->lines()->create(['item_id' => $item->id, 'expected_units' => 48]);

        $order = MerchandiseRequest::factory()->for($client)->create([
            'requested_by' => $holder->id, 'status' => MerchandiseRequest::STATUS_SENT, 'service_level' => 'standard_24h',
        ]);
        MerchandiseRequestLine::factory()->for($order, 'merchandiseRequest')->for($item)->create([
            'line_type' => 'pallet', 'lot' => $stock->lot, 'units_per_pallet' => 24,
            'requested_pallets' => 1, 'requested_units' => 24,
        ]);
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'created_by' => $staff->id, 'merchandise_request_id' => $order->id,
            'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now(), 'stock_applied_at' => now(),
        ]);
        $connection = IntegrationConnection::query()->create([
            'client_id' => $client->id, 'actor_id' => $staff->id, 'name' => 'Tienda '.$name,
            'provider' => 'shop_lab', 'store_name' => 'Tienda '.$name, 'store_code' => 'om002-'.$slug,
            'scopes' => ['buyer.grants'], 'token_hash' => hash('sha256', Str::random(50)), 'expires_at' => now()->addDay(),
        ]);
        $reference = 'om002-'.$slug;
        $connection->operations()->create([
            'kind' => IntegrationOperation::ORDER, 'external_id' => $reference, 'status' => IntegrationOperation::SUCCEEDED,
            'request_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('0', 64), 'payload' => [],
            'order_id' => $order->id, 'available_at' => now(),
        ]);

        $billing->addRate($client, $service, [
            'unit' => 'hour', 'valid_from' => $month, 'price' => $rate, 'minimum' => '1,5',
            'round_step' => '0,5', 'surcharge' => '0',
        ], $staff);
        $billing->addExtra($client, $service, [
            'performed_on' => '2026-11-20', 'operation_key' => (string) Str::uuid(),
            'reference' => 'OM002-'.$number, 'quantity' => '1,25', 'evidence' => 'Servicio ficticio OM-002',
        ], $staff);
        $preview = $billing->preview($client, $month);
        $billing->close($client, $month, $preview['review_key'], 'Cierre sintético OM-002', $staff);
        $net = $preview['total'];
        $tax = (int) round($net * .21);
        $documents->register($client, $month, [
            'issuer' => 'EMISOR-FICTICIO', 'external_key' => 'OM002-'.$slug, 'series' => 'OM002', 'number' => $number,
            'issued_on' => '2026-12-01', 'due_on' => '2026-12-31', 'net_cents' => $net, 'tax_cents' => $tax,
            'total_cents' => $net + $tax, 'paid_cents' => 0,
        ], Pdf::loadHTML('<h1>Factura ficticia OM-002</h1><p>'.$name.'</p>')->output(), $staff);
        $documents->share($client, $month, false, true, $staff);
        $documents->share($client, $month, true, true, $staff);

        $result[$slug] = [
            'email' => $holder->email,
            'order' => $reference,
            'shipment' => $dispatch->dispatchNumber(),
            'document' => DB::table('billing_external_documents')->where('client_id', $client->id)->value('public_id'),
            'buyer_code' => $access->issue($connection, $reference, 'comprador-om002-'.$slug, 24, true)['token'],
        ];
    }

    $delivery = Client::factory()->create([
        'name' => 'Delivery ficticio OM-002', 'code' => 'OM002-DELIVERY',
        'merchandise_management_mode' => MerchandiseManagementMode::Pallets,
        'logistics_preparation' => ['rule' => 'round_up', 'allow_fractioning' => false, 'max_difference_units' => 1000],
    ]);

    return ['delivery_client' => $delivery->id, 'buyers' => $result];
});

if (! Storage::disk('local')->put('om002-demo/operaciones.json', json_encode($manifest, JSON_THROW_ON_ERROR))) {
    throw new RuntimeException('No se pudo guardar la guía privada de operaciones de demostración.');
}

fwrite(STDOUT, "Demostración creada. Guía local: storage/app/private/om002-demo/operaciones.json.\n");
