<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Services\Mobile\MobilePackingParcelVoids;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobilePackingVoidFixture
{
    private const RETURNED_UNITS = 7;

    private const SIZE = ['packaging' => 'box', 'weight_g' => 1200, 'length_mm' => 300, 'width_mm' => 200, 'height_mm' => 150];

    private readonly MobilePickingLabFixture $primary;

    private readonly MobilePickingLabFixture $control;

    public function __construct(private readonly string $cohort)
    {
        $this->primary = new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-VOID');
        $this->control = new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-VOID-B');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $primary = (new MobilePackingFromPickingFixture($this->cohort, $this->primary))->seed();
            $control = (new MobilePackingFromPickingFixture($this->cohort, $this->control))->seed();
            $owner = $this->actor('almacen');
            $other = $this->actor('almacen2');
            $station = app(PackingStation::class);
            $primaryJob = (int) $primary['jobId'];
            $codes = [];
            foreach ($primary['parcels'] as $parcel) {
                $contents = array_column($parcel['contents'], 'quantityUnits', 'lineId');
                $codes[] = $station->add($owner, $primaryJob, self::SIZE, $contents, (string) Str::uuid(), null);
            }
            $controlContents = array_column($station->decode($this->control->packingJob()->lines), 'quantity', 'line_id');
            $station->add($other, (int) $control['jobId'], self::SIZE, $controlContents, (string) Str::uuid(), null);
            $this->isolate($primary, $other);
            $this->isolate($control, $owner);

            $parcels = $this->parcels($primaryJob)->keyBy('code');
            $baseline = $this->snapshot();
            $this->audit($baseline, false);

            return [
                'jobId' => $primary['jobId'], 'reference' => $primary['reference'], 'clientId' => $primary['clientId'],
                'warehouseId' => $primary['warehouseId'], 'otherJobId' => $control['jobId'],
                'parcelId' => (string) $parcels[$codes[0]]->id, 'labelCode' => $codes[0], 'units' => self::RETURNED_UNITS,
                'otherParcelId' => (string) $parcels[$codes[1]]->id, 'otherLabelCode' => $codes[1],
                'baseline' => $baseline,
            ];
        }, 3);
    }

    private function isolate(array $fixture, User $foreignOperator): void
    {
        OperationalTaskScope::query()->where('client_id', $fixture['clientId'])->where('warehouse_id', $fixture['warehouseId'])
            ->where('user_id', $foreignOperator->id)->sole()->update(['enabled' => false]);
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }

    private function parcels(int $job): Collection
    {
        return DB::table('packing_parcels')->where('packing_job_id', $job)->orderBy('packing_parcels.id')->get();
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $station = app(PackingStation::class);
        $owner = $this->actor('almacen');
        $job = $this->primary->packingJob();
        $control = $this->control->packingJob();
        $clients = [$job->client_id, $control->client_id];
        $parcels = $this->parcels((int) $job->id);
        $target = $parcels->first();
        $targetContents = $target === null ? [] : $station->decode($target->contents);
        $remaining = $station->remaining($job);
        $expectedRemaining = array_fill_keys(array_keys($remaining), 0);
        if ($consumerStarted) {
            $expectedRemaining = array_replace($expectedRemaining, $targetContents);
        }

        $events = AuditLog::query()->whereIn('client_id', $clients)->where('event', MobilePackingParcelVoids::EVENT)->get();
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)
            ->where('operation', MobilePackingParcelVoids::OPERATION)->get();
        $current = $this->snapshot();
        $checks = ['base.campos' => count($expected) === count($current)];
        foreach ($current as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        $checks += [
            'titular.dos_registros' => $parcels->count() === 2,
            'titular.etiquetas_canónicas' => $parcels->pluck('code')->unique()->count() === 2
                && $parcels->every(fn (object $parcel): bool => preg_match('/\APKG-[0-9A-F]{32}\z/', $parcel->code) === 1),
            'titular.unidades_objetivo' => array_sum($targetContents) === self::RETURNED_UNITS,
            'titular.unidades_restantes' => $remaining === $expectedRemaining,
            'titular.segundo_activo' => $parcels->count() === 2 && $parcels[1]->voided_at === null && $parcels[1]->voided_by === null,
            'titular.pendiente' => $job->state === 'pending' && $job->packed_at === null && $job->handed_at === null && $job->goods_dispatch_id === null,
            'control.pendiente' => $control->state === 'pending' && $control->packed_at === null
                && $control->handed_at === null && $control->goods_dispatch_id === null,
            'control.bulto_activo' => count($station->parcels((int) $control->id)) === 1 && array_filter($station->remaining($control)) === [],
            'expedicion.sin_albaranes' => ! GoodsDispatch::query()->whereIn('client_id', $clients)->exists(),
            'expedicion.sin_manifiestos' => ! DB::table('dispatch_manifests')->whereIn('client_id', $clients)->exists(),
        ];
        if ($consumerStarted) {
            $event = $events->first();
            $receipt = $receipts->first();
            $checks += [
                'anulación.operario' => $target !== null && $target->voided_at !== null && (int) $target->voided_by === $owner->id,
                'anulación.evento_único' => $events->count() === 1,
                'anulación.recibo_único' => $receipts->count() === 1,
                'anulación.recibo_par' => $receipt !== null && (int) $receipt->actor_id === $owner->id
                    && (int) $receipt->client_id === (int) $job->client_id && (int) $receipt->warehouse_id === (int) $job->warehouse_id,
                'anulación.recibo_bulto' => $receipt !== null && $target !== null && (int) $receipt->subject_id === (int) $target->id
                    && $receipt->completed_at !== null && (string) $receipt->completed_at === (string) $target->voided_at,
                'anulación.evento_bulto' => $event !== null && $target !== null && $event->source === 'mobile' && (int) $event->user_id === $owner->id
                    && (int) $event->client_id === (int) $job->client_id && (int) $event->auditable_id === (int) $job->merchandise_request_id
                    && $event->auditable_type === (new MerchandiseRequest)->getMorphClass()
                    && (int) ($event->metadata['packing_job_id'] ?? 0) === (int) $job->id
                    && (int) ($event->metadata['packing_parcel_id'] ?? 0) === (int) $target->id
                    && ($event->metadata['code'] ?? null) === $target->code && ($event->metadata['returned_units'] ?? null) === self::RETURNED_UNITS
                    && ($event->old_values['state'] ?? null) === 'registered' && ($event->new_values['state'] ?? null) === 'voided',
                'anulación.correlación' => $event !== null && $receipt !== null && Str::isUuid($receipt->operation_key)
                    && $event->correlation_id === $receipt->operation_key && $receipt->correlation_id === $receipt->operation_key,
            ];
        } else {
            $checks += [
                'titular.objetivo_activo' => $target !== null && $target->voided_at === null && $target->voided_by === null,
                'anulación.sin_evento' => $events->isEmpty(),
                'anulación.sin_recibo' => $receipts->isEmpty(),
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePackingVoidAuditException($failed);
        }

        return [
            'packingVoidJobs' => 2, 'packingVoidHistoricalRows' => 2,
            'packingVoidActiveParcels' => $consumerStarted ? 1 : 2, 'packingVoidRemainingUnits' => array_sum($remaining),
            'packingVoidEvents' => $events->count(), 'packingVoidReceipts' => $receipts->count(),
            'packingVoidStockMovements' => 0, 'packingVoidDispatches' => 0, 'packingVoidManifests' => 0,
        ];
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['titular' => $this->primary, 'control' => $this->control] as $side => $fixture) {
            $job = $fixture->packingJob();
            $parcels = $this->parcels((int) $job->id)->map(static fn (object $parcel): array => (array) $parcel)->all();
            if ($side === 'titular' && isset($parcels[0])) {
                unset($parcels[0]['voided_by'], $parcels[0]['voided_at']);
            }
            $rows = [
                'trabajo' => $job,
                'bultos' => $parcels,
                'ámbitos' => DB::table('operational_task_scopes')->where('client_id', $job->client_id)->orderBy('operational_task_scopes.id')->get(),
                'perfil' => DB::table('packing_profiles')->where('client_id', $job->client_id)
                    ->orderBy('packing_profiles.client_id')->orderBy('packing_profiles.warehouse_id')->get(),
                'auditoría_previa' => DB::table('audit_logs')->where('client_id', $job->client_id)->where('event', '<>', MobilePackingParcelVoids::EVENT)
                    ->orderBy('audit_logs.id')->get(),
                'recibos_previos' => DB::table('mobile_operation_receipts')->where('client_id', $job->client_id)
                    ->where('operation', '<>', MobilePackingParcelVoids::OPERATION)->orderBy('mobile_operation_receipts.operation_key')->get(),
            ];
            $hashes = $fixture->packingBaseline() + array_map(
                fn (mixed $value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)),
                $rows,
            );
            foreach ($hashes as $key => $hash) {
                $snapshot[$side.'.'.$key] = $hash;
            }
        }

        return $snapshot;
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $primary = $this->primary->close();
            $control = $this->control->close();

            return [
                'packingVoidScopesRetired' => $primary['pickingMultiScopesRetired'] + $control['pickingMultiScopesRetired'],
                'packingVoidClientsArchived' => (int) $primary['pickingMultiArchived'] + (int) $control['pickingMultiArchived'],
            ];
        }, 3);
    }
}
