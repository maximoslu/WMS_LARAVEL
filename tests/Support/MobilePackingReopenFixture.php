<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Services\Mobile\MobilePackingReopen;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobilePackingReopenFixture
{
    private const EVENT = 'packing.reopened';

    private const REASON = 'Revisar el embalaje antes de la entrega';

    private readonly MobilePickingLabFixture $primary;

    private readonly MobilePickingLabFixture $control;

    public function __construct(private readonly string $cohort)
    {
        $this->primary = new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-REOPEN');
        $this->control = new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-REOPEN-B');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $primary = (new MobilePackingHandoffFixture($this->cohort, $this->primary))->seed();
            $control = (new MobilePackingHandoffFixture($this->cohort, $this->control))->seed();
            $supervisor = $this->actor('administracion');
            OperationalTaskScope::query()->where('client_id', $control['clientId'])->where('warehouse_id', $control['warehouseId'])
                ->where('user_id', $supervisor->id)->sole()->update(['enabled' => false]);

            $job = $this->primary->packingJob();
            $baseline = $this->snapshot() + ['titular.embalado_original' => $this->packedDigest((int) $job->packed_by, $job->packed_at)];
            $this->audit($baseline, false);

            return [
                'jobId' => $primary['jobId'], 'reference' => $primary['reference'], 'clientId' => $primary['clientId'],
                'warehouseId' => $primary['warehouseId'], 'otherJobId' => $control['jobId'], 'parcels' => $primary['parcels'],
                'reason' => self::REASON, 'baseline' => $baseline,
            ];
        }, 3);
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }

    private function packedDigest(int $actor, mixed $packedAt): string
    {
        return hash('sha256', json_encode([$actor, $packedAt], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $station = app(PackingStation::class);
        $supervisor = $this->actor('administracion');
        $packer = $this->actor('almacen');
        $job = $this->primary->packingJob();
        $control = $this->control->packingJob();
        $clients = [$job->client_id, $control->client_id];
        $events = AuditLog::query()->whereIn('client_id', $clients)->where('event', self::EVENT)->get();
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)
            ->where('operation', MobilePackingReopen::OPERATION)->get();
        $event = $events->first();
        $receipt = $receipts->first();
        $original = $consumerStarted
            ? $this->packedDigest((int) ($event->old_values['packed_by'] ?? 0), $event->old_values['packed_at'] ?? null)
            : $this->packedDigest((int) $job->packed_by, $job->packed_at);
        $current = $this->snapshot() + ['titular.embalado_original' => $original];
        $checks = ['base.campos' => count($expected) === count($current)];
        foreach ($current as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach (['titular' => $job, 'control' => $control] as $side => $record) {
            $parcels = $station->parcels((int) $record->id);
            $codes = array_column($parcels, 'code');
            $checks += [
                $side.'.dos_etiquetas_vigentes' => count($parcels) === 2 && count(array_unique($codes)) === 2
                    && collect($codes)->every(fn (string $code): bool => preg_match('/\APKG-[0-9A-F]{32}\z/', $code) === 1),
                $side.'.trabajo_unico' => DB::table('packing_jobs')->where('client_id', $record->client_id)->count() === 1,
                $side.'.saldo' => array_filter($station->remainingFromParcels($record, $parcels)) === [],
                $side.'.sin_entrega' => $record->handed_by === null && $record->handed_at === null && $record->goods_dispatch_id === null,
            ];
        }
        $checks += [
            'control.sigue_embalado' => $control->state === 'packed' && (int) $control->packed_by === $packer->id && $control->packed_at !== null,
            'expedicion.sin_albaranes' => ! GoodsDispatch::query()->whereIn('client_id', $clients)->exists(),
            'expedicion.sin_manifiestos' => ! DB::table('dispatch_manifests')->whereIn('client_id', $clients)->exists(),
        ];
        if ($consumerStarted) {
            $checks += [
                'reapertura.trabajo_pendiente' => $job->state === 'pending' && $job->packed_by === null && $job->packed_at === null,
                'reapertura.evento_unico' => $events->count() === 1,
                'reapertura.recibo_unico' => $receipts->count() === 1,
                'reapertura.recibo_identidad' => $receipt !== null && (int) $receipt->actor_id === $supervisor->id
                    && (int) $receipt->client_id === (int) $job->client_id && (int) $receipt->warehouse_id === (int) $job->warehouse_id
                    && (int) $receipt->subject_id === (int) $job->id,
                'reapertura.evento_identidad' => $event !== null && $event->source === 'mobile' && (int) $event->user_id === $supervisor->id
                    && (int) $event->client_id === (int) $job->client_id && (int) $event->auditable_id === (int) $job->merchandise_request_id
                    && $event->auditable_type === (new MerchandiseRequest)->getMorphClass()
                    && (int) ($event->metadata['packing_job_id'] ?? 0) === (int) $job->id,
                'reapertura.evento_estado_y_motivo' => ($event->old_values['state'] ?? null) === 'packed'
                    && ($event->new_values['state'] ?? null) === 'pending' && ($event->metadata['reason'] ?? null) === self::REASON,
                'reapertura.correlacion_y_fecha' => $event !== null && $receipt !== null && Str::isUuid($receipt->operation_key)
                    && $event->correlation_id === $receipt->operation_key && $receipt->correlation_id === $receipt->operation_key
                    && $receipt->completed_at !== null && (string) $receipt->completed_at === (string) $event->getRawOriginal('occurred_at'),
            ];
        } else {
            $checks += [
                'titular.sigue_embalado' => $job->state === 'packed' && (int) $job->packed_by === $packer->id && $job->packed_at !== null,
                'reapertura.sin_evento' => $events->isEmpty(),
                'reapertura.sin_recibo' => $receipts->isEmpty(),
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePackingReopenAuditException($failed);
        }

        return [
            'packingReopenJobs' => 2, 'packingReopenParcels' => 2, 'packingReopenState' => $job->state,
            'packingReopenRemainingUnits' => 0, 'packingReopenEvents' => $events->count(), 'packingReopenReceipts' => $receipts->count(),
            'packingReopenStockMovements' => 0, 'packingReopenDispatches' => 0, 'packingReopenManifests' => 0,
        ];
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['titular' => $this->primary, 'control' => $this->control] as $side => $fixture) {
            $job = $fixture->packingJob();
            $row = (array) $job;
            if ($side === 'titular') {
                unset($row['state'], $row['packed_by'], $row['packed_at'], $row['updated_at']);
            }
            $rows = [
                'trabajo' => $row,
                'bultos' => DB::table('packing_parcels')->where('packing_job_id', $job->id)->orderBy('packing_parcels.id')->get(),
                'ambitos' => DB::table('operational_task_scopes')->where('client_id', $job->client_id)->orderBy('operational_task_scopes.id')->get(),
                'perfil' => DB::table('packing_profiles')->where('client_id', $job->client_id)
                    ->orderBy('packing_profiles.client_id')->orderBy('packing_profiles.warehouse_id')->get(),
                'auditoria_previa' => DB::table('audit_logs')->where('client_id', $job->client_id)->where('event', '<>', self::EVENT)
                    ->orderBy('audit_logs.id')->get(),
                'recibos_previos' => DB::table('mobile_operation_receipts')->where('client_id', $job->client_id)
                    ->where('operation', '<>', MobilePackingReopen::OPERATION)->orderBy('mobile_operation_receipts.operation_key')->get(),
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
                'packingReopenScopesRetired' => $primary['pickingMultiScopesRetired'] + $control['pickingMultiScopesRetired'],
                'packingReopenClientsArchived' => (int) $primary['pickingMultiArchived'] + (int) $control['pickingMultiArchived'],
            ];
        }, 3);
    }
}
