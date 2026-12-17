<?php

use App\Models\GuidedPickingRun;
use App\Models\User;
use App\Services\Stock\GuidedPicking;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

$root = dirname(__DIR__, 2);
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '33671'
    || getenv('DB_DATABASE') !== 'wms_u06_picking_race_h1' || getenv('DB_URL') || getenv('DB_SOCKET')
    || file_exists($root.'/.env') || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Este ensayo exige el MySQL ficticio de U06.');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['wms.picking_laboratory' => true]);
[, $actor, $order, $warehouse, $operator, $key] = $argv;
$previous = isset($argv[6]) ? GuidedPickingRun::query()->findOrFail($argv[6]) : null;

try {
    app(GuidedPicking::class)->create(User::query()->findOrFail($actor), (int) $order, (int) $warehouse, (int) $operator, $key, $previous);
    echo 'second-plan';
} catch (ValidationException $exception) {
    if (! isset($exception->errors()['request'])) {
        throw $exception;
    }
    echo 'already-planned';
} catch (HttpException $exception) {
    if ($previous === null || $exception->getStatusCode() !== 409) {
        throw $exception;
    }
    echo 'already-planned';
}
