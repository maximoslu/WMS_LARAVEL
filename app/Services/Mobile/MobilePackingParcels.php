<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Stock\PackingStation;
use App\Support\Mobile\MobileProblem;
use App\Support\Stock\LotNormalizer;
use App\Support\WmsLineType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class MobilePackingParcels
{
    public const EVENT = 'packing.parcel_added';

    public function __construct(private readonly PackingStation $packing, private readonly AuditLogService $audit) {}

    public function context(User $actor, int $jobId, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $jobId, $page, $limit): array {
            $job = $this->packing->job($actor, $jobId);
            $this->packing->assertWritable($job, currentRead: false);
            abort_unless($job->state === 'pending', 409);
            $order = $this->order($job);
            $remaining = array_filter($this->packing->remaining($job), fn ($quantity): bool => $quantity > 0);
            $plans = array_column($this->packing->decode($job->lines), null, 'line_id');
            $rows = $this->unitLines($order)->whereKey(array_keys($remaining))
                ->orderBy('id')->simplePaginate($limit, page: $page);

            return [
                'jobId' => (string) $job->id, 'clientId' => (string) $job->client_id,
                'warehouseId' => (string) $job->warehouse_id, 'orderReference' => $order->referenceCode(),
                'lines' => $rows->getCollection()->map(function (MerchandiseRequestLine $line) use ($plans, $remaining): array {
                    $plan = $plans[$line->id];

                    return [
                        'id' => (string) $line->id, 'sku' => $plan['sku'], 'description' => $plan['description'] ?? null,
                        'lot' => filled($plan['lot'] ?? null) && $plan['lot'] !== LotNormalizer::NO_LOT ? $plan['lot'] : null,
                        'remainingUnits' => (int) $remaining[$line->id],
                    ];
                })->all(),
                'page' => $page, 'nextPage' => $rows->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    /** The caller locks the actor and Mobile session until the parcel and its proof commit. */
    public function store(User $actor, int $jobId, array $input, string $key): array
    {
        $job = $this->packing->job($actor, $jobId, lock: true);
        $client = Client::query()->whereKey($job->client_id)->where('active', true)->sharedLock()->first(['id']);
        $warehouse = Warehouse::query()->whereKey($job->warehouse_id)->where('active', true)
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $job->client_id))
            ->sharedLock()->first(['id']);
        abort_unless($client !== null && $warehouse !== null, 404);
        $order = $this->order($job);
        $parcels = DB::table('packing_parcels')->where('operation_key', $key);
        $previous = (clone $parcels)->sharedLock()->first();
        if ($previous !== null) {
            $this->proof($actor, $job, $previous, $key);
        } else {
            abort_unless($this->unitLines($order)->whereKey($input['lineId'])->sharedLock()->first(['id']) !== null, 422);
        }

        try {
            $code = $this->packing->add($actor, $jobId, [
                'packaging' => $input['packaging'], 'weight_g' => $input['weightGrams'], 'length_mm' => $input['lengthMm'],
                'width_mm' => $input['widthMm'], 'height_mm' => $input['heightMm'],
            ], [(int) $input['lineId'] => $input['quantityUnits']], $key, evidence: null);
        } catch (HttpExceptionInterface $exception) {
            if ($previous !== null && $exception->getStatusCode() === 409) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }
            throw $exception;
        }

        $parcel = $previous ?? $parcels->where('code', $code)->sharedLock()->firstOrFail();
        if ($previous === null) {
            $this->audit->record(
                self::EVENT, 'packing', 'Bulto registrado en Mobile.',
                auditable: $order, user: $actor, clientId: $job->client_id,
                newValues: ['line_id' => (int) $input['lineId'], 'units' => $input['quantityUnits']],
                metadata: ['packing_job_id' => $job->id, 'packing_parcel_id' => $parcel->id],
                correlationId: $key, source: 'mobile',
            );
        }

        return $this->receipt($parcel);
    }

    public function operation(User $actor, int $jobId, string $key): array
    {
        $job = $this->packing->job($actor, $jobId);
        $parcel = DB::table('packing_parcels')->where('operation_key', $key)->where('packing_job_id', $jobId)
            ->where('user_id', $actor->id)->firstOrFail();
        $this->proof($actor, $job, $parcel, $key);

        return $this->receipt($parcel);
    }

    private function order(object $job): MerchandiseRequest
    {
        return MerchandiseRequest::query()->where('client_id', $job->client_id)->findOrFail($job->merchandise_request_id);
    }

    private function unitLines(MerchandiseRequest $order): HasMany
    {
        return $order->lines()->where('line_type', WmsLineType::UNIT)->whereNull('box_package');
    }

    private function proof(User $actor, object $job, object $parcel, string $key): void
    {
        abort_unless((int) $parcel->user_id === $actor->id && (int) $parcel->packing_job_id === (int) $job->id, 404);
        $event = AuditLog::query()->where('event', self::EVENT)->where('source', 'mobile')
            ->where('correlation_id', $key)->where('user_id', $actor->id)->where('client_id', $job->client_id)
            ->where('auditable_type', (new MerchandiseRequest)->getMorphClass())->where('auditable_id', $job->merchandise_request_id)
            ->firstOrFail();
        abort_unless((int) ($event->metadata['packing_job_id'] ?? 0) === (int) $job->id
            && (int) ($event->metadata['packing_parcel_id'] ?? 0) === (int) $parcel->id, 404);
    }

    private function receipt(object $parcel): array
    {
        $contents = $this->packing->decode($parcel->contents);
        abort_unless(count($contents) === 1, 404);
        $line = array_key_first($contents);

        return [
            'operationKey' => $parcel->operation_key, 'jobId' => (string) $parcel->packing_job_id,
            'parcelId' => (string) $parcel->id, 'labelCode' => $parcel->code,
            'lineId' => (string) $line, 'quantityUnits' => (int) $contents[$line], 'packaging' => $parcel->packaging,
            'weightGrams' => (int) $parcel->weight_g, 'lengthMm' => (int) $parcel->length_mm,
            'widthMm' => (int) $parcel->width_mm, 'heightMm' => (int) $parcel->height_mm,
            'state' => $parcel->voided_at === null ? 'registered' : 'voided',
            'recordedAt' => CarbonImmutable::parse($parcel->created_at, 'UTC')->toIso8601ZuluString(),
            'voidedAt' => $parcel->voided_at === null ? null : CarbonImmutable::parse($parcel->voided_at, 'UTC')->toIso8601ZuluString(),
            'correlationId' => $parcel->operation_key,
        ];
    }
}
