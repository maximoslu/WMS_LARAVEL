<?php

declare(strict_types=1);

use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\MobileExecutiveShiftBoardProposalsAuditException;
use Tests\Support\MobileExecutiveShiftBoardProposalsFixture;
use Tests\Support\MobileReceiptTaskCreationAuditException;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$action = $argv[1] ?? '';
if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($action, ['seed', 'audit', 'close'], true)
    || getenv('WMS_MOBILE_LAB_EXECUTIVE_SHIFT_BOARD_PROPOSALS') !== 'true'
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('DECA_DISPATCH_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $fixture = new MobileExecutiveShiftBoardProposalsFixture($cohort);
    if (config('mobile.variant') !== 'grouped' || config('mobile.executive_shift_board_proposals') !== true
        || config('mail.default') !== 'array' || config('google-calendar.enabled') !== false || config('deca.dispatch.enabled') !== false
        || config('queue.default') !== 'database' || config('queue.connections.database.connection') !== config('database.default')
        || config('queue.connections.database.table') !== 'jobs' || config('queue.connections.database.queue') !== $fixture->queueName()
        || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    if ($action === 'audit') {
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    }
    $result = match ($action) {
        'seed' => $fixture->seed(),
        'audit' => DB::transaction(fn (): array => $fixture->audit(
            json_decode((string) getenv('WMS_MOBILE_GROUP_SHIFT_BOARD_PROPOSALS_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
        )),
        'close' => $fixture->close(),
    };
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (MobileExecutiveShiftBoardProposalsAuditException|MobileReceiptTaskCreationAuditException $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Falló la cohorte sintética de propuestas del turno ['.get_class($exception).'] en fase '.$action.PHP_EOL);
    exit(1);
}
