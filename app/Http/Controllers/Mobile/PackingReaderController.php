<?php

namespace App\Http\Controllers\Mobile;

use App\Models\AuditLog;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\PackingStation;
use App\Support\Stock\LogisticBarcode;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class PackingReaderController
{
    private const AUDIT_EVENTS = [
        'packing.parcel_added' => 'parcel_registered',
        'packing.confirmed' => 'packing_confirmed',
        'packing.handed_off' => 'handed_to_preparation',
        'packing.reopened' => 'packing_reopened',
    ];

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $access,
        private readonly PackingStation $packing,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->visible($request->user());
        $page = (int) ($request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000']])['page'] ?? 1);
        $jobs = $query->orderByRaw("CASE job.state WHEN 'pending' THEN 0 WHEN 'packed' THEN 1 ELSE 2 END")
            ->orderByDesc('job.id')->simplePaginate(24, page: $page);
        $records = $jobs->getCollection();
        $orders = MerchandiseRequest::query()->whereKey($records->pluck('merchandise_request_id')->all())->get()->keyBy('id');

        return response()->json([
            'items' => $records->map(fn (object $job): array => $this->summary($job, $orders->get($job->merchandise_request_id)))->values(),
            'page' => $page,
            'nextPage' => $jobs->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ]);
    }

    public function show(Request $request, string $packingId): JsonResponse
    {
        $actor = $request->user();
        $query = $this->visible($actor);
        $id = filter_var($packingId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $detail = DB::transaction(function () use ($query, $actor, $id): array {
            $visible = $query->where('job.id', $id)->firstOrFail();
            $job = $this->packing->job($actor, $id);
            $order = MerchandiseRequest::query()->where('client_id', $job->client_id)->findOrFail($job->merchandise_request_id);

            return $this->summary($visible, $order) + [
                'remainingUnits' => max(0, array_sum($this->packing->remaining($job))),
                'instructions' => $job->instructions,
            ];
        });

        return response()->json($detail);
    }

    public function labels(Request $request, int $job): JsonResponse
    {
        abort_unless(config('mobile.packing_labels_read') === true, 404);
        $query = $this->visible($request->user());
        $pagination = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($pagination['page'] ?? 1);
        $limit = (int) ($pagination['limit'] ?? 20);
        $labels = DB::transaction(function () use ($query, $job, $page, $limit): array {
            $record = $this->labelJob($query, $job);
            $order = MerchandiseRequest::query()->where('client_id', $record->client_id)->findOrFail($record->merchandise_request_id);
            $parcels = $this->packing->parcelLabels($job, $page, $limit);

            return [
                'jobId' => (string) $record->id,
                'clientId' => (string) $record->client_id,
                'warehouseId' => (string) $record->warehouse_id,
                'orderReference' => $order->referenceCode(),
                'items' => $parcels->getCollection()->map(fn (object $parcel): array => [
                    'id' => (string) $parcel->id,
                    'code' => $parcel->code,
                    'packaging' => $parcel->packaging,
                    'packagingLabel' => PackingStation::PACKAGING[$parcel->packaging],
                    'units' => array_sum($this->packing->decode($parcel->contents)),
                    'weightGrams' => (int) $parcel->weight_g,
                    'lengthMm' => (int) $parcel->length_mm,
                    'widthMm' => (int) $parcel->width_mm,
                    'heightMm' => (int) $parcel->height_mm,
                ])->all(),
                'page' => $page,
                'nextPage' => $parcels->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });

        return response()->json($labels)->header('Cache-Control', 'private, no-store');
    }

    public function barcode(Request $request, int $job, int $parcel, MobileSessionService $sessions): JsonResponse
    {
        abort_unless($this->mobile->packingBarcodePreviewEnabled(), 404);
        $preview = $sessions->withLockedActor($request, function (User $actor) use ($request, $job, $parcel): array {
            $query = $this->visible($actor);
            abort_unless($request->query() === [], 422);
            $record = $this->labelJob($query, $job, currentRead: true);
            abort_unless($this->access->allows($actor, (int) $record->client_id, (int) $record->warehouse_id, lock: true), 404);
            $label = $this->packing->parcelForLabel($job, $parcel, currentRead: true);
            try {
                $drawing = LogisticBarcode::packingBars($label->code);
            } catch (InvalidArgumentException) {
                abort(404);
            }

            return [
                'jobId' => (string) $record->id,
                'parcelId' => (string) $label->id,
                'clientId' => (string) $record->client_id,
                'warehouseId' => (string) $record->warehouse_id,
                'code' => $label->code,
            ] + $drawing;
        });

        return response()->json($preview)->header('Cache-Control', 'private, no-store');
    }

    public function audit(Request $request, int $job): JsonResponse
    {
        abort_unless(config('mobile.packing_audit_read') === true, 404);
        $actor = $request->user();
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);
        $query = $this->visible($actor);
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'event' => ['sometimes', 'string', Rule::in(array_values(self::AUDIT_EVENTS))],
        ]);
        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);
        $event = isset($filters['event']) ? array_search($filters['event'], self::AUDIT_EVENTS, true) : null;

        return DB::transaction(function () use ($query, $job, $page, $limit, $event): JsonResponse {
            $record = $query->addSelect('job.client_id', 'job.warehouse_id')->where('job.id', $job)->firstOrFail();
            $order = MerchandiseRequest::query()->where('client_id', $record->client_id)->findOrFail($record->merchandise_request_id);
            $logs = AuditLog::query()->where('client_id', $record->client_id)
                ->where('auditable_type', $order->getMorphClass())->where('auditable_id', $order->id)
                ->where('metadata->packing_job_id', $job)->whereIn('event', array_keys(self::AUDIT_EVENTS))
                ->whereIn('source', ['web', 'mobile'])
                ->when($event !== null, fn ($rows) => $rows->where('event', $event))
                ->orderByDesc('occurred_at')->orderByDesc('id')
                ->simplePaginate($limit, ['id', 'event', 'source', 'occurred_at', 'correlation_id'], page: $page);

            return response()->json([
                'jobId' => (string) $record->id, 'clientId' => (string) $record->client_id,
                'warehouseId' => (string) $record->warehouse_id, 'orderReference' => $order->referenceCode(),
                'items' => $logs->getCollection()->map(fn (AuditLog $log): array => [
                    'id' => (string) $log->id, 'event' => self::AUDIT_EVENTS[$log->event],
                    'source' => $log->source, 'occurredAt' => $log->occurred_at->utc()->toIso8601ZuluString(),
                    'reference' => Str::isUuid($log->correlation_id ?? '') ? $log->correlation_id : null,
                ])->all(),
                'page' => $page, 'nextPage' => $logs->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ])->header('Cache-Control', 'private, no-store');
        });
    }

    private function labelJob(Builder $visible, int $job, bool $currentRead = false): object
    {
        return $visible->addSelect('job.client_id', 'job.warehouse_id')->where('job.id', $job)
            ->whereIn('job.state', ['packed', 'handed'])
            ->when($currentRead, fn (Builder $query) => $query->sharedLock())->firstOrFail();
    }

    private function visible(User $actor): Builder
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.packing_read') === true, 404);
        abort_unless($this->mobile->canReadPacking($actor), 403);
        $query = DB::table('packing_jobs as job')
            ->join('packing_profiles as profile', fn (JoinClause $join) => $join
                ->on('profile.client_id', '=', 'job.client_id')->on('profile.warehouse_id', '=', 'job.warehouse_id'))
            ->join('merchandise_requests as order', fn (JoinClause $join) => $join
                ->on('order.id', '=', 'job.merchandise_request_id')->on('order.client_id', '=', 'job.client_id'))
            ->join('warehouses as site', 'site.id', '=', 'job.warehouse_id')
            ->join('clients as company', 'company.id', '=', 'job.client_id')
            ->where('profile.enabled', true)
            ->whereIn('job.state', ['pending', 'packed', 'handed'])
            ->select('job.id', 'job.merchandise_request_id', 'job.state', 'site.name as warehouse_name', 'company.name as client_name')
            ->addSelect(['parcel_count' => DB::table('packing_parcels')->selectRaw('count(*)')
                ->whereColumn('packing_job_id', 'job.id')->whereNull('voided_at')]);

        return $this->access->withinScopes($query, $actor, 'job');
    }

    private function summary(object $job, ?MerchandiseRequest $order): array
    {
        return [
            'id' => (string) $job->id,
            'reference' => $order?->referenceCode(),
            'clientName' => $job->client_name,
            'warehouseName' => $job->warehouse_name,
            'status' => $job->state,
            'parcels' => (int) $job->parcel_count,
        ];
    }
}
