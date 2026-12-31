<?php

namespace App\Http\Controllers\Mobile;

use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Returns\ReturnAccess;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ReturnAuthorizationController
{
    private const OPERATION = 'returns.authorize';

    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $tasks,
        private readonly ReturnAccess $access,
        private readonly ReturnWorkflow $workflow,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request->user());
        $input = $request->validate([
            'clientId' => ['sometimes', 'integer', 'min:1'], 'warehouseId' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        if (isset($input['clientId'], $input['warehouseId'])) {
            $this->access->authorize($actor, (int) $input['clientId'], (int) $input['warehouseId'], Role::ADMINISTRACION);
        }

        $cases = $this->cases($actor)->where('state', 'requested')->whereNull('authorized_at')->whereNull('arrived_at')
            ->when(isset($input['clientId']), fn (Builder $query) => $query->where('client_id', $input['clientId']))
            ->when(isset($input['warehouseId']), fn (Builder $query) => $query->where('warehouse_id', $input['warehouseId']))
            ->with(['client:id,name', 'warehouse:id,name', 'dispatch:id,dispatch_number'])
            ->withSum('lines', 'expected_units')->withCount('lines')
            ->latest('id')->simplePaginate((int) ($input['limit'] ?? 25), page: (int) ($input['page'] ?? 1));

        return response()->json([
            'items' => $cases->getCollection()->map(fn (ReturnCase $case): array => [
                'caseId' => $case->public_id, 'dispatchReference' => $case->dispatch->dispatchNumber(),
                'reference' => $case->external_reference,
                'clientId' => (string) $case->client_id, 'clientName' => $case->client->name,
                'warehouseId' => (string) $case->warehouse_id, 'warehouseName' => $case->warehouse->name,
                'expectedUnits' => (int) $case->lines_sum_expected_units, 'lineCount' => $case->lines_count,
                'requestedAt' => $case->created_at->utc()->toIso8601ZuluString(),
                'requiresClientDecision' => $case->requires_client_decision,
                'precondition' => $this->precondition($case, (int) $case->lines_sum_expected_units, $case->lines_count),
            ])->all(),
            'page' => $cases->currentPage(),
            +$cases->hasMorePages() ? $cases->currentPage() + 1 : null,$cases->hasMorePages() ? $cases->currentPage() + 1 : null,
        ]);
    }

    public function store(Request $request, string $case): JsonResponse
    {
        $this->actor($request->user());
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson() && count($request->json()->all()) === 3, 422);
        $input = Validator::make($request->json()->all(), [
            'precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
            'requiresClientDecision' => ['required', 'boolean:strict'],
        ])->validate();
        $reason = trim($input['reason']);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($case, $key, $input, $reason): array {
            $record = $this->lockedCase($this->actor($actor), $case);
            $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
            $fingerprint = hash('sha256', json_encode([self::OPERATION, $case, $input['precondition'], $reason, $input['requiresClientDecision']], JSON_THROW_ON_ERROR));
            try {
                DB::table('mobile_operation_receipts')->insert([
                    'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $record->client_id,
                    'warehouse_id' => $record->warehouse_id, 'operation' => self::OPERATION, 'subject_id' => $record->id,
                    'fingerprint' => $fingerprint, 'correlation_id' => $key,
                ]);
            } catch (UniqueConstraintViolationException) {
                $receipt = (clone $receipts)->sharedLock()->firstOrFail();
                abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $record->client_id
                    && (int) $receipt->warehouse_id === (int) $record->warehouse_id, 404);
                if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $record->id
                    || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                    throw new MobileProblem(409, 'idempotency_conflict');
                }

                return $this->receipt($record, $receipt);
            }

            $lines = $record->lines()->sharedLock()->get(['id', 'expected_units']);
            abort_unless($record->state === 'requested' && $record->arrived_at === null && $record->authorized_at === null
                && hash_equals($this->precondition($record, (int) $lines->sum('expected_units'), $lines->count()), $input['precondition']), 409);
            abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);
            $this->workflow->execute($actor, $record, 'authorize', [
                'operation_key' => $key, 'reason' => $reason, 'requires_client_decision' => $input['requiresClientDecision'],
            ]);
            $event = $record->events()->where('operation_key', $key)->where('action', 'authorize')
                ->where('user_id', $actor->id)->sharedLock()->firstOrFail();
            $receipts->update(['completed_at' => $event->created_at]);

            return $this->receipt($record, $receipts->sharedLock()->firstOrFail());
        }));
    }

    public function operation(Request $request, string $case, string $key): JsonResponse
    {
        $this->actor($request->user());
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($case, $key): array {
            $record = $this->lockedCase($this->actor($actor), $case);
            $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
                ->where('subject_id', $record->id)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
                ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

            return $this->receipt($record, $receipt);
        }));
    }

    private function actor(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.return_authorization') === true, 404);
        abort_unless($actor->active && $actor->canAccessRole(Role::ADMINISTRACION) && $this->mobile->hasOperationalScope($actor), 403);

        return $actor;
    }

    private function cases(User $actor): Builder
    {
        return $this->tasks->withinScopes($this->access->visible($actor), $actor, 'return_cases')
            ->where('kind', 'announced')->whereNotNull('portal_request_key')
            ->whereHas('dispatch', fn (Builder $dispatch) => $dispatch->whereColumn('goods_dispatches.client_id', 'return_cases.client_id'));
    }

    private function lockedCase(User $actor, string $case): ReturnCase
    {
        $record = $this->cases($actor)->where('public_id', $case)->lockForUpdate()->firstOrFail();
        $this->access->authorize($actor, $record->client_id, $record->warehouse_id, Role::ADMINISTRACION, lock: true);

        return $record;
    }

    private function precondition(ReturnCase $case, int $units, int $lineCount): string
    {
        return hash('sha256', json_encode([
            $case->public_id, $case->client_id, $case->warehouse_id, $case->goods_dispatch_id, $case->state,
            $case->arrived_at, $case->authorized_at, $case->requires_client_decision, $case->external_reference,
            $units, $lineCount, $case->updated_at,
        ], JSON_THROW_ON_ERROR));
    }

    private function receipt(ReturnCase $case, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'state' => 'authorized', 'recordedAt' => CarbonImmutable::parse($receipt->completed_at, 'UTC')->toIso8601ZuluString(),
            'correlationId' => $receipt->correlation_id,
        ];
    }
}
