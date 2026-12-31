<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Stock\PackingStation;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePackingParcelVoids
{
    public const OPERATION = 'packing.parcel.void';

    public const EVENT = 'packing.parcel_voided';

    private const PAGE_SIZE = 20;

    public function __construct(private readonly PackingStation $packing, private readonly AuditLogService $audit) {}

    public function corrections(User $actor, int $id, int $page, ?string $code): array
    {
        return DB::transaction(function () use ($actor, $id, $page, $code): array {
            $job = $this->packing->job($actor, $id);
            abort_unless($job->state === 'pending', 409);
            $this->packing->assertWritable($job, currentRead: false);
            $order = $this->order($job);
            $revision = $this->jobRevision($job, $order);
            $parcels = $this->packing->parcelLabels($id, $page, self::PAGE_SIZE, $code);

            return [
                'jobId' => (string) $job->id, 'clientId' => (string) $job->client_id, 'warehouseId' => (string) $job->warehouse_id,
                'items' => $parcels->getCollection()->map(fn (object $parcel): array => [
                    'parcelId' => (string) $parcel->id, 'code' => $parcel->code,
                    'units' => array_sum($this->packing->decode($parcel->contents)),
                    'precondition' => $this->precondition($revision, $parcel),
                ])->values(),
                'page' => $page, 'nextPage' => $parcels->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    /** The caller locks the actor and session until Packing, receipt and audit commit. */
    public function void(User $actor, int $id, int $parcelId, string $key, string $code, string $precondition): array
    {
        $job = $this->packing->job($actor, $id, lock: true);
        $client = Client::query()->whereKey($job->client_id)->where('active', true)->sharedLock()->first(['id']);
        $warehouse = Warehouse::query()->whereKey($job->warehouse_id)->where('active', true)
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $job->client_id))
            ->sharedLock()->first(['id']);
        abort_unless($client !== null && $warehouse !== null, 404);

        $fingerprint = hash('sha256', json_encode([self::OPERATION, $id, $parcelId, $code, $precondition], JSON_THROW_ON_ERROR));
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $job->client_id,
                'warehouse_id' => $job->warehouse_id, 'operation' => self::OPERATION, 'subject_id' => $parcelId,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $job->client_id
                && (int) $receipt->warehouse_id === (int) $job->warehouse_id, 404);
            if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $parcelId
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($job, $receipt);
        }

        abort_unless($job->state === 'pending', 409);
        $this->packing->assertWritable($job);
        $order = $this->order($job, currentRead: true);
        $revision = $this->jobRevision($job, $order, currentRead: true);
        $parcelQuery = $this->parcel($job, $parcelId);
        $parcel = (clone $parcelQuery)->lockForUpdate()->firstOrFail(['id', 'code', 'contents', 'voided_at']);
        abort_unless($parcel->voided_at === null && $parcel->code === $code
            && hash_equals($this->precondition($revision, $parcel), $precondition), 409);
        $units = array_sum($this->packing->decode($parcel->contents));

        $this->packing->voidParcel($actor, $id, $parcelId);
        $voided = $parcelQuery->sharedLock()->firstOrFail(['voided_by', 'voided_at']);
        abort_unless($voided->voided_at !== null && (int) $voided->voided_by === $actor->id, 409);
        $this->audit->record(
            self::EVENT, 'packing', 'Bulto de packing anulado en Mobile.',
            auditable: $order, user: $actor, clientId: $job->client_id,
            oldValues: ['state' => 'registered'], newValues: ['state' => 'voided'],
            metadata: ['packing_job_id' => $id, 'packing_parcel_id' => $parcelId, 'code' => $code, 'returned_units' => $units],
            correlationId: $key, source: 'mobile',
        );
        $receipts->update(['completed_at' => $voided->voided_at]);

        return $this->receipt($job, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $id, string $key): array
    {
        $job = $this->packing->job($actor, $id, lock: true);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('actor_id', $actor->id)->where('client_id', $job->client_id)->where('warehouse_id', $job->warehouse_id)
            ->sharedLock()->firstOrFail();

        return $this->receipt($job, $receipt);
    }

    private function order(object $job, bool $currentRead = false): MerchandiseRequest
    {
        return MerchandiseRequest::query()->where('client_id', $job->client_id)
            ->when($currentRead, fn ($query) => $query->sharedLock())->findOrFail($job->merchandise_request_id);
    }

    private function jobRevision(object $job, MerchandiseRequest $order, bool $currentRead = false): array
    {
        $reopened = AuditLog::query()->where('event', 'packing.reopened')->where('auditable_type', $order->getMorphClass())
            ->where('auditable_id', $order->id)->where('metadata->packing_job_id', (int) $job->id)
            ->when($currentRead, fn ($query) => $query->sharedLock())->latest('id')->value('id');

        return [$job->id, $job->client_id, $job->warehouse_id, $job->lines, $reopened];
    }

    private function precondition(array $revision, object $parcel): string
    {
        return hash('sha256', json_encode([$revision, $parcel->id, $parcel->code, $parcel->contents], JSON_THROW_ON_ERROR));
    }

    private function parcel(object $job, int $parcelId): Builder
    {
        return DB::table('packing_parcels')->where('packing_job_id', $job->id)->where('id', $parcelId);
    }

    private function receipt(object $job, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $parcel = $this->parcel($job, (int) $receipt->subject_id)->where('voided_by', $receipt->actor_id)
            ->where('voided_at', $receipt->completed_at)->sharedLock()->firstOrFail(['id', 'code']);
        $event = AuditLog::query()->where('event', self::EVENT)->where('source', 'mobile')
            ->where('correlation_id', $receipt->correlation_id)->where('user_id', $receipt->actor_id)
            ->where('client_id', $job->client_id)->where('auditable_type', (new MerchandiseRequest)->getMorphClass())
            ->where('auditable_id', $job->merchandise_request_id)->sharedLock()->firstOrFail();
        abort_unless((int) ($event->metadata['packing_job_id'] ?? 0) === (int) $job->id
            && (int) ($event->metadata['packing_parcel_id'] ?? 0) === (int) $parcel->id
            && ($event->metadata['code'] ?? null) === $parcel->code && (int) ($event->metadata['returned_units'] ?? 0) > 0, 404);

        return [
            'operationKey' => $receipt->operation_key, 'jobId' => (string) $job->id, 'parcelId' => (string) $parcel->id,
            'code' => $parcel->code, 'state' => 'voided', 'returnedUnits' => (int) $event->metadata['returned_units'],
            'recordedAt' => CarbonImmutable::parse($receipt->completed_at, 'UTC')->toIso8601ZuluString(),
            'correlationId' => $receipt->correlation_id,
        ];
    }
}
