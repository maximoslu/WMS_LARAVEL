<?php

declare(strict_types=1);

use App\Services\Mobile\MobilePickingShortageReader;
use App\Services\Mobile\MobilePickingShortageReconciliation;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\MobilePickingShortageReconciliationFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$action = $argv[1] ?? '';
$repeat = getenv('WMS_MOBILE_LAB_PICKING_SHORTAGE_REPEAT') === 'true';
$reconcile = getenv('WMS_MOBILE_LAB_PICKING_SHORTAGE_RECONCILE') === 'true';

if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($action, ['seed', 'audit', 'close'], true)
    || $repeat === $reconcile
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $fixture = new MobilePickingShortageReconciliationFixture($cohort, $repeat);
    if (! MobilePickingShortageReconciliation::enabled($repeat) || ! app(MobilePickingShortageReader::class)->enabled()
        || config('mail.default') !== 'array' || config('google-calendar.enabled') !== false
        || ! $fixture->usesDedicatedQueue() || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $result = match ($action) {
        'seed' => $fixture->seed(),
        // StockAvailability takes shared locks when it is called inside this transaction.
        'audit' => DB::transaction(function () use ($fixture, $repeat): array {
            $baseline = json_decode((string) getenv('WMS_MOBILE_GROUP_PICKING_SHORTAGE_RECONCILIATION_BASELINE'), true, flags: JSON_THROW_ON_ERROR);
            $written = getenv('WMS_MOBILE_GROUP_PICKING_SHORTAGE_RECONCILIATION_BROWSER') === 'true';

            return $repeat
                ? $fixture->auditRepeat($baseline, (string) getenv('WMS_MOBILE_GROUP_PICKING_SHORTAGE_PREVIOUS_COUNT'), $written)
                : $fixture->audit($baseline, $written);
        }),
        'close' => $fixture->close(),
    };

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $exception) {
    $reason = $exception::class === RuntimeException::class && str_starts_with($exception->getMessage(), 'Controles de conciliación de faltante:')
        ? $exception->getMessage() : $exception::class;
    $operation = $repeat ? 'repetición de recuento' : 'conciliación';
    fwrite(STDERR, 'Falló la cohorte sintética de '.$operation.' de picking en fase '.$action.' ['.$reason.']'.PHP_EOL);
    exit(1);
}
