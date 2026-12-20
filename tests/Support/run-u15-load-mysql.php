<?php

use App\Models\Client;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Integrations\IntegrationQueue;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2);
$database = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33715' || getenv('DB_URL')
    || ! preg_match('/\Awms_h4_u15_(?:load|restored(?:_[a-z0-9]{1,12})?)\z/', (string) $database)
    || is_file($root.'/.env') || is_file($root.'/bootstrap/cache/config.php')) {
    fwrite(STDERR, "Se requiere U15Lab.ps1 y su esquema ficticio.\n");
    exit(2);
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
});

function labToken(int $actor): string
{
    return 'wms_lab_'.hash('sha256', 'credential-ficticia-u15-worker-'.$actor);
}

function seedLoad(): void
{
    if (Client::query()->exists()) {
        throw new RuntimeException('El esquema del ensayo debe estar recién migrado y sin clientes');
    }

    $now = now();
    (new RoleSeeder)->run();
    $role = Role::query()->where('slug', Role::ALMACEN)->sole();
    $adminRole = Role::query()->where('slug', Role::ADMINISTRACION)->sole();

    DB::transaction(function () use ($now, $role, $adminRole): void {
        foreach (['NORTE', 'SUR'] as $label) {
            $client = Client::factory()->create(['name' => 'LAB U15 '.$label, 'code' => 'LAB-U15-'.$label]);
            $admin = User::factory()->withRole($adminRole)->for($client)->create(['name' => 'LAB U15 gestor '.$label]);
            $locations = [];
            foreach ([1, 2] as $zone) {
                $warehouse = Warehouse::factory()->for($client)->create([
                    'code' => "LAB-$label-$zone", 'name' => "LAB $label $zone",
                ]);
                foreach (range(1, 12) as $position) {
                    $locations[] = Location::factory()->for($warehouse)->create(['code' => "LAB-B-$position"])->id;
                }
                $operator = User::factory()->withRole($role)->for($client)->create(['name' => "LAB U15 operario $label $zone"]);
                DB::table('operational_task_scopes')->insert([
                    'user_id' => $operator->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
                    'enabled' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
                IntegrationConnection::query()->create([
                    'client_id' => $client->id, 'actor_id' => $admin->id,
                    'name' => "LAB U15 $label $zone", 'token_hash' => hash('sha256', labToken($operator->id)),
                    'webhook_secret' => 'u15-ficticio', 'expires_at' => $now->copy()->addDays(7),
                    'scopes' => ['items.read', 'orders.read', 'orders.write', 'stock.read', 'webhooks.read'],
                    'simulate_failure' => true,
                ]);
            }

            $common = ['client_id' => $client->id, 'created_at' => $now, 'updated_at' => $now];
            $stock = [];
            foreach (range(1, 400) as $number) {
                $sku = sprintf('LAB-%s-%04d', $label, $number);
                $item = DB::table('items')->insertGetId($common + [
                    'sku' => $sku, 'description' => 'Artículo ficticio '.$sku, 'lot_key' => '',
                    'units_per_pallet' => 100, 'merchandise_management_mode' => 'units', 'status' => 'active', 'active' => true,
                ]);
                foreach (range(1, 10) as $batch) {
                    $stock[] = $common + [
                        'item_id' => $item, 'location_id' => $locations[($number + $batch) % count($locations)],
                        'lot' => 'LAB-L'.$batch, 'pallet_code' => "$sku-P$batch", 'quantity_units' => 100,
                        'units_per_pallet' => 100, 'full_pallets' => 1, 'warehouse_pallets' => 1,
                        'status' => 'available', 'active' => true, 'received_at' => $now->toDateString(),
                    ];
                }
            }
            foreach (array_chunk($stock, 250) as $rows) {
                DB::table('stock_pallets')->insert($rows);
            }
            foreach (range(1, 600) as $number) {
                $order = DB::table('merchandise_requests')->insertGetId($common + [
                    'requested_by' => $admin->id, 'status' => 'pending', 'service_level' => 'standard_24h',
                    'delivery_reference' => sprintf('LAB-%s-%04d', $label, $number), 'requested_date' => $now->toDateString(),
                ]);
                DB::table('merchandise_request_lines')->insert([
                    'merchandise_request_id' => $order, 'item_id' => $item,
                    'requested_pallets' => 0, 'requested_units' => 10, 'units_per_pallet' => 100,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    });
    pendingOrder();
    Storage::disk('local')->put('u15-evidencias/control.txt', "Evidencia ficticia U15\n");
}

function pendingOrder(): IntegrationOperation
{
    $connection = IntegrationConnection::query()->oldest('id')->firstOrFail();
    $item = DB::table('items')->where('client_id', $connection->client_id)->min('id');

    return app(IntegrationQueue::class)->enqueue($connection, IntegrationOperation::ORDER, 'u15-restart', 'u15-restart', [
        'service_level' => 'standard_24h', 'notes' => 'Ensayo U15 restaurado',
        'lines' => [['item_id' => $item, 'line_type' => 'unit', 'quantity' => 12, 'stock_pallet_id' => null, 'stock_peak_index' => null]],
    ]);
}

function assertRecovered(): void
{
    $operation = pendingOrder();
    $expectedClient = $operation->connection->client_id;
    $orders = DB::table('merchandise_requests')->where('notes', 'Ensayo U15 restaurado')->get();
    $webhook = $operation->connection->operations()->where('kind', IntegrationOperation::WEBHOOK)->sole();
    if ($operation->status !== IntegrationOperation::SUCCEEDED || $operation->attempts !== 1
        || $orders->count() !== 1 || (int) $orders->first()->id !== (int) $operation->order_id
        || (int) $orders->first()->client_id !== $expectedClient
        || $webhook->status !== IntegrationOperation::SUCCEEDED || $webhook->attempts !== 2
        || DB::table('inventory_movements')->exists()) {
        throw new RuntimeException('Falló la recuperación idempotente del pedido o del webhook');
    }
    echo "Pedido único (1 intento), webhook único (2 intentos) y cero movimientos.\n";
}

function snapshot(): array
{
    $tables = ['clients', 'warehouses', 'locations', 'users', 'items', 'stock_pallets',
        'merchandise_requests', 'merchandise_request_lines', 'integration_connections', 'integration_operations', 'migrations'];
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return ['schema' => $counts, 'stock_units' => (int) DB::table('stock_pallets')->sum('quantity_units'),
        'document_sha256' => hash('sha256', Storage::disk('local')->get('u15-evidencias/control.txt'))];
}

function runWorker(int $actorId, int $repetitions): void
{
    $actor = User::query()->findOrFail($actorId);
    $item = DB::table('items')->where('client_id', $actor->client_id)->orderBy('id')->first();
    $api = ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.labToken($actorId)];
    $targets = [
        'api.catalogo' => ['/api/v1/items?limit=40', $api, 'data'],
        'api.existencias' => ["/api/v1/stock/$item->id", $api, 'units'],
        'api.pedidos' => ['/api/v1/orders?limit=40', $api, 'data'],
        'web.stock' => ['/stock', [], 'Stock actual'],
        'web.busqueda' => ['/stock?search='.urlencode($item->sku), [], $item->sku],
        'web.pedidos' => [route('merchandise-requests.index', absolute: false), [], 'LAB-'],
    ];
    $samples = [];
    $queries = 0;
    DB::listen(static function (QueryExecuted $event) use (&$queries): void {
        $queries++;
    });
    $kernel = app(HttpKernel::class);
    foreach (range(0, $repetitions) as $iteration) {
        foreach ($targets as $name => [$path, $headers, $expected]) {
            if ($headers === []) {
                Auth::guard('web')->setUser($actor);
            }
            $request = Request::create('http://127.0.0.1:18775'.$path, server: $headers);
            $queries = 0;
            $start = hrtime(true);
            $response = $kernel->handle($request);
            $body = $response->getContent();
            $kernel->terminate($request, $response);
            $milliseconds = (hrtime(true) - $start) / 1e6;
            if ($iteration > 0) {
                $ok = is_string($body) && ($headers === []
                    ? str_contains($body, $expected)
                    : array_key_exists($expected, json_decode($body, true) ?? []));
                $samples[$name][] = [$milliseconds, $response->getStatusCode(), $ok, $queries];
            }
        }
    }

    echo json_encode(['samples' => $samples, 'peak_php_bytes' => memory_get_peak_usage(true)], JSON_THROW_ON_ERROR);
}

function profile(string $root, int $repetitions): void
{
    $operators = User::query()->where('name', 'like', 'LAB U15 operario %')->orderBy('id')->pluck('id');
    if ($operators->count() !== 4) {
        throw new RuntimeException('Se requieren los cuatro operarios del conjunto sintético');
    }
    $workers = [];
    $started = hrtime(true);
    foreach ($operators as $operator) {
        $compiled = storage_path('framework/u15-views-'.$operator);
        if (! is_dir($compiled) && ! mkdir($compiled, 0777, true) && ! is_dir($compiled)) {
            throw new RuntimeException('No se pudo aislar la caché Blade del operario '.$operator);
        }
        $worker = new Process([PHP_BINARY, __FILE__, 'worker', (string) $operator, (string) $repetitions], $root, [
            'VIEW_COMPILED_PATH' => $compiled,
        ], timeout: 300);
        $worker->start();
        $workers[] = $worker;
    }

    $results = [];
    $memory = [];
    try {
        foreach ($workers as $worker) {
            $worker->wait();
            if (! $worker->isSuccessful()) {
                throw new RuntimeException($worker->getErrorOutput());
            }
            $report = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $memory[] = $report['peak_php_bytes'];
            foreach ($report['samples'] as $name => $samples) {
                $results[$name] = [...($results[$name] ?? []), ...$samples];
            }
        }
    } finally {
        foreach ($workers as $worker) {
            $worker->stop();
        }
    }

    $summary = [];
    foreach ($results as $name => $samples) {
        $times = array_column($samples, 0);
        sort($times);
        $count = count($times);
        $errors = [];
        foreach ($samples as [, $status, $validContent]) {
            if ($status !== 200 || ! $validContent) {
                $reason = $status === 200 ? '200 contenido inesperado' : (string) $status;
                $errors[$reason] = ($errors[$reason] ?? 0) + 1;
            }
        }
        $summary[$name] = [
            'n' => $count, 'errors' => $errors,
            'queries_min' => min(array_column($samples, 3)), 'queries_max' => max(array_column($samples, 3)),
            'p50_ms' => round($times[(int) ceil($count * 0.50) - 1], 2),
            'p95_ms' => round($times[(int) ceil($count * 0.95) - 1], 2),
            'max_ms' => round(max($times), 2),
        ];
    }
    echo json_encode([
        'workers' => $operators->count(), 'wall_s' => round((hrtime(true) - $started) / 1e9, 2),
        'peak_php_mib' => array_map(fn (int $bytes): float => round($bytes / 1048576, 2), $memory),
        'endpoints' => $summary,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    if (array_filter(array_column($summary, 'errors'))) {
        exit(1);
    }
}

match ($argv[1] ?? null) {
    'seed' => seedLoad(),
    'snapshot' => print json_encode(snapshot(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL,
    'assert-recovered' => assertRecovered(),
    'profile' => profile($root, max(1, min(20, (int) ($argv[2] ?? 20)))),
    'worker' => runWorker((int) $argv[2], (int) $argv[3]),
    default => throw new InvalidArgumentException('Usa seed, snapshot o profile'),
};
