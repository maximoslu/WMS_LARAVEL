<?php

declare(strict_types=1);

use App\Models\InboundNotice;
use App\Models\InboundNoticeAlert;
use App\Models\Item;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\GoodsReceipts\InboundNoticeAlerts;
use App\Support\Mobile\MobileLabBoundary;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\PutawayFixture;

$repository = getenv('WMS_MOBILE_BACKEND');
$cohort = getenv('WMS_MOBILE_GROUP_COHORT');
$action = $argv[1] ?? '';
if (! is_string($repository) || ! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort)
    || ! in_array($action, ['seed', 'audit', 'close'], true) || getenv('MAIL_MAILER') !== 'array'
    || getenv('BREVO_ENABLED') !== 'false' || ! in_array(getenv('OPENAI_API_KEY'), ['', false], true)) {
    exit(64);
}

try {
    require $repository.'/vendor/autoload.php';
    $app = require $repository.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (config('mobile.variant') !== 'grouped' || ! MobileLabBoundary::hasMarkedSchema()) {
        exit(65);
    }

    $domain = 'putaway-'.strtolower($cohort).'.mobile-lab.test';
    $label = 'MOB-F3 grupo '.$cohort;
    if ($action === 'audit') {
        require $repository.'/tests/Support/mobile-grouped-audit.php';
        echo json_encode(auditGroupedMobileCohort($cohort, $label), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }

    $result = DB::transaction(function () use ($action, $cohort, $domain, $label): array {
        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)->sole();
        if ($action === 'close') {
            $notice = InboundNotice::query()->where('notes', $label)->sole();
            $admin = User::query()->where('email', 'admin@'.$domain)->where('active', true)->sole();
            $alert = InboundNoticeAlert::query()->where('inbound_notice_id', $notice->id)->sole();
            $notice->update(['expected_on' => null]);
            $resolved = app(InboundNoticeAlerts::class)->review($admin, $alert, false)->resolved_at !== null;
            $revoked = OperationalTaskScope::query()
                ->where('client_id', $notice->client_id)->where('warehouse_id', $notice->warehouse_id)
                ->where('user_id', $operator->id)->where('enabled', true)->update(['enabled' => false]) === 1;
            User::query()->whereIn('email', ['admin@'.$domain, 'operario@'.$domain])->update(['active' => false]);
            if (! $resolved || ! $revoked) {
                throw new RuntimeException('El aviso o el ámbito del ensayo no se cerraron.');
            }

            return ['cohort' => $cohort, 'resolved' => $resolved, 'scopeRetired' => $revoked];
        }

        if (InboundNotice::query()->where('notes', $label)->exists()) {
            throw new RuntimeException('Cohorte ya existente.');
        }
        [$admin, , $origin, , , $work] = PutawayFixture::make($domain);
        $warehouse = $origin->warehouse;
        $client = $warehouse->client;
        OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'user_id' => $operator->id, 'enabled' => true,
        ]);
        $today = CarbonImmutable::today('Europe/Madrid')->toDateString();
        $notice = InboundNotice::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'created_by' => $admin->id,
            'expected_on' => $today, 'notes' => $label,
        ]);
        $notice->lines()->create(['item_id' => $work['batch']->item_id, 'expected_units' => 2]);
        $alert = InboundNoticeAlert::query()->create([
            'inbound_notice_id' => $notice->id, 'expected_on' => $today, 'pending_units' => 2,
            'priority' => InboundNoticeAlert::DUE_TODAY, 'opened_at' => now(),
        ]);
        app(AuditLogService::class)->record(
            event: 'inbound_alert_opened', module: 'inbound_notice_alerts', description: 'Aviso sintético de la ventana agrupada.',
            auditable: $alert, subject: $notice, user: $admin, clientId: $client->id, source: 'mobile_lab',
        );
        $draftSku = 'MOB-'.$cohort.'-REPLAY';
        if (! Item::query()->where('sku', $draftSku)->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA'))->exists()) {
            throw new RuntimeException('Falta el SKU de borrador de la cohorte.');
        }

        return [
            'cohort' => $cohort,
            'putawayReference' => 'Tarea #'.$work['task']->id,
            'inboxReference' => $notice->referenceCode(),
            'draftSku' => $draftSku,
        ];
    }, 3);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'Falló el fixture agrupado ['.get_class($exception).'] en fase '.$action.PHP_EOL);
    exit(1);
}
