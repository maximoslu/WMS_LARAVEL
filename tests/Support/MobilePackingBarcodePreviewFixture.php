<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\User;
use App\Services\Notifications\NotificationDeliveryService;
use App\Support\Stock\LogisticBarcode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class MobilePackingBarcodePreviewFixture
{
    public const ACTOR = 'almacen@mobile-lab.test';

    public const CONTROL = 'almacen2@mobile-lab.test';

    private readonly MobilePackingLabelsFixture $labels;

    public function __construct(private readonly string $cohort)
    {
        $this->labels = new MobilePackingLabelsFixture($cohort);
    }

    public function queueName(): string
    {
        return 'mobile-packing-barcode-preview-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            $fixture = $this->labels->seed();
            $label = $fixture['labels'][0];
            $baseline = $this->snapshot();
            $this->audit($fixture['baseline'], $baseline);

            return $fixture + [
                'parcelId' => $label['id'], 'code' => $label['code'], 'previewBaseline' => $baseline,
                'actorLogin' => self::ACTOR, 'controlLogin' => self::CONTROL, 'queue' => $this->queueName(),
            ] + LogisticBarcode::packingBars($label['code']);
        }, 3), [EvaluateStockAlertsJob::class]);
    }

    public function audit(array $labels, array $expected): array
    {
        $result = $this->labels->audit($labels);
        $actual = $this->snapshot();
        $checks = ['base.campos' => count($actual) === count($expected)];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach (['recipient_checks', 'manifiestos', 'cola'] as $key) {
            $checks[$key.'.vacio'] = $actual[$key] === hash('sha256', '[]');
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePackingBarcodePreviewAuditException($failed);
        }

        return $result + ['packingBarcodeChanges' => 0, 'packingBarcodeRecipientChecks' => 0, 'packingBarcodeNotifications' => 0,
            'packingBarcodeJobs' => 0, 'packingBarcodeStockMovements' => 0];
    }

    public function close(): array
    {
        return $this->labels->close();
    }

    private function snapshot(): array
    {
        $jobs = $this->labels->jobs();
        $ids = array_column($jobs, 'id');
        $clients = array_column($jobs, 'client_id');
        $accounts = User::query()->whereIn('email', [self::ACTOR, self::CONTROL])->pluck('id');
        $recipients = $accounts->map(fn ($id): string => hash('sha256', app(NotificationDeliveryService::class)->userRecipient($id)));
        $state = [
            'recipient_checks' => DB::table('packing_recipient_checks')->whereIn('packing_parcel_id',
                DB::table('packing_parcels')->select('id')->whereIn('packing_job_id', $ids))->orderBy('id')->get(),
            'manifiestos' => DB::table('dispatch_manifests')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'avisos' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $accounts)->orderBy('id')->get(),
            'entregas' => DB::table('notification_deliveries')->whereIn('recipient_hash', $recipients)->orderBy('id')->get(),
            'cola' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
        ];

        return array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $state);
    }
}
