<?php

declare(strict_types=1);

use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\MobilePortalDraftLabFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$operation = $argv[1] ?? '';
$action = $argv[2] ?? '';
if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($operation, ['edit', 'submit'], true) || ! in_array($action, ['seed', 'audit'], true)
    || getenv('WMS_MOBILE_LAB_PORTAL_DRAFT_'.strtoupper($operation)) !== 'true'
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (config('mobile.variant') !== 'grouped' || config('mobile.portal_draft_'.$operation) !== true
        || config('google-calendar.enabled') !== false || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $fixture = new MobilePortalDraftLabFixture($cohort, $operation);
    if ($action === 'audit') {
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    }
    $result = $action === 'audit'
        ? DB::transaction(fn (): array => $fixture->audit((string) getenv('WMS_MOBILE_GROUP_DRAFT_SNAPSHOT')))
        : $fixture->seed();

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'Falló la cohorte sintética ['.get_class($exception).'] en fase '.$operation.'/'.$action.PHP_EOL);
    exit(1);
}
