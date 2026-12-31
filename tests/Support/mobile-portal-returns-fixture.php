<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\MobilePortalReturnLabFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$mode = getenv('WMS_MOBILE_GROUP_PORTAL_RETURNS_MODE');
$action = $argv[1] ?? '';
if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($mode, ['general', 'pilot', 'request', 'request-race'], true)
    || ! in_array($action, ['seed', 'audit', 'close', 'race'], true) || ($action === 'race' && $mode !== 'request-race')
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $pilot = $mode === 'pilot';
    $race = $mode === 'request-race';
    $request = $mode === 'request' || $race;
    if (config('mobile.variant') !== 'grouped' || config('mail.default') !== 'array' || config('google-calendar.enabled') !== false
        || ($request && config('mobile.portal_return_requests') !== true)
        || ! EnsureClientPortalSelfService::enabled() || EnsureClientPortalSelfService::pilotMode() !== $pilot
        || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $fixture = new MobilePortalReturnLabFixture($cohort, $pilot, $request, $race);
    if (in_array($action, ['seed', 'race'], true)) {
        Queue::fake();
    }
    if ($action === 'race') {
        Notification::fake();
        Mail::fake();
    }
    if ($action === 'audit') {
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    }
    $result = match ($action) {
        'seed' => $fixture->seed(),
        'audit' => DB::transaction(fn (): array => $fixture->audit(
            (string) getenv('WMS_MOBILE_GROUP_PORTAL_RETURNS_SNAPSHOT'),
            $request && getenv('WMS_MOBILE_GROUP_PORTAL_RETURN_REQUEST_APPLIED') === 'true',
        )),
        'close' => $fixture->close(),
        'race' => $fixture->auditRace((string) getenv('WMS_MOBILE_GROUP_PORTAL_RETURNS_SNAPSHOT'), $server),
    };
    if ($action === 'race') {
        Queue::assertNothingPushed();
        Notification::assertNothingSent();
        Mail::assertNothingSent();
    }

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'Falló la cohorte sintética de devoluciones ['.get_class($exception).'] en fase '.$action.PHP_EOL);
    exit(1);
}
