<?php

declare(strict_types=1);

use App\Services\Mobile\MobileDispatchDeparture;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\MobileDispatchLoadingLabFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$server = getenv('WMS_MOBILE_GROUP_ISOLATED_UUID');
$action = $argv[1] ?? '';

if (! is_string($repository) || realpath($repository) !== realpath(__DIR__.'/../..')
    || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! is_string($server) || ! preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $server)
    || ! in_array($action, ['seed', 'audit', 'close', 'retire-jobs'], true)
    || getenv('WMS_MOBILE_LAB_DISPATCH_DEPARTURE') !== 'true'
    || getenv('DECA_DISPATCH_ENABLED') !== 'false' || getenv('WMS_INTEGRATIONS_LAB_ENABLED') !== 'false'
    || getenv('MAIL_MAILER') !== 'array' || getenv('BREVO_ENABLED') !== 'false'
    || getenv('GOOGLE_CALENDAR_ENABLED') !== 'false' || getenv('OPENAI_API_KEY') !== '') {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $fixture = new MobileDispatchLoadingLabFixture($cohort, departure: true);
    if (! MobileDispatchDeparture::enabled() || config('queue.connections.database.queue') !== $fixture->queueName()
        || config('google-calendar.enabled') !== false || ! MobileLabBoundary::hasMarkedSchema()
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        exit(65);
    }

    $result = match ($action) {
        'seed' => $fixture->seed(),
        'audit' => DB::transaction(fn (): array => $fixture->auditDeparture(
            json_decode((string) getenv('WMS_MOBILE_GROUP_DISPATCH_DEPARTURE_BASELINE'), true, flags: JSON_THROW_ON_ERROR),
            getenv('WMS_MOBILE_GROUP_DISPATCH_DEPARTURE_BROWSER') === 'true',
        )),
        'close' => $fixture->close(),
        'retire-jobs' => $fixture->retireDepartureJobs(),
    };

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $exception) {
    $reason = $exception::class === RuntimeException::class && str_starts_with($exception->getMessage(), 'Controles de expedición sintética:')
        ? $exception->getMessage() : $exception::class;
    fwrite(STDERR, 'Falló la cohorte sintética de expedición en fase '.$action.' ['.$reason.']'.PHP_EOL);
    exit(1);
}
