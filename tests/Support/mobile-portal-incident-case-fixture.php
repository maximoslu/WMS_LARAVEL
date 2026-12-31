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
$adminReading = getenv('WMS_MOBILE_LAB_ADMIN_PORTAL_CASES_READ') === 'true';
$staffReplying = getenv('WMS_MOBILE_LAB_ADMIN_PORTAL_CASE_REPLY') === 'true';
$noticeReading = getenv('WMS_MOBILE_LAB_PORTAL_CASE_NOTICES_READ') === 'true';
$caseOpening = getenv('WMS_MOBILE_LAB_PORTAL_CASE_OPENING') === 'true';
$readFixture = $reading || $adminReading;
if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($action, ['seed', 'audit', 'close'], true)
    || $readFixture === $creating || ($replying && ! $reading) || ($adminReading && $reading && ! $staffReplying)
    || ($readingAttachments && (! $reading || $replying))
    || ($staffReplying && (! $adminReading || ! $reading || $replying || $readingAttachments))
    || ($noticeReading && (! $reading || $adminReading || $staffReplying || $replying || $readingAttachments))
    || ($caseOpening && (! $reading || $adminReading || $staffReplying || $replying || $readingAttachments || $noticeReading))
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
        || config('mobile.admin_portal_cases_read') !== $adminReading || config('mobile.admin_portal_case_reply') !== $staffReplying
        || config('mobile.portal_case_notices_read') !== $noticeReading
        || config('mobile.portal_case_opening') !== $caseOpening
        || ! EnsureClientPortalSelfService::enabled() || ! EnsureClientPortalSelfService::pilotMode()
        || config('google-calendar.enabled') !== false || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $fixture = $readFixture ? new MobilePortalIncidentCaseReadFixture(
        $cohort, reply: $replying || $staffReplying, adminRead: $adminReading, noticeRead: $noticeReading, caseOpening: $caseOpening,
    ) : new MobilePortalIncidentCaseLabFixture($cohort);
    if ($readFixture && (config('queue.default') !== 'database' || config('queue.connections.database.connection') !== config('database.default')
        || config('queue.connections.database.table') !== 'jobs' || config('queue.connections.database.queue') !== $fixture->queueName())) {
        exit(65);
    }
    if ($action === 'audit') {
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    }
    $previousUpdatedAt = null;
    if (($replying || $staffReplying) && getenv('WMS_MOBILE_GROUP_PORTAL_CASE_REPLY_BROWSER') === 'true') {
        $previousUpdatedAt = getenv('WMS_MOBILE_GROUP_PORTAL_CASE_REPLY_UPDATED_AT');
        if (! is_string($previousUpdatedAt) || preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $previousUpdatedAt) !== 1) {
            exit(65);
        }
    }
    $markedNotice = null;
    if ($noticeReading && getenv('WMS_MOBILE_GROUP_PORTAL_CASE_NOTICE_READ_BROWSER') === 'true') {
        $id = getenv('WMS_MOBILE_GROUP_PORTAL_CASE_NOTICE_ID');
        $updatedAt = getenv('WMS_MOBILE_GROUP_PORTAL_CASE_NOTICE_UPDATED_AT');
        if (! is_string($id) || preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $id) !== 1
            || ! is_string($updatedAt) || preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $updatedAt) !== 1) {
            exit(65);
        }
        $markedNotice = ['id' => $id, 'updatedAt' => $updatedAt];
    }
    $result = match ($action) {
        'seed' => $fixture->seed(),
        'audit' => DB::transaction(fn (): array => $readFixture
            ? $fixture->audit(
                json_decode((string) getenv('WMS_MOBILE_GROUP_PORTAL_INCIDENT_CASE_READ_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
                $previousUpdatedAt, $markedNotice, openingSeen: $caseOpening && getenv('WMS_MOBILE_GROUP_PORTAL_CASE_OPENING_BROWSER') === 'true',
            )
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
