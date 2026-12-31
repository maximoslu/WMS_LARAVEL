<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Services\Mobile\MobilePackingHandoff;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobilePackingHandoffFixture
{
    private const UNITS = 13;

    private const PARCELS = 2;

    private const HANDOFF_EVENT = 'packing.handed_off';

    private const PREPARATION_EVENT = 'goods_dispatch_loading_confirmed';

    private readonly MobilePickingLabFixture $picking;

    public function __construct(private readonly string $cohort, ?MobilePickingLabFixture $picking = null)
    {
        $this->picking = $picking ?? new MobilePickingLabFixture($cohort, multi: true, multiSuffix: 'PACK-HANDOFF');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $manifest = (new MobilePackingFromPickingFixture($this->cohort, $this->picking))->seed();
            $operator = $this->operator();
            $station = app(PackingStation::class);
            foreach ($manifest['parcels'] as $index => $parcel) {
                $measurements = $index === 0
                    ? ['packaging' => 'box', 'weight_g' => 1200, 'length_mm' => 300, 'width_mm' => 200, 'height_mm' => 150]
                    : ['packaging' => 'envelope', 'weight_g' => 700, 'length_mm' => 240, 'width_mm' => 180, 'height_mm' => 30];
                $station->add($operator, (int) $manifest['jobId'], $measurements,
                    array_column($parcel['contents'], 'quantityUnits', 'lineId'), (string) Str::uuid(), null);
            }
            $station->advance($operator, (int) $manifest['jobId'], 'confirm');

            $job = $this->picking->packingJob();
            $run = $this->run($job);
            $baseline = $this->baseline($job, $run);
            $this->audit($baseline, false);

            return [
                'jobId' => (string) $job->id, 'clientId' => (string) $job->client_id, 'warehouseId' => (string) $job->warehouse_id,
                'reference' => $run->order->referenceCode(), 'parcels' => self::PARCELS, 'units' => self::UNITS,
                'baseline' => $baseline,
            ];
        }, 3);
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $job = $this->picking->packingJob();
        $run = $this->run($job);
        $operator = $this->operator();
        $station = app(PackingStation::class);
        $parcels = $station->parcels((int) $job->id);
        $contents = array_map(fn (object $parcel): array => $station->decode($parcel->contents), $parcels);
        $dispatches = GoodsDispatch::query()->where('client_id', $job->client_id)->get();
        $receipts = DB::table('mobile_operation_receipts')->where('client_id', $job->client_id)->get();
        $events = AuditLog::query()->where('client_id', $job->client_id)->whereIn('event', [self::HANDOFF_EVENT, self::PREPARATION_EVENT])->get();
        $actual = $this->baseline($job, $run);
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'packing.trabajo_unico' => DB::table('packing_jobs')->where('client_id', $job->client_id)->count() === 1,
            'packing.dos_bultos_activos' => count($contents) === self::PARCELS
                && collect($parcels)->pluck('code')->unique()->count() === self::PARCELS,
            'packing.trece_unidades_y_saldo_cero' => array_sum(array_map('array_sum', $contents)) === self::UNITS
                && array_filter($station->remainingFromParcels($job, $parcels)) === [],
            'packing.embalado_por_el_operario' => $job->packed_at !== null && (int) $job->packed_by === $operator->id,
            'expedicion.sin_manifiesto' => ! DB::table('dispatch_manifests')->where('client_id', $job->client_id)->exists(),
        ];
        foreach ($actual as $key => $hash) {
            $checks['base.'.$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }

        if (! $consumerStarted) {
            $this->requireChecks($checks + [
                'entrega.aun_pendiente' => $job->state === 'packed' && $job->handed_by === null && $job->handed_at === null
                    && $job->goods_dispatch_id === null && $run->goods_dispatch_id === null,
                'entrega.sin_recibo_o_auditoria' => $receipts->isEmpty() && $events->isEmpty(),
                'expedicion.sin_albaranes' => $dispatches->isEmpty(),
            ]);

            return ['packingHandoffParcels' => self::PARCELS, 'packingHandoffUnits' => self::UNITS, 'packingHandoffDispatches' => 0];
        }

        $dispatch = $dispatches->first();
        $receipt = $receipts->first();
        $handoff = $events->where('event', self::HANDOFF_EVENT);
        $preparation = $events->where('event', self::PREPARATION_EVENT);
        $handoffEvent = $handoff->first();
        $preparationEvent = $preparation->first();
        $checks += [
            'entrega.estado_y_operario' => $job->state === 'handed' && $job->handed_at !== null && (int) $job->handed_by === $operator->id,
            'entrega.recibo_unico' => $receipts->count() === 1,
            'entrega.recibo_y_ambito' => $receipt !== null && $receipt->operation === MobilePackingHandoff::OPERATION
                && (int) $receipt->subject_id === (int) $job->id && (int) $receipt->actor_id === $operator->id
                && (int) $receipt->warehouse_id === (int) $job->warehouse_id && (int) $receipt->client_id === (int) $job->client_id,
            'entrega.recibo_y_correlacion' => $receipt !== null && Str::isUuid($receipt->operation_key)
                && $receipt->operation_key === $receipt->correlation_id && (string) $receipt->completed_at === (string) $job->handed_at,
            'entrega.auditoria_unica' => $handoff->count() === 1 && $handoffEvent?->source === 'mobile'
                && $receipt !== null && $handoffEvent?->correlation_id === $receipt->operation_key
                && (int) $handoffEvent?->user_id === $operator->id && ($handoffEvent->metadata['packing_job_id'] ?? null) === (int) $job->id
                && ($handoffEvent->metadata['parcels'] ?? null) === self::PARCELS && ($handoffEvent->metadata['units'] ?? null) === self::UNITS,
            'expedicion.albaran_unico' => $dispatches->count() === 1,
            'pedido.sigue_en_preparacion' => $run->order->status === MerchandiseRequest::STATUS_PREPARING,
            'expedicion.en_preparacion' => $dispatch?->status === GoodsDispatch::STATUS_PREPARING
                && $dispatch->type === GoodsDispatch::TYPE_REQUEST && $dispatch->shipment_sequence === 1 && (int) $dispatch->created_by === $operator->id,
            'expedicion.trazabilidad_canonica' => $dispatch !== null && (int) $dispatch->merchandise_request_id === (int) $run->merchandise_request_id
                && (int) $job->goods_dispatch_id === $dispatch->id && (int) $run->goods_dispatch_id === $dispatch->id
                && (int) $handoffEvent?->auditable_id === (int) $run->merchandise_request_id && (int) $handoffEvent?->subject_id === $dispatch->id
                && $preparation->count() === 1 && (int) $preparationEvent?->auditable_id === $dispatch->id,
            'expedicion.sin_envio_contabilizado' => $dispatch !== null && $dispatch->sent_at === null && $dispatch->completed_at === null
                && $dispatch->delivery_note_sent_at === null && $dispatch->deca_document_id === null
                && $dispatch->stock_applied_at === null && $dispatch->warehouse_stock_applied_at === null,
            'expedicion.sin_carga_de_manifiesto' => $dispatch !== null && ! DB::table('dispatch_manifest_shipments')
                ->where('goods_dispatch_id', $dispatch->id)->exists(),
            'expedicion.lineas_y_partidas_de_picking' => $dispatch !== null && $this->matchesPreparation($dispatch, $run),
        ];
        $this->requireChecks($checks);

        return [
            'packingHandoffParcels' => self::PARCELS, 'packingHandoffUnits' => self::UNITS, 'packingHandoffDispatches' => 1,
            'packingHandoffReceipts' => 1, 'packingHandoffStockMovements' => 0, 'packingHandoffManifests' => 0,
            'operationKey' => $receipt->operation_key, 'dispatchId' => (string) $dispatch->id,
        ];
    }

    private function matchesPreparation(GoodsDispatch $dispatch, GuidedPickingRun $run): bool
    {
        $picks = $run->lines()->get()->keyBy('merchandise_request_line_id');
        $lines = $dispatch->lines()->with('allocations')->get();
        if ($picks->count() !== self::PARCELS || $lines->count() !== $picks->count()
            || $lines->pluck('source_request_line_id')->unique()->count() !== $picks->count()
            || $lines->sum(fn ($line): int => $line->loadedUnitsTotal()) !== self::UNITS) {
            return false;
        }
        foreach ($lines as $line) {
            $pick = $picks->get($line->source_request_line_id);
            $allocation = $line->allocations->first();
            if ($pick === null || $line->loadedUnitsTotal() !== $pick->picked_units || $line->allocations->count() !== 1
                || $allocation === null || (int) $allocation->stock_pallet_id !== (int) $pick->stock_pallet_id
                || $allocation->loadedPartialUnits() !== $pick->picked_units || $allocation->lot !== $pick->plan['lot']) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, string> */
    private function baseline(object $job, GuidedPickingRun $run): array
    {
        $facts = $this->picking->packingBaseline();
        // El vínculo y su fecha cambian al preparar la salida. El resto de los datos conserva su huella.
        unset($facts['entrega'], $facts['order']);
        $facts['picking_inmutable'] = $this->digest(array_diff_key($run->getRawOriginal(), array_flip(['goods_dispatch_id', 'updated_at'])));
        $facts['pedido_inmutable'] = $this->digest(array_diff_key($run->order->getRawOriginal(), array_flip(['status', 'prepared_by', 'prepared_at', 'updated_at'])));
        $facts['embalado_inmutable'] = $this->digest(array_diff_key((array) $job, array_flip(['state', 'handed_by', 'handed_at', 'goods_dispatch_id', 'updated_at'])));
        $facts['bultos'] = $this->digest(DB::table('packing_parcels')->where('packing_job_id', $job->id)->orderBy('id')->get()->all());
        $facts['auditoria_previa'] = $this->digest(AuditLog::query()->where('client_id', $job->client_id)
            ->whereNotIn('event', [self::HANDOFF_EVENT, self::PREPARATION_EVENT])->orderBy('id')->get()->map->getRawOriginal()->all());

        return $facts;
    }

    private function digest(array $facts): string
    {
        return hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, bool> $checks */
    private function requireChecks(array $checks): void
    {
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePackingHandoffAuditException($failed);
        }
    }

    public function close(): array
    {
        $closed = $this->picking->close();

        return [
            'packingHandoffScopesRetired' => $closed['pickingMultiScopesRetired'],
            'packingHandoffClientArchived' => $closed['pickingMultiArchived'],
        ];
    }

    private function operator(): User
    {
        return User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)->sole();
    }

    private function run(object $job): GuidedPickingRun
    {
        return GuidedPickingRun::query()->where('preparation_uuid', $job->preparation_key)
            ->where('merchandise_request_id', $job->merchandise_request_id)->sole();
    }
}
