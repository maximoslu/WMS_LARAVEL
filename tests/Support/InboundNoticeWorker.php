<?php

use App\Models\GoodsReceipt;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\InboundNotices;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33328
    || config('database.connections.mysql.database') !== 'wms_u051_h1_race' || config('database.connections.mysql.url')) {
    throw new RuntimeException('Este ensayo exige el MySQL aislado de U05.1.');
}

$input = json_decode(base64_decode($argv[1], true), true, flags: JSON_THROW_ON_ERROR);
$user = User::query()->findOrFail($input['user']);
fwrite(STDOUT, "ready\n");
try {
    $record = match ($input['action']) {
        'confirm' => app(GoodsReceiptConfirmationService::class)->confirm(GoodsReceipt::query()->findOrFail($input['receipt']), $user),
        'create' => app(InboundNotices::class)->create($user, $input['notice']),
    };
    fwrite(STDOUT, json_encode(['status' => 200, 'id' => $record->id], JSON_THROW_ON_ERROR));
} catch (ValidationException $exception) {
    fwrite(STDOUT, json_encode(['status' => 422, 'errors' => $exception->errors()], JSON_THROW_ON_ERROR));
}
