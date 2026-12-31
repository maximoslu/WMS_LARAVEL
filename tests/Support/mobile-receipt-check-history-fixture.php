<?php

declare(strict_types=1);

use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\MobileReceiptCheckHistoryFixture;
use Tests\Support\MobileReceiptTaskCreationAuditException;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$action = $argv[1] ?? '';
if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($action, ['seed', 'audit', 'close'], true)
    || getenv('WMS_MOBILE_LAB_RECEIPT_CHECK_HISTORY') !== 'true'
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $fixture = new MobileReceiptCheckHistoryFixture($cohort);
    if (config('mobile.variant') !== 'grouped' || config('mobile.receipt_check_history') !== true
        || config('mail.default') !== 'array' || config('google-calendar.enabled') !== false
        || config('queue.default') !== 'database' || config('queue.connections.database.connection') !== config('database.default')
        || config('queue.connections.database.table') !== 'jobs' || config('queue.connections.database.queue') !== $fixture->queueName()
        || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $password = '';
    if ($action === 'seed') {
        $credentialFile = getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_HISTORY_FIXTURE_FILE');
        if (! is_string($credentialFile) || basename($credentialFile) !== 'fixture-password.txt' || ! is_file($credentialFile) || is_link($credentialFile)) {
            exit(65);
        }
        $contents = file_get_contents($credentialFile, length: 1025);
        if ($contents === false || strlen($contents) > 1024 || trim($contents) === '') {
            exit(65);
        }
        $password = trim($contents);
        unset($contents);
    }
    if ($action === 'audit') {
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    }
    $result = match ($action) {
        'seed' => $fixture->seed($password),
        'audit' => DB::transaction(fn (): array => $fixture->audit(
            json_decode((string) getenv('WMS_MOBILE_GROUP_RECEIPT_CHECK_HISTORY_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
        )),
        'close' => $fixture->close(),
    };

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (MobileReceiptTaskCreationAuditException $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Falló la cohorte sintética de historial documental ['.get_class($exception).'] en fase '.$action.PHP_EOL);
    exit(1);
}
