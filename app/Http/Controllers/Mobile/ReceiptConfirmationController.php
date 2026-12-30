<?php

namespace App\Http\Controllers\Mobile;

use App\Models\GoodsReceipt;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use JsonException;
use stdClass;

final class ReceiptConfirmationController
{
    private const OPERATION = 'receipts.confirm';

    public function __construct(
        private readonly GoodsReceiptConfirmationService $confirmations,
        private readonly InboundNotices $notices,
        private readonly TaskAccess $access,
        private readonly MobileSessionService $sessions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request);
        $filter = $request->validate([
            'cursor' => ['sometimes', 'required', 'string', 'max:128'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $limit = (int) ($filter['limit'] ?? 25);
        $query = $this->visible($actor)
            ->whereIn('status', [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW])
            ->whereNull('stock_applied_at')
            ->where(fn (Builder $allowed) => $allowed->whereNull('notify_on_confirmation')->orWhere('notify_on_confirmation', false));
        if (isset($filter['cursor'])) {
            $after = $this->subject($filter['cursor']);
            abort_unless($this->visible($actor)->find($after), 404);
            $query->where('goods_receipts.id', '<', $after);
        }
        $records = $query->with(['lines.location.warehouse'])->latest('goods_receipts.id')->limit($limit + 1)->get();
        $items = $records->take($limit)->map(fn (GoodsReceipt $receipt) => [
            'id' => $this->identifier((int) $receipt->id),
            'title' => $receipt->receipt_number ?: 'Entrada sin número',
            'receivedOn' => $receipt->received_at?->toDateString(),
            'warehouse' => $receipt->lines->first()->location->warehouse->name,
            'lines' => $receipt->lines->map(fn ($line) => [
                'sku' => $line->sku,
                'lot' => $line->lot,
                'units' => (int) $line->quantity_units,
            ])->values(),
        ])->values();

        return response()->json([
            'items' => $items,
            'nextCursor' => $records->count() > $limit ? $this->identifier((int) $records[$limit - 1]->id) : null,
        ]);
    }

    public function confirm(Request $request, string $mobileReceipt): JsonResponse
    {
        $subject = $this->subject($mobileReceipt);
        $key = $this->key($request->header('Idempotency-Key'));
        try {
            $input = json_decode($request->getContent(), false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MobileProblem(422, 'validation_failed');
        }
        abort_unless($input instanceof stdClass && (array) $input === [], 422);

        $result = DB::transaction(function () use ($request, $subject, $key): array {
            $actor = $this->staff($request, lock: true);
            [$receipt, $warehouseId] = $this->target($actor, $subject, lock: true);
            $fingerprint = hash('sha256', json_encode([self::OPERATION, $subject], JSON_THROW_ON_ERROR));

            try {
                DB::table('mobile_operation_receipts')->insert([
                    'operation_key' => $key,
                    'actor_id' => $actor->id,
                    'client_id' => $receipt->client_id,
                    'warehouse_id' => $warehouseId,
                    'operation' => self::OPERATION,
                    'subject_id' => $subject,
                    'fingerprint' => $fingerprint,
                    'correlation_id' => MobileApiResponse::correlation($request),
                ]);
            } catch (UniqueConstraintViolationException) {
                $saved = DB::table('mobile_operation_receipts')->where('operation_key', $key)->lockForUpdate()->first();
                abort_if($saved === null || (int) $saved->actor_id !== (int) $actor->id, 404);
                if ((int) $saved->client_id !== (int) $receipt->client_id
                    || (int) $saved->warehouse_id !== $warehouseId
                    || $saved->operation !== self::OPERATION
                    || ! hash_equals($saved->fingerprint, $fingerprint)) {
                    throw new MobileProblem(409, 'idempotency_conflict');
                }

                return $this->receipt($saved);
            }

            abort_if($receipt->notify_on_confirmation === true, 409);
            abort_if($receipt->hasStockApplied() || $receipt->isConfirmed(), 409);
            $this->confirmations->confirm($receipt, $actor);
            DB::table('mobile_operation_receipts')->where('operation_key', $key)->update(['completed_at' => now()]);

            return $this->receipt(DB::table('mobile_operation_receipts')->where('operation_key', $key)->first());
        }, 3);

        return response()->json($result);
    }

    public function operation(Request $request, string $idempotencyKey): JsonResponse
    {
        $key = $this->key($idempotencyKey);
        $actor = $this->staff($request);
        $saved = $this->recoverableReceipts($actor)->where('mobile_operation_receipts.operation_key', $key)->first();
        abort_if($saved === null, 404);

        return response()->json($this->receipt($saved));
    }

    public function history(Request $request): JsonResponse
    {
        $actor = $this->staff($request);
        $input = $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:20']]);
        $rows = $this->recoverableReceipts($actor)
            ->orderByDesc('mobile_operation_receipts.completed_at')->orderByDesc('mobile_operation_receipts.operation_key')
            ->limit((int) ($input['limit'] ?? 20))->get();

        return response()->json([
            'items' => $rows->map(fn (object $value): array => [
                'subjectId' => $this->identifier((int) $value->subject_id),
                'reference' => $value->receipt_number ?: 'Entrada sin número',
                'recordedAt' => $this->recordedAt($value),
                'correlationId' => $value->correlation_id,
                'state' => 'completed',
            ])->all(),
        ]);
    }

    private function recoverableReceipts(User $actor): QueryBuilder
    {
        $subjects = $this->visible($actor, historical: true)
            ->select('goods_receipts.id')
            ->whereColumn('goods_receipts.id', 'mobile_operation_receipts.subject_id')
            ->whereColumn('goods_receipts.client_id', 'mobile_operation_receipts.client_id')
            ->whereHas('lines.location', fn (Builder $locations) => $locations->whereColumn('locations.warehouse_id', 'mobile_operation_receipts.warehouse_id'))
            ->where(fn (Builder $receipts) => $receipts->whereNull('inbound_notice_id')
                ->orWhereHas('inboundNotice', fn (Builder $notice) => $notice->whereColumn('inbound_notices.client_id', 'goods_receipts.client_id')));

        return DB::table('mobile_operation_receipts')
            ->join('goods_receipts as historical_receipt', 'historical_receipt.id', '=', 'mobile_operation_receipts.subject_id')
            ->where('mobile_operation_receipts.operation', self::OPERATION)
            ->where('mobile_operation_receipts.actor_id', $actor->id)
            ->whereNotNull('mobile_operation_receipts.completed_at')
            ->whereExists($subjects->toBase())
            ->select('mobile_operation_receipts.*', 'historical_receipt.receipt_number');
    }

    private function staff(Request $request, bool $lock = false): User
    {
        if ($lock) {
            // El bloqueo de actor precede al de sesión, igual que durante revocación y renovación.
            User::query()->lockForUpdate()->findOrFail($request->user()->id);
        }
        $actor = $this->sessions->user($request);
        abort_unless($actor->canAccessRole(Role::ALMACEN) && $actor->portal_permissions === null, 403);

        return $actor;
    }

    private function visible(User $actor, bool $historical = false): Builder
    {
        return $this->notices->visibleReceipts($actor)
            ->when($actor->client_id !== null, fn (Builder $query) => $query->where('goods_receipts.client_id', $actor->client_id))
            ->whereHas('client', fn (Builder $clients) => $clients->where('active', true))
            ->has('lines', '>=', 1)->has('lines', '<=', 100)
            ->whereIn('goods_receipts.id', DB::table('goods_receipt_lines as line')
                ->join('locations as location', 'location.id', '=', 'line.location_id')
                ->select('line.goods_receipt_id')->groupBy('line.goods_receipt_id')
                ->havingRaw('COUNT(DISTINCT location.warehouse_id) = 1'))
            ->whereDoesntHave('lines', fn (Builder $lines) => $lines
                ->whereDoesntHave('location', fn (Builder $locations) => $locations
                    ->when(! $historical, fn (Builder $current) => $current->catalog()->where('locations.active', true))
                    ->whereHas('warehouse', fn (Builder $warehouses) => $warehouses->where('warehouses.active', true)
                        ->where(fn (Builder $compatible) => $compatible->whereNull('warehouses.client_id')
                            ->orWhereColumn('warehouses.client_id', 'goods_receipts.client_id'))
                        ->when(! $actor->isSuperAdmin(), fn (Builder $scoped) => $scoped->whereExists(fn ($scopes) => $scopes
                            ->selectRaw('1')->from('operational_task_scopes')->where('user_id', $actor->id)->where('enabled', true)
                            ->whereColumn('client_id', 'goods_receipts.client_id')->whereColumn('warehouse_id', 'warehouses.id'))))));
    }

    /** @return array{GoodsReceipt, int} */
    private function target(User $actor, int $subject, bool $lock = false): array
    {
        $receipt = $this->visible($actor)->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($subject);
        $lines = $receipt->lines()->with('location.warehouse')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->get();
        $warehouses = $lines->map(fn ($line) => $line->location?->active && ! $line->location->retired()
            ? $line->location->warehouse_id : null)->unique();
        $warehouseId = $warehouses->count() === 1 ? (int) $warehouses->first() : 0;
        abort_unless($warehouseId > 0 && $this->access->allows($actor, (int) $receipt->client_id, $warehouseId, $lock), 404);
        $this->notices->authorizeReceipt($actor, $receipt);

        return [$receipt, $warehouseId];
    }

    private function key(?string $key): string
    {
        abort_unless($key !== null && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $key) === 1, 422);

        return $key;
    }

    private function subject(string $ref): int
    {
        abort_unless(preg_match('/\Ar([1-9][0-9]{0,17})_[0-9a-f]{32}\z/', $ref, $parts) === 1, 404);
        $id = (int) $parts[1];
        abort_unless(hash_equals($this->identifier($id), $ref), 404);

        return $id;
    }

    private function identifier(int $id): string
    {
        return 'r'.$id.'_'.substr(hash_hmac('sha256', 'mobile-inbound:v1:'.$id, (string) config('app.key')), 0, 32);
    }

    private function receipt(object $value): array
    {
        abort_if($value->completed_at === null, 409);

        return [
            'key' => $value->operation_key,
            'state' => 'completed',
            'operation' => $value->operation,
            'subjectId' => $this->identifier((int) $value->subject_id),
            'recordedAt' => $this->recordedAt($value),
            'correlationId' => $value->correlation_id,
        ];
    }

    private function recordedAt(object $value): string
    {
        return CarbonImmutable::parse($value->completed_at)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
