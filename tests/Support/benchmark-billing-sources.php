<?php

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Services\DailyOperations\BillingSources;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\LogisticsBillingFixture;

$run = getenv('WMS_C003C_RUN');
$database = getenv('WMS_C003C_DATABASE');
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || ! $run
    || ! preg_match('/^wms_recovery_c003c_[0-9a-f]{12}$/D', $database ?: '')
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33320') {
    throw new RuntimeException('Este ensayo exige un esquema temporal de CENTRAL-003C.');
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$baseline = $argv[1] ?? '';
$baseSha = '550790ebea15f2d174267848a96967ca5aafcf13';
$blobs = [
    'BillingSources.php' => '700dd1a8748d0fd0e6f0ae541a882397b782b436',
    'DailyOperationTotalsService.php' => 'faad7cd631e94d50a4c1aa0d28e93dd58fa00281',
];
foreach ($blobs as $file => $blob) {
    $source = $baseline.'/app/Services/DailyOperations/'.$file;
    $contents = is_file($source) ? file_get_contents($source) : false;
    if ($contents === false || sha1('blob '.strlen($contents)."\0".$contents) !== $blob) {
        throw new RuntimeException("La clase de referencia $file difiere de $baseSha.");
    }
    if (($argv[2] ?? null) === 'baseline') {
        require $source;
    }
}

$app = require $run.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
});
$start = LogisticsBillingFixture::MONTH.'-01';

if (isset($argv[2])) {
    $connection = DB::connection();
    $connection->getPdo();
    $connection->flushQueryLog();
    $connection->enableQueryLog();
    $t0 = hrtime(true);
    $rows = iterator_to_array(app(BillingSources::class)->operations((int) $argv[3], $start, $start), false);
    $duration = (hrtime(true) - $t0) / 1e6;
    $queries = $connection->getQueryLog();
    $connection->disableQueryLog();
    echo json_encode([
        'ms' => $duration,
        'queries' => count($queries),
        'ledger_queries' => count(array_filter($queries, fn ($query) => str_contains($query['query'], 'inventory_movements'))),
        'rows' => $rows,
    ], JSON_THROW_ON_ERROR);
    exit;
}

function recordMovement(Model $source, ?Model $line, string $kind, string $delta, string $time, bool $historicCasing = false): void
{
    DB::table('inventory_movements')->insert([
        'uuid' => (string) Str::uuid(),
        'correlation_id' => (string) Str::uuid(),
        'idempotency_key' => 'bench-'.Str::uuid(),
        'client_id' => $source->client_id,
        'movement_type' => $kind,
        'source_type' => $source->getMorphClass(),
        'source_id' => $source->id,
        'source_line_type' => $historicCasing ? strtoupper($line->getMorphClass()) : $line?->getMorphClass(),
        'source_line_id' => $line?->id,
        'units_delta' => 0,
        'warehouse_pallets_delta' => $delta,
        'effective_at' => $time,
        'recorded_at' => $time,
    ]);
}

$population = 160;
$client = DB::transaction(function () use ($population): int {
    ['client' => $client, 'admin' => $admin, 'records' => $records, 'receipt' => $realReceipt] = LogisticsBillingFixture::make();
    $item = $realReceipt->lines()->firstOrFail()->item;
    $location = $records['LOTE-P']['location'];

    for ($index = 1; $index <= $population; $index++) {
        $date = sprintf('2026-11-%02d', 1 + ($index % 30));
        $early = $date.' 08:00:00';
        $late = $date.' 10:00:00';
        $receipt = GoodsReceipt::factory()->for($client)->create([
            'receipt_number' => "ENSAYO-ENT-$index",
            'status' => GoodsReceipt::STATUS_CONFIRMED,
            'received_at' => $date,
            'created_by' => $admin->id,
        ]);
        $receiptLines = GoodsReceiptLine::factory()->for($receipt)->for($item)->for($location)->count(3)->create([
            'sku' => $item->sku, 'quantity_units' => 100, 'units_per_pallet' => 100, 'pallet_count' => 1, 'pico_units' => 0,
        ]);
        foreach ($receiptLines as $key => $line) {
            recordMovement($receipt, $line, InventoryMovement::RECEIPT, '5.00', $early);
            recordMovement($receipt, $line, InventoryMovement::RECEIPT, '2.50', $late, $key === 0);
        }

        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'dispatch_number' => "ENSAYO-SAL-$index",
            'status' => GoodsDispatch::STATUS_SENT,
            'sent_at' => $late,
            'created_by' => $admin->id,
        ]);
        $dispatchLines = GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->for($item)->count(2)->create([
            'sku' => $item->sku, 'units_per_pallet' => 100, 'pallets' => 1, 'requested_units' => 100,
            'requested_pallets' => 1, 'loaded_pallets' => 1, 'loaded_peaks' => 0, 'loaded_partial_units' => 0,
        ]);
        foreach ($dispatchLines as $key => $line) {
            recordMovement($dispatch, $line, InventoryMovement::DISPATCH, '-3.75', $early);
            recordMovement($dispatch, $line, InventoryMovement::DISPATCH, '1.25', $late, $key === 0);
        }
        recordMovement($dispatch, null, InventoryMovement::DISPATCH, '-0.50', $late);
    }

    return $client->id;
});

function measure(string $version, string $baseline, int $client): array
{
    $process = new Process([PHP_BINARY, __FILE__, $baseline, $version, (string) $client], timeout: 45);
    $process->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

function stats(array $runs): array
{
    $times = array_column($runs, 'ms');
    sort($times, SORT_NUMERIC);
    $n = count($times);

    return [
        'n' => $n,
        'median_ms' => round(($times[intdiv($n - 1, 2)] + $times[intdiv($n, 2)]) / 2, 3),
        'p95_ms' => $n >= 20 ? round($times[(int) ceil($n * 0.95) - 1], 3) : null,
        'min_ms' => round($times[0], 3),
        'max_ms' => round($times[$n - 1], 3),
        'queries' => array_values(array_unique(array_column($runs, 'queries'))),
        'ledger_queries' => array_values(array_unique(array_column($runs, 'ledger_queries'))),
        'raw_ms' => array_column($runs, 'ms'),
    ];
}

$reference = measure('baseline', $baseline, $client)['rows'];
if (count($reference) !== $population * 2 + 34 || measure('candidate', $baseline, $client)['rows'] !== $reference) {
    throw new RuntimeException('El resultado exacto del calentamiento difiere.');
}

$samples = ['baseline' => [], 'candidate' => []];
$errors = [];
for ($pair = 1; $pair <= 20; $pair++) {
    $sequence = $pair % 2 === 1 ? ['baseline', 'candidate'] : ['candidate', 'baseline'];
    foreach ($sequence as $version) {
        try {
            $sample = measure($version, $baseline, $client);
            if ($sample['rows'] !== $reference) {
                throw new RuntimeException('Resultado distinto de la referencia.');
            }
            unset($sample['rows']);
            $samples[$version][] = $sample;
        } catch (Throwable $exception) {
            $errors[] = ['pair' => $pair, 'version' => $version, 'type' => $exception::class];
        }
    }
}

$result = [
    'baseline_sha' => $baseSha,
    'database_engine' => DB::selectOne('SELECT VERSION() AS version')->version,
    'added_receipts' => $population,
    'added_dispatches' => $population,
    'added_ledger_entries' => $population * 11,
    'exact_rows' => count($reference),
    'exact_sha256' => hash('sha256', json_encode($reference, JSON_THROW_ON_ERROR)),
    'errors' => $errors,
];
foreach ($samples as $version => $runs) {
    $result[$version] = $runs === [] ? null : stats($runs);
}
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
exit($errors === [] ? 0 : 1);
