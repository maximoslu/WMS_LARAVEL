<?php

declare(strict_types=1);

use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\MobilePortalOrderCancellationFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$action = $argv[1] ?? '';
if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1
    || ! is_string($server) || preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server) !== 1
    || ! in_array($action, ['seed', 'audit', 'close'], true)
    || getenv('WMS_MOBILE_LAB_PORTAL_ORDER_CANCELLATION') !== 'true'
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $fixture = new MobilePortalOrderCancellationFixture($cohort);
    if (config('mobile.variant') !== 'grouped' || config('mobile.portal_order_cancellation') !== true
        || config('mail.default') !== 'array' || config('google-calendar.enabled') !== false
        || config('queue.default') !== 'database' || config('queue.connections.database.connection') !== config('database.default')
        || config('queue.connections.database.table') !== 'jobs' || config('queue.connections.database.queue') !== $fixture->queueName()
        || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    if ($action === 'audit') {
        $previous = getenv('WMS_MOBILE_GROUP_ORDER_CANCELLATION_UPDATED_AT');
        if (! is_string($previous) || preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $previous) !== 1) {
            exit(65);
        }
        $baseline = json_decode((string) getenv('WMS_MOBILE_GROUP_ORDER_CANCELLATION_BASELINE'), true, flags: JSON_THROW_ON_ERROR);
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $result = DB::transaction(fn (): array => $fixture->audit(
            $baseline, $previous, cancelled: getenv('WMS_MOBILE_GROUP_ORDER_CANCELLATION_BROWSER') === 'true',
        ));
    } else {
        $result = $action === 'seed' ? $fixture->seed() : $fixture->close();
    }

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (UnexpectedValueException $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Falló la cohorte sintética de cancelación en fase '.$action.' ['.get_class($exception).']'.PHP_EOL);
    exit(1);
}
