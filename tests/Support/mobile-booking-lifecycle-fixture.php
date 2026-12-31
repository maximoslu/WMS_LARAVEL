<?php

declare(strict_types=1);

use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\MobileBookingLifecycleFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$phase = getenv('WMS_MOBILE_GROUP_BOOKING_LIFECYCLE_PHASE');
$action = $argv[1] ?? '';

if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($action, ['seed', 'deliver', 'audit', 'close'], true)
    || ($action === 'deliver' && $phase !== 'write-passed') || ($action === 'audit' && $phase !== 'read-passed')
    || getenv('WMS_MOBILE_GROUP_BOOKING_LIFECYCLE') !== 'true'
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $fixture = new MobileBookingLifecycleFixture($cohort);
    if (config('mobile.variant') !== 'grouped' || config('mobile.booking_approval') !== true
        || config('mobile.booking_planning') !== true || config('mobile.portal_booking_submission') !== true
        || config('mobile.portal_booking_notices_read') !== true
        || config('mail.default') !== 'array' || config('google-calendar.enabled') !== false
        || ! $fixture->usesDedicatedQueue() || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $baseline = [];
    $date = '';
    if (in_array($action, ['deliver', 'audit'], true)) {
        $baseline = json_decode((string) getenv('WMS_MOBILE_GROUP_BOOKING_LIFECYCLE_BASELINE'), true, flags: JSON_THROW_ON_ERROR);
        $date = (string) getenv('WMS_MOBILE_GROUP_BOOKING_LIFECYCLE_DATE');
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) || ! is_array($baseline) || $baseline === []) {
            exit(65);
        }
    }
    if ($action === 'audit') {
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    }
    $result = match ($action) {
        'seed' => $fixture->seed(),
        'deliver' => $fixture->deliver($baseline, $date),
        'audit' => DB::transaction(fn (): array => $fixture->audit($baseline, $date, true)),
        'close' => $fixture->close(),
    };

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $exception) {
    $reason = $exception::class === RuntimeException::class && str_starts_with($exception->getMessage(), 'Controles del ciclo de Agenda:')
        ? $exception->getMessage() : $exception::class;
    fwrite(STDERR, 'Falló la cohorte sintética de Agenda en fase '.$action.' ['.$reason.']'.PHP_EOL);
    exit(1);
}
