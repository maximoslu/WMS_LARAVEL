<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\PackingStation;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class MobilePackingReopen
{
    public const OPERATION = 'packing.reopen';

    public function __construct(private readonly PackingStation $packing) {}

    public function context(User $actor, int $id): array
    {
        return DB::transaction(function () use ($actor, $id): array {
            $job = $this->packing->job($actor, $id);
            $order = $this->order($job);

            return [
                'jobId' => (string) $job->id, 'clientId' => (string) $job->client_id, 'warehouseId' => (string) $job->warehouse_id,
                'orderReference' => $order->referenceCode(), 'state' => $job->state,
                'precondition' => $this->precondition($job, $order),
            ];
        });
    }

    /** The caller locks the actor and session in the same transaction. */
    public function reopen(User $actor, int $id, string $key, string $precondition, string $reason): array
    {
        $job = $this->packing->job($actor, $id, lock: true);
        $client = Client::query()->whereKey($job->client_id)->where('active', true)->sharedLock()->first(['id']);
        $warehouse = Warehouse::query()->whereKey($job->warehouse_id)->where('active', true)
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $job->client_id))
            ->sharedLock()->first(['id']);
        abort_unless($client !== null && $warehouse !== null, 404);

        $fingerprint = hash('sha256', json_encode([self::OPERATION, $id, $precondition, $reason], JSON_THROW_ON_ERROR));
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

            return $this->receipt($receipt);
        }

        $order = $this->order($job, currentRead: true);
        $current = $this->precondition($job, $order, currentRead: true);
        abort_unless($current !== null && hash_equals($current, $precondition), 409);
        $events = $this->events($order, $id)->where('correlation_id', $key);
        if ((clone $events)->sharedLock()->first() !== null) {
            throw new MobileProblem(409, 'idempotency_conflict');
        }

        $this->packing->reopen($actor, $id, $reason, $key, source: 'mobile');
        $event = $events->where('user_id', $actor->id)->where('source', 'mobile')->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->occurred_at]);

        return $this->receipt($receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $id, string $key): array
    {
        $job = $this->packing->job($actor, $id, lock: true);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)
            ->where('subject_id', $id)->where('operation', self::OPERATION)->where('actor_id', $actor->id)
            ->where('client_id', $job->client_id)->where('warehouse_id', $job->warehouse_id)->sharedLock()->firstOrFail();

        return $this->receipt($receipt);
    }

    private function precondition(object $job, MerchandiseRequest $order, bool $currentRead = false): ?string
    {
        if ($job->state !== 'packed' || $job->packed_at === null || $job->goods_dispatch_id !== null) {
            return null;
        }
        try {
            $this->packing->assertWritable($job, $currentRead);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return null;
        }
        $lastReopen = $this->events($order, (int) $job->id)
            ->when($currentRead, fn ($events) => $events->sharedLock())->latest('id')->value('id');

        return hash('sha256', json_encode([
            (string) $job->id, $job->packed_at, $job->packed_by, $lastReopen,
            $this->packing->parcels((int) $job->id, $currentRead),
        ], JSON_THROW_ON_ERROR));
    }

    private function order(object $job, bool $currentRead = false): MerchandiseRequest
    {
        return MerchandiseRequest::query()->where('client_id', $job->client_id)
            ->when($currentRead, fn ($query) => $query->sharedLock())->findOrFail($job->merchandise_request_id);
    }

    private function events(MerchandiseRequest $order, int $job): Builder
    {
        return AuditLog::query()->where('event', 'packing.reopened')->where('auditable_type', $order->getMorphClass())
            ->where('auditable_id', $order->id)->where('client_id', $order->client_id)->where('metadata->packing_job_id', $job);
    }

    private function receipt(object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);

        return [
            'operationKey' => $receipt->operation_key, 'jobId' => (string) $receipt->subject_id, 'state' => 'reopened',
            'recordedAt' => CarbonImmutable::parse($receipt->completed_at, 'UTC')->toIso8601ZuluString(),
            'correlationId' => $receipt->correlation_id,
        ];
    }
}
