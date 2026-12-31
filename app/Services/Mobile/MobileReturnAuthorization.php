<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Returns\ReturnAccess;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobileReturnAuthorization
{
    public const OPERATION = 'returns.authorize';

    private const LINE_FIELDS = ['id', 'return_case_id', 'inventory_movement_id', 'expected_units', 'received_units', 'goods_receipt_id', 'state'];

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly ReturnAccess $access,
        private readonly ReturnWorkflow $workflow,
    ) {}

    public function page(User $actor, ?int $client, ?int $warehouse, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $client, $warehouse, $page, $limit): array {
            if ($client !== null && $warehouse !== null) {
                $this->pair($actor, $client, $warehouse);
            }
            $cases = $this->cases($actor)->where('state', 'requested')->whereNull('authorized_at')->whereNull('arrived_at')
                ->whereHas('lines', fn (Builder $line) => $line->where('expected_units', '>', 0))
                ->whereDoesntHave('lines', fn (Builder $line) => $line->where('state', '<>', 'expected')
                    ->orWhereNotNull('received_units')->orWhereNotNull('goods_receipt_id'))
                ->when($client !== null, fn (Builder $query) => $query->where('client_id', $client)->where('warehouse_id', $warehouse))
                ->with(['client:id,name', 'warehouse:id,name', 'dispatch:id,dispatch_number', 'lines' => fn ($lines) => $lines->select(self::LINE_FIELDS)])
                ->latest('id')->simplePaginate($limit, page: $page);

            return [
                'items' => $cases->getCollection()->map(fn (ReturnCase $case): array => [
                    'caseId' => $case->public_id, 'dispatchReference' => $case->dispatch->dispatchNumber(), 'reference' => $case->external_reference,
                    'clientId' => (string) $case->client_id, 'clientName' => $case->client->name,
                    'warehouseId' => (string) $case->warehouse_id, 'warehouseName' => $case->warehouse->name,
                    'expectedUnits' => (int) $case->lines->sum('expected_units'), 'lineCount' => $case->lines->count(),
                    'requestedAt' => $case->created_at->utc()->toIso8601ZuluString(), 'requiresClientDecision' => $case->requires_client_decision,
                    'precondition' => $this->precondition($case, $case->lines),
                ])->all(),
                'page' => $page, 'nextPage' => $cases->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    /** The caller locks the actor and session until the canonical authorization and proof commit. */
    public function authorize(User $actor, string $case, string $key, string $precondition, string $reason, bool $requiresClientDecision): array
    {
        $record = $this->lockedCase($actor, $case);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $record->public_id, $precondition, $reason, $requiresClientDecision], JSON_THROW_ON_ERROR));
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

        $lines = $record->lines()->sharedLock()->get(self::LINE_FIELDS);
        abort_unless($record->state === 'requested' && $record->arrived_at === null && $record->authorized_at === null
            && $lines->sum('expected_units') > 0 && ! $lines->contains(fn (ReturnLine $line): bool => $line->state !== 'expected'
                || $line->received_units !== null || $line->goods_receipt_id !== null)
            && hash_equals($this->precondition($record, $lines), $precondition), 409);
        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);
        $this->workflow->execute($actor, $record, 'authorize', [
            'operation_key' => $key, 'reason' => $reason, 'requires_client_decision' => $requiresClientDecision,
        ]);
        $record->refresh();
        abort_unless($record->state === 'authorized' && $record->authorized_at !== null && $record->arrived_at === null, 409);
        $event = $record->events()->where('operation_key', $key)->where('action', 'authorize')
            ->where('user_id', $actor->id)->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->created_at]);

        return $this->receipt($record, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, string $case, string $key): array
    {
        $record = $this->lockedCase($actor, $case);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $record->id)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($record, $receipt);
    }

    /** @return Builder<ReturnCase> */
    private function cases(User $actor): Builder
    {
        $scopes = $this->mobile->returnAuthorizationScopes($actor)->selectRaw('1')
            ->whereColumn('operational_task_scopes.client_id', 'return_cases.client_id')
            ->whereColumn('operational_task_scopes.warehouse_id', 'return_cases.warehouse_id');

        return $this->access->visible($actor)->whereExists($scopes)
            ->where('kind', 'announced')->whereNotNull('portal_request_key')
            ->whereHas('dispatch', fn (Builder $dispatch) => $dispatch->whereColumn('goods_dispatches.client_id', 'return_cases.client_id'));
    }

    private function lockedCase(User $actor, string $case): ReturnCase
    {
        $record = $this->cases($actor)->where('public_id', $case)->lockForUpdate()->firstOrFail();
        $this->pair($actor, (int) $record->client_id, (int) $record->warehouse_id, lock: true);
        $client = Client::query()->whereKey($record->client_id)->where('active', true)->sharedLock()->first(['id']);
        $warehouse = Warehouse::query()->whereKey($record->warehouse_id)->where('active', true)
            ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $record->client_id))
            ->sharedLock()->first(['id']);
        abort_unless($client !== null && $warehouse !== null, 404);

        return $record;
    }

    private function pair(User $actor, int $client, int $warehouse, bool $lock = false): void
    {
        $scope = $this->mobile->returnAuthorizationScopes($actor)->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->when($lock, fn (Builder $scope) => $scope->lockForUpdate())->first(['id']);
        abort_unless($scope !== null, 404);
        $this->access->authorize($actor, $client, $warehouse, Role::ADMINISTRACION, $lock);
    }

    /** @param Collection<int, ReturnLine> $lines */
    private function precondition(ReturnCase $case, Collection $lines): string
    {
        return hash('sha256', json_encode([
            $case->public_id, $case->client_id, $case->warehouse_id, $case->goods_dispatch_id, $case->state,
            $case->arrived_at, $case->authorized_at, $case->requires_client_decision, $case->external_reference, $case->updated_at,
            $lines->map(fn (ReturnLine $line): array => [
                $line->id, $line->inventory_movement_id, $line->expected_units, $line->received_units, $line->goods_receipt_id, $line->state,
            ])->all(),
        ], JSON_THROW_ON_ERROR));
    }

    private function receipt(ReturnCase $case, object $receipt): array
    {
        abort_if($receipt->completed_at === null || $case->authorized_at === null, 404);
        $event = $case->events()->where('operation_key', $receipt->operation_key)->where('action', 'authorize')
            ->where('user_id', $receipt->actor_id)->sharedLock()->firstOrFail();

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'state' => 'authorized', 'requiresClientDecision' => $case->requires_client_decision,
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
    }
}
