<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\MobilePortalIncidentCaseLabFixture;
use Tests\Support\MobilePortalIncidentCaseReadAuditException;
use Tests\Support\MobilePortalIncidentCaseReadFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$action = $argv[1] ?? '';
$reading = getenv('WMS_MOBILE_LAB_PORTAL_CASES_READ') === 'true';
$readingAttachments = getenv('WMS_MOBILE_LAB_PORTAL_CASE_ATTACHMENTS_READ') === 'true';
$creating = getenv('WMS_MOBILE_LAB_PORTAL_INCIDENT_CASES') === 'true';
$replying = getenv('WMS_MOBILE_LAB_PORTAL_CASE_REPLY') === 'true';
if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($action, ['seed', 'audit', 'close'], true)
    || $reading === $creating || ($replying && ! $reading)
    || ($readingAttachments && (! $reading || $replying))
    || getenv('WMS_CLIENT_PORTAL_SELF_SERVICE_ENABLED') !== 'true'
    || getenv('WMS_CLIENT_PORTAL_SELF_SERVICE_PILOT_ONLY') !== 'true'
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (config('mobile.variant') !== 'grouped' || config('mobile.portal_incident_cases') !== $creating || config('mobile.portal_cases_read') !== $reading
        || config('mobile.portal_case_reply') !== $replying || config('mobile.portal_case_attachments_read') !== $readingAttachments
        || ! EnsureClientPortalSelfService::enabled() || ! EnsureClientPortalSelfService::pilotMode()
        || config('google-calendar.enabled') !== false || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $fixture = $reading ? new MobilePortalIncidentCaseReadFixture($cohort, reply: $replying) : new MobilePortalIncidentCaseLabFixture($cohort);
    if ($reading && (config('queue.default') !== 'database' || config('queue.connections.database.connection') !== config('database.default')
        || config('queue.connections.database.table') !== 'jobs' || config('queue.connections.database.queue') !== $fixture->queueName())) {
        exit(65);
    }
    if ($action === 'audit') {
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    }
    $previousUpdatedAt = null;
    if ($replying && getenv('WMS_MOBILE_GROUP_PORTAL_CASE_REPLY_BROWSER') === 'true') {
        $previousUpdatedAt = getenv('WMS_MOBILE_GROUP_PORTAL_CASE_REPLY_UPDATED_AT');
        if (! is_string($previousUpdatedAt) || preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $previousUpdatedAt) !== 1) {
            exit(65);
        }
    }
    $result = match ($action) {
        'seed' => $fixture->seed(),
        'audit' => DB::transaction(fn (): array => $reading
            ? $fixture->audit(json_decode((string) getenv('WMS_MOBILE_GROUP_PORTAL_INCIDENT_CASE_READ_BASELINE'), true, flags: JSON_THROW_ON_ERROR), $previousUpdatedAt)
            : $fixture->audit()),
        'close' => $fixture->close(),
    };

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (MobilePortalIncidentCaseReadAuditException $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Falló la cohorte sintética de casos ['.get_class($exception).'] en fase '.$action.PHP_EOL);
    exit(1);
}
