<?php

declare(strict_types=1);

use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$repo = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_DRAFT_FIXTURE_COHORT');
if (!is_string($repo) || $repo === '' || !is_string($cohort) || preg_match('/\APD[A-Z0-9]{4,10}\z/', $cohort) !== 1) {
    exit(64);
}

try {
    require $repo.'/vendor/autoload.php';
    $app = require $repo.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (!MobileLabBoundary::hasMarkedSchema() || config('mobile.portal_drafts') !== true) {
        exit(65);
    }

    $owner = User::query()->where('email', 'aurora@mobile-lab.test')->sole();
    $references = ['MOB-DRAFT-'.$cohort.'-RACE', 'MOB-DRAFT-'.$cohort.'-LOST'];
    $orders = MerchandiseRequest::query()->whereIn('notes', $references)->get();
    if ($orders->count() !== 2 || $orders->contains(static fn (MerchandiseRequest $order): bool =>
        !$order->isDraft() || (int) $order->client_id !== (int) $owner->client_id
        || (int) $order->requested_by !== (int) $owner->id)) {
        throw new RuntimeException('Scope or status mismatch');
    }
    $ids = $orders->modelKeys();
    $receipts = DB::table('mobile_portal_draft_receipts')->whereIn('merchandise_request_id', $ids)
        ->where('actor_id', $owner->id)->where('client_id', $owner->client_id)->whereNotNull('completed_at')->count();
    if ($receipts !== 2 || DB::table('stock_reservations')->whereIn('merchandise_request_id', $ids)->exists()) {
        throw new RuntimeException('Receipt or stock mismatch');
    }
    echo json_encode([
        'cohorte' => $cohort, 'borradores' => $orders->count(), 'comprobantes' => $receipts, 'reservas' => 0,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $failure) {
    fwrite(STDERR, 'No se pudo conciliar la cohorte sintética de borradores ('.get_class($failure).').'.PHP_EOL);
    exit(1);
}
