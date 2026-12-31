<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalReturnDecision
{
    public const OPERATION = 'portal.returns.decide';

    public function __construct(private readonly ClientReturns $returns) {}

    public function context(User $actor, string $case): array
    {
        $record = $this->case($actor, $case);
        $detail = $this->returns->detail($actor, $case);

        return [
            'caseId' => $record->public_id, 'reference' => $detail['reference'],
            'expeditionReference' => $detail['expedition'], 'precondition' => $detail['can_decide']
                ? $this->precondition($record) : null,
        ];
    }

    /** The caller locks the actor and session until the portal decision and its proof commit. */
    public function decide(User $actor, string $case, string $key, string $precondition, string $outcome, string $reason): array
    {
        $record = $this->case($actor, $case, lock: true);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $case, $precondition, $outcome, $reason], JSON_THROW_ON_ERROR));
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $record->client_id,
                'warehouse_id' => $record->warehouse_id, 'operation' => self::OPERATION, 'subject_id' => $record->id,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $record->client_id, 404);
            if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $record->id
                || (int) $receipt->warehouse_id !== (int) $record->warehouse_id || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($record, $receipt);
        }

        abort_unless(hash_equals($this->precondition($record, currentRead: true), $precondition), 409);
        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);
        $this->returns->respond($actor, $case, $outcome, $reason, $key);
        $event = $record->events()->where('operation_key', $key)->where('action', 'client_decision')
            ->where('user_id', $actor->id)->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->created_at]);

        return $this->receipt($record, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, string $case, string $key): array
    {
        $record = $this->case($actor, $case, lock: true);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $record->id)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($record, $receipt);
    }

    private function case(User $actor, string $case, bool $lock = false): ReturnCase
    {
        $record = ReturnCase::query()->where('client_id', $actor->client_id)->where('public_id', $case)
            ->when($lock, fn (Builder $cases) => $cases->lockForUpdate())->firstOrFail();
        if ($lock) {
            abort_unless(Client::query()->whereKey($actor->client_id)->where('active', true)->sharedLock()->first(['id']) !== null, 404);
        }

        return $record;
    }

    private function precondition(ReturnCase $case, bool $currentRead = false): string
    {
        $lines = $case->lines()->when($currentRead, fn ($lines) => $lines->sharedLock())->get();
        $lastEvent = $case->events()->where('action', 'client_decision')
            ->reorder('id', 'desc')->when($currentRead, fn ($events) => $events->sharedLock())->value('id');

        return hash('sha256', json_encode([
            $case->public_id, $case->client_id, $case->warehouse_id, $case->goods_dispatch_id, $case->external_reference, $case->state,
            $case->authorized_at, $case->arrived_at, $case->requires_client_decision, $lastEvent,
            $lines->map(fn (ReturnLine $line): array => [
                $line->id, $line->inventory_movement_id, $line->state, $line->classification,
                $line->expected_units, $line->received_units, $line->updated_at,
            ])->all(),
        ], JSON_THROW_ON_ERROR));
    }

    private function receipt(ReturnCase $case, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = $case->events()->where('operation_key', $receipt->operation_key)->where('action', 'client_decision')
            ->where('visibility', 'client')->where('user_id', $receipt->actor_id)->sharedLock()->firstOrFail();
        $outcome = $event->details['outcome'] ?? null;
        abort_unless(in_array($outcome, ['approved', 'declined'], true), 404);

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'outcome' => $outcome,
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
    }
}
