<?php

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Search\GlobalSearch;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = config('database.connections.mysql');
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || $db['host'] !== '127.0.0.1' || (int) $db['port'] !== 33308
    || ! in_array($db['database'], ['u02_e_lab', 'u02_e_volume'], true) || filled($db['url']) || filled($db['prefix'])
    || $app->configurationIsCached() || Client::query()->exists()) {
    throw new RuntimeException('Este benchmark requiere un esquema ficticio vacío en 127.0.0.1:33308.');
}

function insertRows(string $table, array $prototype, int $count, Closure $attributes): void
{
    unset($prototype['id']);
    foreach (array_chunk(range(1, $count), 300) as $chunk) {
        DB::table($table)->insert(array_map(fn (int $i): array => array_replace($prototype, $attributes($i)), $chunk));
    }
}

(new RoleSeeder)->run();
$users = [];
foreach (Role::defaults() as $role) {
    $users[$role['slug']] = User::factory()->withRole(Role::whereSlug($role['slug'])->firstOrFail())->create();
}
Storage::fake('local');
Storage::fake('public');
Storage::disk('local')->put('u02-e-bench/fixture.pdf', '%PDF-1.4 fixture only');

for ($company = 1; $company <= 8; $company++) {
    $client = Client::factory()->create(['code' => "E-$company", 'name' => "BENCH Empresa $company"]);
    $companyTerm = "EMP$company";
    if ($company === 1) {
        $users[Role::CLIENTE]->update(['client_id' => $client->id]);
    }
    $item = Item::factory()->for($client)->create(['sku' => "$companyTerm-ORIGEN"]);
    insertRows('items', $item->getAttributes(), 1500, fn (int $i): array => [
        'sku' => "$companyTerm-ART-$i", 'description' => $i % 5 === 0 ? 'BENCH catálogo común' : "Descripción $i",
    ]);
    $ids = Item::where('client_id', $client->id)->orderBy('id')->pluck('id')->all();
    $stock = StockPallet::factory()->for($item)->create(['client_id' => $client->id, 'lot' => "$companyTerm-INICIAL"]);
    insertRows('stock_pallets', $stock->getAttributes(), 4500, fn (int $i): array => [
        'item_id' => $ids[$i % count($ids)], 'lot' => $i % 5 === 0 ? 'BENCH-LOTE-'.($i % 150) : "$companyTerm-LOT-$i",
    ]);

    $warehouse = Warehouse::factory()->for($client)->create(['code' => "N-$company"]);
    $location = Location::factory()->for($warehouse)->create(['code' => "$companyTerm-INICIAL"]);
    insertRows('locations', $location->getAttributes(), 400, fn (int $i): array => [
        'code' => "$companyTerm-UB-$i", 'name' => $i % 5 === 0 ? 'BENCH pasillo' : "Pasillo $i",
    ]);

    $order = MerchandiseRequest::factory()->for($client)->create(['delivery_reference' => "$companyTerm-ORIGEN"]);
    insertRows('merchandise_requests', $order->getAttributes(), 1200, fn (int $i): array => [
        'delivery_reference' => $i % 5 === 0 ? "BENCH-PED-$i" : "$companyTerm-PED-$i",
    ]);

    $orderIds = MerchandiseRequest::where('client_id', $client->id)->orderBy('id')->pluck('id')->all();
    $orderLine = MerchandiseRequestLine::factory()->for($order)->for($item)->create(['lot' => "$companyTerm-ORIGEN"]);
    insertRows('merchandise_request_lines', $orderLine->getAttributes(), 2400, fn (int $i): array => [
        'merchandise_request_id' => $orderIds[1 + intdiv($i - 1, 2)],
        'item_id' => $ids[$i % count($ids)],
        'lot' => $i % 7 === 0 ? 'BENCH-LINEA' : "$companyTerm-LINEA-$i",
    ]);

    $receipt = GoodsReceipt::factory()->for($client)->create([
        'external_document_number' => "$companyTerm-ORIGEN", 'document_path' => 'u02-e-bench/fixture.pdf',
    ]);
    insertRows('goods_receipts', $receipt->getAttributes(), 400, fn (int $i): array => [
        'external_document_number' => $i % 5 === 0 ? "BENCH-ALB-$i" : "$companyTerm-ALB-$i",
    ]);

    $dispatch = GoodsDispatch::factory()->for($client)->for($order)->create([
        'dispatch_number' => "$companyTerm-SAL-BASE", 'status' => GoodsDispatch::STATUS_SENT,
    ]);
    insertRows('goods_dispatches', $dispatch->getAttributes(), 300, fn (int $i): array => [
        'dispatch_number' => $i % 5 === 0 ? "BENCH-SAL-$company-$i" : "$companyTerm-SAL-$i",
    ]);
    $dispatchIds = GoodsDispatch::where('client_id', $client->id)->whereKeyNot($dispatch->id)->orderBy('id')->pluck('id')->all();
    $line = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->create(['loaded_pallets' => 1, 'confirmed_at' => now()]);
    insertRows('goods_dispatch_lines', $line->getAttributes(), 300, fn (int $i): array => [
        'goods_dispatch_id' => $dispatchIds[$i - 1],
    ]);
}

$service = app(GlobalSearch::class);
$summary = [
    'server' => DB::selectOne('SELECT VERSION() AS version, @@sql_mode AS sql_mode'),
    'counts' => [],
    'method' => 'Servicio GlobalSearch, 2 calentamientos y 15 muestras por rol y término; hrtime, localhost, sin HTTP ni debounce. p95 de rango más cercano.',
    'samples' => [],
    'plans' => [],
];
foreach (['clients', 'items', 'stock_pallets', 'locations', 'merchandise_requests', 'merchandise_request_lines', 'goods_receipts', 'goods_dispatches', 'goods_dispatch_lines'] as $table) {
    $summary['counts'][$table] = DB::table($table)->count();
}
foreach ($users as $role => $user) {
    foreach (['BENCH', 'EMP1-ART-1', 'AUSENTE-9XZ'] as $term) {
        $ms = [];
        $counts = [];
        DB::enableQueryLog();
        for ($round = 0; $round < 17; $round++) {
            DB::flushQueryLog();
            $start = hrtime(true);
            $groups = $service->groups($term, $user);
            $elapsed = (hrtime(true) - $start) / 1e6;
            if ($round >= 2) {
                $ms[] = $elapsed;
                $counts[] = count(DB::getQueryLog());
            }
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        sort($ms);
        $summary['samples'][] = [
            'role' => $role, 'term' => $term, 'p50_ms' => round($ms[7], 2),
            'p95_ms' => round($ms[14], 2), 'queries' => [min($counts), max($counts)],
            'groups' => array_column($groups, 'key'),
        ];

        if ($term === 'BENCH' && in_array($role, [Role::CLIENTE, Role::ADMINISTRACION], true)) {
            foreach ($queries as $query) {
                if (preg_match('/\bfrom \x60(items|stock_pallets|locations|clients|merchandise_requests|goods_receipts|goods_dispatches)\x60/i', $query['query'], $match) !== 1) {
                    continue;
                }
                $plan = DB::select('EXPLAIN '.$query['query'], $query['bindings']);
                $summary['plans'][$role][$match[1]] = array_map(fn ($row): array => [
                    'table' => $row->table, 'type' => $row->type, 'key' => $row->key,
                    'rows' => (int) $row->rows, 'extra' => $row->Extra,
                ], $plan);
            }
        }
    }
}

echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
