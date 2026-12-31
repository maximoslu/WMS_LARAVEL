<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Stock\GuidedDispatchPreparation;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PackingStation;
use App\Support\Mobile\MobileProblem;
use App\Support\WmsLineType;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePackingHandoff
{
    public const OPERATION = 'packing.handoff';

    private const EVENT = 'packing.handed_off';

    public function __construct(
        private readonly PackingStation $packing,
        private readonly GuidedDispatchPreparation $preparation,
        private readonly AuditLogService $audit,
    ) {}

    public function context(User $actor, int $id): array
    {
        return DB::transaction(function () use ($actor, $id): array {
            $job = $this->packing->job($actor, $id);

            return $this->readiness($job, $this->order($job), $this->packing->guidedPreparation($job));
        });
    }

    /** The caller locks the actor and session in the handoff transaction. */
    public function handoff(User $actor, int $id, string $key, string $precondition): array
    {
        $job = $this->packing->job($actor, $id, lock: true);
        $client = Client::query()->whereKey($job->client_id)->where('active', true)->sharedLock()->first(['id']);
        $warehouse = Warehouse::query()->whereKey($job->warehouse_id)->where('active', true)
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $job->client_id))
            ->sharedLock()->first(['id']);
        abort_unless($client !== null && $warehouse !== null, 404);

        $fingerprint = hash('sha256', json_encode([self::OPERATION, $id, $precondition], JSON_THROW_ON_ERROR));
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $job->client_id,
                'warehouse_id' => $job->warehouse_id, 'operation' => self::OPERATION, 'subject_id' => $id,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $job->client_id
                && (int) $receipt->warehouse_id === (int) $job->warehouse_id, 404);
            if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $id
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($job, $receipt);
        }

        $run = $this->packing->guidedPreparation($job, currentRead: true);
        $order = $this->order($job, currentRead: true);
        $ready = $this->readiness($job, $order, $run, currentRead: true);
        abort_unless($run !== null && $ready['precondition'] !== null && hash_equals($ready['precondition'], $precondition), 409);
        $this->packing->assertWritable($job);
        abort_unless($this->preparation->open($run, $actor) === $id, 409);
        $dispatchId = (int) $run->newQuery()->whereKey($run->id)->sharedLock()->value('goods_dispatch_id');
        $dispatch = GoodsDispatch::query()->whereKey($dispatchId)->where('client_id', $job->client_id)
            ->where('merchandise_request_id', $order->id)->where('status', GoodsDispatch::STATUS_PREPARING)
            ->whereNull('stock_applied_at')->whereNull('warehouse_stock_applied_at')->lockForUpdate()->firstOrFail();
        $this->packing->advance($actor, $id, 'handoff', $dispatchId);
        $recorded = DB::table('packing_jobs')->where('id', $id)->sharedLock()->first(['handed_at', 'goods_dispatch_id']);
        abort_unless($recorded?->handed_at !== null && (int) $recorded->goods_dispatch_id === $dispatchId, 409);
        $this->audit->record(
            self::EVENT, 'packing', 'Bultos entregados a preparación de expedición en Mobile.',
            auditable: $order, subject: $dispatch, user: $actor, clientId: $job->client_id,
            oldValues: ['state' => 'packed'], newValues: ['state' => 'handed'],
            metadata: ['packing_job_id' => $id, 'parcels' => $ready['parcels'], 'units' => $ready['units']],
            correlationId: $key, source: 'mobile',
        );
        $receipts->update(['completed_at' => $recorded->handed_at]);

        return $this->receipt($job, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $id, string $key): array
    {
        $job = $this->packing->job($actor, $id, lock: true);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)
            ->where('subject_id', $id)->where('operation', self::OPERATION)->where('actor_id', $actor->id)
            ->where('client_id', $job->client_id)->where('warehouse_id', $job->warehouse_id)->sharedLock()->firstOrFail();

        return $this->receipt($job, $receipt);
    }

    private function readiness(object $job, MerchandiseRequest $order, ?GuidedPickingRun $run, bool $currentRead = false): array
    {
        $parcels = $this->packing->parcels((int) $job->id, $currentRead);
        $remaining = $this->packing->remainingFromParcels($job, $parcels);
        $units = array_sum(array_column($this->packing->decode($job->lines), 'quantity'));
        $precondition = null;
        if (GuidedPicking::enabled() && $run !== null && $run->goods_dispatch_id === null && $job->goods_dispatch_id === null
            && $job->state === 'packed' && $job->packed_at !== null && $parcels !== [] && $units > 0
            && $remaining !== [] && array_filter($remaining) === []
            && $this->packing->profile((int) $job->client_id, (int) $job->warehouse_id, $currentRead)?->enabled
            && $order->openDispatch()->when($currentRead, fn ($query) => $query->sharedLock())->first(['id']) === null) {
            $lines = $order->lines()->whereKey(array_keys($remaining))->where('line_type', WmsLineType::UNIT)
                ->whereNull('box_package')->when($currentRead, fn ($query) => $query->sharedLock())->pluck('id');
            if ($lines->count() === count($remaining)) {
                $precondition = hash('sha256', json_encode([
                    (string) $job->id, (string) $run->id, $job->packed_at, $job->lines, $parcels,
                ], JSON_THROW_ON_ERROR));
            }
        }

        return [
            'jobId' => (string) $job->id, 'clientId' => (string) $job->client_id, 'warehouseId' => (string) $job->warehouse_id,
            'orderReference' => $order->referenceCode(), 'parcels' => count($parcels), 'units' => $units,
            'precondition' => $precondition,
        ];
    }

    private function order(object $job, bool $currentRead = false): MerchandiseRequest
    {
        return MerchandiseRequest::query()->where('client_id', $job->client_id)
            ->when($currentRead, fn ($query) => $query->sharedLock())->findOrFail($job->merchandise_request_id);
    }

    private function receipt(object $job, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = AuditLog::query()->where('event', self::EVENT)->where('source', 'mobile')
            ->where('correlation_id', $receipt->correlation_id)->where('user_id', $receipt->actor_id)
            ->where('client_id', $job->client_id)->where('auditable_type', (new MerchandiseRequest)->getMorphClass())
            ->where('auditable_id', $job->merchandise_request_id)->where('subject_type', (new GoodsDispatch)->getMorphClass())
            ->sharedLock()->firstOrFail();
        abort_unless((int) ($event->metadata['packing_job_id'] ?? 0) === (int) $job->id, 404);

        return [
            'operationKey' => $receipt->operation_key, 'jobId' => (string) $job->id,
            'dispatchId' => (string) $event->subject_id, 'state' => 'handed',
            'parcels' => (int) $event->metadata['parcels'], 'units' => (int) $event->metadata['units'],
            'recordedAt' => CarbonImmutable::parse($receipt->completed_at, 'UTC')->toIso8601ZuluString(),
            'correlationId' => $receipt->correlation_id,
        ];
    }
}
