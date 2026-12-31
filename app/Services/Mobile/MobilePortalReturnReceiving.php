<?php

namespace App\Services\Mobile;

use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalReturnReceiving
{
    public const OPERATION = 'returns.receive';

    public function __construct(
        private readonly MobilePortalReturnIntake $intake,
        private readonly ReturnWorkflow $workflow,
    ) {}

    public function page(User $actor, int $client, int $warehouse, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $client, $warehouse, $page, $limit): array {
            $this->intake->pair($actor, $client, $warehouse, arrival: true);
            $cases = $this->intake->cases($actor)->where('state', 'inspection')->whereNotNull('authorized_at')->whereNotNull('arrived_at')
                ->where('client_id', $client)->where('warehouse_id', $warehouse);
            $lines = ReturnLine::query()->whereIn('return_case_id', $cases->select('id'))
                ->where('state', 'expected')->whereNull('received_units')->whereNull('goods_receipt_id')
                ->with(['returnCase.dispatch:id,dispatch_number'])->with('movement:id,sku,lot')
                ->orderBy('return_case_id')->orderBy('id')->simplePaginate($limit, page: $page);

            return [
                'clientId' => (string) $client, 'warehouseId' => (string) $warehouse,
                'items' => $lines->getCollection()->map(fn (ReturnLine $line): array => [
                    'caseId' => $line->returnCase->public_id, 'lineId' => (string) $line->id,
                    'reference' => $line->returnCase->external_reference,
                    'dispatchReference' => $line->returnCase->dispatch->dispatchNumber(),
                    'description' => $line->description, 'sku' => $line->movement?->sku, 'lot' => $line->movement?->lot,
                    'expectedUnits' => (int) $line->expected_units,
                    'precondition' => $this->precondition($line->returnCase, $line),
                ])->all(),
                'page' => $page, 'nextPage' => $lines->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    /** The caller locks the actor and session until the canonical line receipt commits. */
    public function receive(User $actor, string $case, int $lineId, string $key, string $precondition, int $units, string $reason): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: true);
        $line = $record->lines()->lockForUpdate()->findOrFail($lineId);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $case, $lineId, $precondition, $units, $reason], JSON_THROW_ON_ERROR));
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $record->client_id,
                'warehouse_id' => $record->warehouse_id, 'operation' => self::OPERATION, 'subject_id' => $lineId,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $record->client_id
                && (int) $receipt->warehouse_id === (int) $record->warehouse_id, 404);
            if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $lineId
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($record, $line, $receipt);
        }

        abort_unless($record->state === 'inspection' && $record->arrived_at !== null && $record->authorized_at !== null
            && $line->state === 'expected' && $line->received_units === null && $line->goods_receipt_id === null
            && hash_equals($this->precondition($record, $line), $precondition), 409);
        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);
        $this->workflow->execute($actor, $record, 'receive', [
            'operation_key' => $key, 'line_id' => $lineId, 'received' => $units, 'reason' => $reason,
        ]);
        $event = $record->events()->where('operation_key', $key)->where('action', 'receive')
            ->where('return_line_id', $lineId)->where('user_id', $actor->id)->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->created_at]);

        return $this->receipt($record, $line, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, string $case, int $lineId, string $key): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: true);
        $line = $record->lines()->sharedLock()->findOrFail($lineId);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $lineId)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($record, $line, $receipt);
    }

    private function precondition(ReturnCase $case, ReturnLine $line): string
    {
        return hash('sha256', json_encode([
            $case->public_id, $case->client_id, $case->warehouse_id, $case->goods_dispatch_id, $case->external_reference,
            $case->state, $case->arrived_at, $case->authorized_at,
            $line->id, $line->state, $line->inventory_movement_id, $line->description, $line->expected_units, $line->received_units,
            $line->goods_receipt_id, $line->updated_at,
        ], JSON_THROW_ON_ERROR));
    }

    private function receipt(ReturnCase $case, ReturnLine $line, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = $case->events()->where('operation_key', $receipt->operation_key)->where('action', 'receive')
            ->where('return_line_id', $line->id)->where('user_id', $receipt->actor_id)->sharedLock()->firstOrFail();
        $after = $event->details['after'] ?? [];
        abort_unless(in_array($after['state'] ?? null, ['pending', 'missing'], true) && isset($after['received_units']), 404);

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'lineId' => (string) $line->id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'expectedUnits' => (int) $after['expected_units'], 'receivedUnits' => (int) $after['received_units'], 'state' => $after['state'],
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
    }
}
