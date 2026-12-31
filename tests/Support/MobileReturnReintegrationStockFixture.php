<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Stock\StockAvailability;
use Illuminate\Support\Facades\DB;

final class MobileReturnReintegrationStockFixture
{
    private const DESTINATION = 'RET-DISPONIBLE';

    private const BLOCKED = 'RET-BLOQUEADA';

    private const QUARANTINE = 'RET-CUARENTENA';

    public function __construct(private readonly string $cohort, private readonly bool $hold = false) {}

    public function queueName(): string
    {
        return 'mobile-return-'.($this->hold ? 'hold' : 'reintegration').'-'.strtolower($this->cohort);
    }

    public function usesDedicatedQueue(): bool
    {
        return config('queue.default') === 'database'
            && config('queue.connections.database.connection') === config('database.default')
            && config('queue.connections.database.table') === 'jobs'
            && config('queue.connections.database.queue') === $this->queueName();
    }

    public function seed(ReturnCase $primary, ReturnCase $control, User $admin): array
    {
        OperationalTaskScope::query()->where('client_id', $control->client_id)->where('warehouse_id', $control->warehouse_id)
            ->where('user_id', $admin->id)->sole()->update(['enabled' => false]);
        $accreditation = app(LocationAccreditation::class);
        $destination = Location::query()->create([
            'warehouse_id' => $primary->warehouse_id, 'code' => $this->hold ? self::QUARANTINE : self::DESTINATION,
            'name' => 'Destino sintético acreditado', 'active' => true,
        ]);
        $controlLocation = Location::query()->create([
            'warehouse_id' => $primary->warehouse_id, 'code' => $this->hold ? self::DESTINATION : self::BLOCKED,
            'name' => 'Ubicación sintética de control', 'active' => true,
        ]);
        LocationCapacitySetting::query()->create([
            'location_id' => $destination->id, 'version' => 1,
            'facts' => $accreditation->attribute([
                'use' => ['status' => 'accredited', 'value' => $this->hold ? 'quarantine' : 'available'],
                'product_units' => ['status' => 'accredited', 'value' => 12],
            ], [], $admin),
        ]);
        LocationCapacitySetting::query()->create([
            'location_id' => $controlLocation->id, 'version' => 1,
            'facts' => $accreditation->attribute([
                'use' => ['status' => 'accredited', 'value' => $this->hold ? 'available' : 'blocked'],
            ] + ($this->hold ? ['product_units' => ['status' => 'accredited', 'value' => 12]] : []), [], $admin),
        ]);

        return [
            'destinationId' => (string) $destination->id, 'destinationCode' => $destination->code,
            ($this->hold ? 'nonQuarantineDestinationCode' : 'blockedDestinationCode') => $controlLocation->code,
            'queue' => $this->queueName(),
        ];
    }

    public function audit(ReturnCase $primary, ReturnCase $control, User $admin, bool $consumerStarted): array
    {
        $primaryLine = $primary->lines()->sole();
        $original = $primaryLine->movement;
        $destination = Location::query()->where('warehouse_id', $primary->warehouse_id)
            ->where('code', $this->hold ? self::QUARANTINE : self::DESTINATION)->sole();
        $controlLocation = Location::query()->where('warehouse_id', $primary->warehouse_id)
            ->where('code', $this->hold ? self::DESTINATION : self::BLOCKED)->sole();
        $clients = [$primary->client_id, $control->client_id];
        $receipts = GoodsReceipt::query()->whereIn('client_id', $clients)->get();
        $movements = InventoryMovement::query()->whereIn('client_id', $clients)->where('movement_type', InventoryMovement::RECEIPT)->get();
        $batches = StockPallet::query()->where('location_id', $destination->id)->get();
        $jobs = DB::table('jobs')->where('queue', $this->queueName())->get();
        $accreditation = app(LocationAccreditation::class);
        $expected = $consumerStarted ? (int) $primaryLine->received_units : 0;
        $count = (int) $consumerStarted;
        $holds = ReceiptQuarantineCase::query()->whereIn('warehouse_id', [$primary->warehouse_id, $control->warehouse_id])->get();
        $checks = [
            'stock.destino_acreditado' => $destination->active && $accreditation->operationalUse($destination) === ($this->hold ? LocationUse::Quarantine : LocationUse::Available)
                && ($accreditation->settings($destination)?->facts['product_units']['value'] ?? null) === 12,
            'stock.destino_control' => $controlLocation->active && $accreditation->operationalUse($controlLocation) === ($this->hold ? LocationUse::Available : LocationUse::Blocked),
            'stock.entrada_unica' => $receipts->count() === $count,
            'stock.movimiento_unico' => $movements->count() === $count,
            'stock.partida_unica' => $batches->count() === $count,
            'stock.saldo_titular' => (int) StockPallet::query()->where('client_id', $primary->client_id)->sum('quantity_units') === $expected,
            'stock.saldo_ajeno' => (int) StockPallet::query()->where('client_id', $control->client_id)->sum('quantity_units') === 0,
            'stock.retenciones_esperadas' => $holds->count() === ($this->hold ? $count : 0),
            'stock.sin_alertas' => ! DB::table('stock_alert_events')->whereIn('client_id', $clients)->exists(),
            'cola.aislada' => $this->usesDedicatedQueue(),
            'cola.trabajo_esperado' => $jobs->count() === $count && ! DB::table('failed_jobs')->where('queue', $this->queueName())->exists(),
        ];
        $footprint = [];
        if ($consumerStarted) {
            $receipt = $receipts->first();
            $receiptLines = $receipt?->lines()->get();
            $receiptLine = $receiptLines?->first();
            $movement = $movements->first();
            $batch = $batches->first();
            $job = $jobs->first();
            $jobData = $job === null ? [] : json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
            $audit = $receipt === null ? collect() : AuditLog::query()->where('event', 'goods_receipt_confirmed')->where('auditable_type', $receipt->getMorphClass())
                ->where('auditable_id', $receipt->id)->get();
            $confirmation = $audit->first();
            $checks += [
                'stock.entrada_confirmada' => $receipt !== null && $receipt->id === $primaryLine->goods_receipt_id
                    && (int) $receipt->client_id === (int) $primary->client_id && (int) $receipt->created_by === $admin->id
                    && (int) $receipt->confirmed_by === $admin->id && $receipt->isConfirmed() && $receipt->hasStockApplied()
                    && $receipt->notify_on_confirmation !== true && $receipt->external_document_number === $primary->external_reference
                    && $receipt->receipt_number === 'DEV-'.$primary->id.'-'.$primaryLine->id,
                'stock.linea_trazada' => $receiptLines?->count() === 1 && (int) $receiptLine->item_id === (int) $original->item_id
                    && (int) $receiptLine->location_id === $destination->id && (int) $receiptLine->quantity_units === $expected
                    && $receiptLine->lot === $original->lot && (int) $receiptLine->units_per_pallet === 10
                    && $receiptLine->pallet_count !== null && (int) $receiptLine->pallet_count === 0 && (int) $receiptLine->peak_1 === $expected,
                'stock.movimiento_trazado' => $receipt !== null && $receiptLine !== null && $movement !== null && $batch !== null
                    && $movement->source_type === $receipt->getMorphClass() && (int) $movement->source_id === $receipt->id
                    && (int) $movement->source_line_id === $receiptLine->id && (int) $movement->stock_pallet_id === $batch->id
                    && (int) $movement->client_id === (int) $primary->client_id && (int) $movement->item_id === (int) $original->item_id
                    && (int) $movement->to_location_id === $destination->id && (int) $movement->to_warehouse_id === (int) $primary->warehouse_id
                    && (int) $movement->units_before === 0 && (int) $movement->units_after === $expected
                    && (int) $movement->units_delta === $expected && $movement->lot === $original->lot,
                'stock.partida_trazada' => $batch !== null && (int) $batch->client_id === (int) $primary->client_id
                    && (int) $batch->item_id === (int) $original->item_id && $batch->goods_receipt_id === $receipt?->id
                    && $batch->status === ($this->hold ? StockPallet::STATUS_BLOCKED : StockPallet::STATUS_AVAILABLE)
                    && $batch->active && $batch->lot === $original->lot
                    && (int) $batch->quantity_units === $expected && (int) $batch->peak_1 === $expected,
                'stock.auditoria_entrada' => $audit->count() === 1 && (int) $confirmation->user_id === $admin->id
                    && (int) $confirmation->client_id === (int) $primary->client_id && $confirmation->correlation_id === $movement?->correlation_id,
                'cola.evaluacion_stock' => $job !== null && (int) $job->attempts === 0 && $job->reserved_at === null
                    && ($jobData['data']['commandName'] ?? null) === EvaluateStockAlertsJob::class
                    && ($jobData['data']['command'] ?? null) === serialize(new EvaluateStockAlertsJob((int) $primary->client_id, (int) $original->item_id)),
            ];
            $footprint = [
                'receipt' => $receipt?->id, 'movement' => $movement?->id, 'batch' => $batch?->id,
                'confirmation' => $confirmation?->id, 'job' => $job?->id,
            ];
            if ($this->hold) {
                $hold = $holds->first();
                $quarantineAudits = $hold === null ? collect() : AuditLog::query()->where('auditable_type', $hold->getMorphClass())
                    ->where('auditable_id', $hold->id)->whereIn('event', ['receipt_damage_recorded', 'receipt_quarantine_held'])->get();
                $damageAudit = $quarantineAudits->firstWhere('event', 'receipt_damage_recorded');
                $holdAudit = $quarantineAudits->firstWhere('event', 'receipt_quarantine_held');
                $checks += [
                    'stock.cuarentena_vinculada' => $hold !== null && $receipt !== null && $receiptLine !== null && $batch !== null
                        && (int) $hold->goods_receipt_id === $receipt->id && (int) $hold->goods_receipt_line_id === $receiptLine->id
                        && (int) $hold->warehouse_id === (int) $primary->warehouse_id && (int) $hold->stock_pallet_id === $batch->id
                        && $hold->status === ReceiptQuarantineCase::HELD && $hold->held_at !== null && $hold->released_at === null
                        && (int) $hold->recorded_by === $admin->id && $hold->quantity_units === $expected
                        && $hold->evidence_path === $primaryLine->evidence_path && $hold->evidence_hash === $primaryLine->evidence_hash
                        && $hold->evidence_mime === $primaryLine->evidence_mime && $hold->reason === $primaryLine->decision_reason,
                    'stock.movimiento_bloqueado' => ($movement?->metadata['status_after'] ?? null) === StockPallet::STATUS_BLOCKED
                        && ($movement?->metadata['quarantine_case_id'] ?? null) === $hold?->id,
                    'stock.sin_disponibles_nuevas' => $batch !== null && app(StockAvailability::class)->eligibleUnits($batch) === 0,
                    'stock.auditoria_cuarentena' => $quarantineAudits->count() === 2 && $damageAudit !== null && $holdAudit !== null
                        && (int) $damageAudit->user_id === $admin->id && (int) $holdAudit->user_id === $admin->id
                        && ($damageAudit->metadata['operation_key'] ?? null) === $hold?->operation_key
                        && $holdAudit->correlation_id === $movement?->correlation_id,
                ];
                $footprint += ['receiptLine' => $receiptLine?->id, 'quarantine' => $hold?->id,
                    'damageAudit' => $damageAudit?->id, 'holdAudit' => $holdAudit?->id];
            }
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed, $this->hold ? 'hold' : 'decide');
        }

        return $footprint;
    }
}
