<?php

namespace App\Services\Mobile;

use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalReturnClosure
{
    public const OPERATION = 'returns.close';

    private const UNRESOLVED = ['expected', 'pending', 'inspected'];

    private const LINE_FIELDS = ['id', 'return_case_id', 'state', 'expected_units', 'received_units', 'goods_receipt_id', 'updated_at'];

    public function __construct(
        private readonly MobilePortalReturnIntake $intake,
        private readonly ReturnWorkflow $workflow,
    ) {}

    public function page(User $actor, int $client, int $warehouse, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $client, $warehouse, $page, $limit): array {
            $this->intake->pair($actor, $client, $warehouse);
            $cases = $this->intake->cases($actor)->where('state', 'inspection')->whereNotNull('arrived_at')
                ->where('client_id', $client)->where('warehouse_id', $warehouse)
                ->whereHas('lines')->whereDoesntHave('lines', fn (Builder $lines) => $lines->whereIn('state', self::UNRESOLVED))
                ->with(['dispatch:id,dispatch_number', 'lines' => fn ($lines) => $lines->select(self::LINE_FIELDS)])
                ->orderBy('id')->simplePaginate($limit, page: $page);

            return [
                'clientId' => (string) $client, 'warehouseId' => (string) $warehouse,
                'items' => $cases->getCollection()->map(function (ReturnCase $case): array {
                    $lines = $case->lines;
                    $counts = $lines->countBy('state');

                    return [
                        'caseId' => $case->public_id, 'reference' => $case->external_reference,
                        'dispatchReference' => $case->dispatch->dispatchNumber(),
                        'lineCount' => $lines->count(), 'acceptedLines' => $counts->get('accepted', 0),
                        'heldLines' => $counts->get('held', 0), 'rejectedLines' => $counts->get('rejected', 0),
                        'missingLines' => $counts->get('missing', 0),
                        'precondition' => $this->precondition($case, $lines),
                    ];
                })->all(),
                'page' => $page, 'nextPage' => $cases->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    /** The caller locks the actor and session until the canonical closure and proof commit. */
    public function close(User $actor, string $case, string $key, string $precondition, string $reason): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: false);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $case, $precondition, $reason], JSON_THROW_ON_ERROR));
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

        $lines = $record->lines()->lockForUpdate()->get(self::LINE_FIELDS);
        abort_unless($record->state === 'inspection' && $record->arrived_at !== null && $lines->isNotEmpty()
            && ! $lines->contains(fn (ReturnLine $line): bool => in_array($line->state, self::UNRESOLVED, true))
            && hash_equals($this->precondition($record, $lines), $precondition), 409);
        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);
        $this->workflow->execute($actor, $record, 'close', ['operation_key' => $key, 'reason' => $reason]);
        $record->refresh();
        abort_unless($record->state === 'closed' && $record->closed_at !== null, 409);
        $event = $record->events()->where('operation_key', $key)->where('action', 'close')
            ->where('user_id', $actor->id)->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->created_at]);

        return $this->receipt($record, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, string $case, string $key): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: false);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $record->id)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($record, $receipt);
    }

    private function precondition(ReturnCase $case, Collection $lines): string
    {
        return hash('sha256', json_encode([
            $case->public_id, $case->client_id, $case->warehouse_id, $case->goods_dispatch_id, $case->external_reference, $case->state,
            $case->arrived_at, $case->closed_at, $case->requires_client_decision,
            $lines->map(fn (ReturnLine $line): array => $line->only(self::LINE_FIELDS))->all(),
        ], JSON_THROW_ON_ERROR));
    }

    private function receipt(ReturnCase $case, object $receipt): array
    {
        abort_if($receipt->completed_at === null || $case->closed_at === null, 404);
        $event = $case->events()->where('operation_key', $receipt->operation_key)->where('action', 'close')
            ->where('user_id', $receipt->actor_id)->sharedLock()->firstOrFail();

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id, 'state' => 'closed',
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
    }
}
