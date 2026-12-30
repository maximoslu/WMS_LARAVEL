<?php

use App\Jobs\ProcessGoodsReceiptDocumentNotificationsJob;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptDocumentCapture;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptDraftDocuments;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2);
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33505'
    || getenv('DB_DATABASE') !== 'wms_om0202_inc005' || getenv('DB_USERNAME') !== 'wms_inc005'
    || getenv('DB_URL') || getenv('DB_SOCKET') || getenv('APP_CONFIG_CACHE') || is_file($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige el MySQL aislado de INC-005.');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.inc005-race');
$app->make(Kernel::class)->bootstrap();
Bus::fake([ProcessGoodsReceiptDocumentNotificationsJob::class]);
Http::preventStrayRequests();

function receive(User $actor, string $token, string $content): int
{
    $path = tempnam(sys_get_temp_dir(), 'wms-captura-');
    if ($path === false) {
        throw new RuntimeException('No se pudo preparar el albarán ficticio.');
    }
    try {
        file_put_contents($path, "%PDF-1.4\n% $content\n%%EOF", LOCK_EX);
        $file = new UploadedFile($path, 'carrera-qa.pdf', 'application/pdf', test: true);
        app(GoodsReceiptDraftDocuments::class)->receive($actor, $token, [$file]);

        return 200;
    } catch (HttpExceptionInterface $exception) {
        return $exception->getStatusCode();
    } finally {
        unlink($path);
    }
}

if (($argv[1] ?? null) === 'worker') {
    $payload = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $actor = User::query()->findOrFail($payload['actor']);
    echo json_encode(['status' => receive($actor, $payload['token'], $payload['document'])], JSON_THROW_ON_ERROR);
    exit;
}

$app->make(RoleSeeder::class)->run();
$client = Client::factory()->create();
$actor = User::factory()->create(['active' => true, 'client_id' => $client->id,
    'role_id' => Role::query()->where('slug', Role::ALMACEN)->value('id')]);
$receipt = GoodsReceipt::factory()->for($client)->create(['created_by' => $actor->id, 'status' => GoodsReceipt::STATUS_DRAFT]);
$documents = app(GoodsReceiptDraftDocuments::class);
$token = $documents->start($actor, $receipt, GoodsReceiptDraftDocuments::revision($receipt))['token'];
$before = Storage::disk('local')->files('goods-receipts');
$workers = collect(['principal', 'distinto'])->map(static function (string $content) use ($actor, $token, $root): Process {
    $payload = ['actor' => $actor->id, 'token' => $token, 'document' => $content];

    return new Process([PHP_BINARY, __FILE__, 'worker'], $root, input: json_encode($payload, JSON_THROW_ON_ERROR), timeout: 25);
});

try {
    DB::transaction(function () use ($actor, $token, $workers): void {
        if (receive($actor, $token, 'principal') !== 200) {
            throw new RuntimeException('El primer envío no pudo guardar el albarán ficticio.');
        }
        $workers->each(static fn (Process $worker) => $worker->start());
        $deadline = microtime(true) + 10;
        do {
            $waiting = (int) DB::scalar(<<<'SQL'
                SELECT COUNT(*)
                FROM performance_schema.data_lock_waits AS waits
                JOIN performance_schema.threads AS holder ON holder.THREAD_ID = waits.BLOCKING_THREAD_ID
                JOIN performance_schema.data_locks AS requested ON requested.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID
                WHERE holder.PROCESSLIST_ID = CONNECTION_ID() AND requested.OBJECT_SCHEMA = DATABASE()
                  AND requested.OBJECT_NAME = 'goods_receipts' AND requested.LOCK_TYPE = 'RECORD'
                SQL);
            if ($waiting >= 2) {
                return;
            }
            usleep(25000);
        } while (microtime(true) < $deadline && $workers->every(static fn (Process $worker): bool => $worker->isRunning()));

        throw new RuntimeException('No se observó la espera de ambos envíos concurrentes.');
    });

    $statuses = $workers->map(static function (Process $worker): int {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException('Un proceso de captura no completó la comprobación.');
        }

        return json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR)['status'];
    })->all();
    $receipt->refresh();
    $remaining = array_values(array_diff(Storage::disk('local')->files('goods-receipts'), $before));
    if ($statuses !== [200, 409] || $remaining !== [$receipt->document_path]
        || ! GoodsReceiptDocumentCapture::query()->where('goods_receipt_id', $receipt->id)->sole()->completed_at
        || DB::table('inventory_movements')->where('client_id', $client->id)->exists()
        || DB::table('stock_pallets')->where('client_id', $client->id)->exists()) {
        throw new RuntimeException('La carrera no conservó una única captura y el saldo intacto.');
    }
    Bus::assertNotDispatched(ProcessGoodsReceiptDocumentNotificationsJob::class);
    echo 'INC-005 MySQL. Dos envíos esperaron el bloqueo del borrador. Reintento 200, contenido distinto 409 y un documento privado sin movimientos.', PHP_EOL;
} finally {
    $workers->each(static fn (Process $worker) => $worker->stop());
}
