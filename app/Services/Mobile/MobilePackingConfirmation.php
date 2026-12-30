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
use App\Support\WmsLineType;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePackingConfirmation
{
    public const OPERATION = 'packing.confirm';

    public const EVENT = 'packing.confirmed';

    public function __construct(private readonly PackingStation $packing, private readonly AuditLogService $audit) {}

    public function context(User $actor, int $id): array
    {
        return DB::transaction(function () use ($actor, $id): array {
            $job = $this->packing->job($actor, $id);
            abort_unless($this->packing->profile($job->client_id, $job->warehouse_id)?->enabled, 409);

            return $this->readiness($job, $this->order($job));
        });
    }

    /** The caller locks the actor and Mobile session until the transition, proof and audit commit. */
    public function confirm(User $actor, int $id, string $key, string $precondition): array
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

            return $this->receipt($receipt);
        }

        abort_unless($job->state === 'pending', 409);
        $order = $this->order($job, currentRead: true);
        $ready = $this->readiness($job, $order, currentRead: true);
        abort_unless($ready['precondition'] !== null && hash_equals($ready['precondition'], $precondition), 409);

        $this->packing->advance($actor, $id, 'confirm');
        $packedAt = DB::table('packing_jobs')->where('id', $id)->sharedLock()->value('packed_at');
        $this->audit->record(
            self::EVENT, 'packing', 'Packing confirmado en Mobile.',
            auditable: $order, user: $actor, clientId: $job->client_id,
            oldValues: ['state' => 'pending'], newValues: ['state' => 'packed', 'packed_at' => $packedAt],
            metadata: ['packing_job_id' => $id, 'parcels' => $ready['parcels']], correlationId: $key, source: 'mobile',
        );
        $receipts->update(['completed_at' => $packedAt]);

        return $this->receipt($receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $id, string $key): array
    {
        $job = $this->packing->job($actor, $id);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('subject_id', $id)
            ->where('operation', self::OPERATION)->where('actor_id', $actor->id)
            ->where('client_id', $job->client_id)->where('warehouse_id', $job->warehouse_id)->firstOrFail();

        return $this->receipt($receipt);
    }

    private function readiness(object $job, MerchandiseRequest $order, bool $currentRead = false): array
    {
        $parcels = $this->packing->parcels($job->id, $currentRead);
        $remaining = $this->packing->remainingFromParcels($job, $parcels);
        $precondition = null;
        if ($job->state === 'pending' && $parcels !== [] && $remaining !== [] && array_filter($remaining) === []) {
            $this->packing->assertWritable($job, $currentRead);
            $unitLines = $order->lines()->whereKey(array_keys($remaining))->where('line_type', WmsLineType::UNIT)
                ->whereNull('box_package')->when($currentRead, fn ($query) => $query->sharedLock())->pluck('id');
            if ($unitLines->count() === count($remaining)) {
                $reopened = AuditLog::query()->where('event', 'packing.reopened')->where('auditable_type', $order->getMorphClass())
                    ->where('auditable_id', $order->id)->where('metadata->packing_job_id', (int) $job->id)
                    ->when($currentRead, fn ($query) => $query->sharedLock())->latest('id')->value('id');
                $precondition = hash('sha256', json_encode([
                    (int) $job->id, (int) $reopened, $job->lines, array_column($parcels, 'contents', 'id'),
                ], JSON_THROW_ON_ERROR));
            }
        }

        return [
            'jobId' => (string) $job->id, 'clientId' => (string) $job->client_id, 'warehouseId' => (string) $job->warehouse_id,
            'orderReference' => $order->referenceCode(), 'state' => $job->state, 'parcels' => count($parcels),
            'remainingUnits' => max(0, array_sum($remaining)), 'precondition' => $precondition,
        ];
    }

    private function order(object $job, bool $currentRead = false): MerchandiseRequest
    {
        return MerchandiseRequest::query()->where('client_id', $job->client_id)
            ->when($currentRead, fn ($query) => $query->sharedLock())->findOrFail($job->merchandise_request_id);
    }

    private function receipt(object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);

        return [
            'operationKey' => $receipt->operation_key, 'jobId' => (string) $receipt->subject_id, 'state' => 'packed',
            'recordedAt' => CarbonImmutable::parse($receipt->completed_at, 'UTC')->toIso8601ZuluString(),
            'correlationId' => $receipt->correlation_id,
        ];
    }
}
