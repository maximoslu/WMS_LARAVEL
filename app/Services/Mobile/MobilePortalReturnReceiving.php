<?php

namespace App\Services\Mobile;

use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Mobile\MobileProblem;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class MobilePortalReturnReceiving
{
    public const OPERATION = 'returns.receive';

    public const INSPECT = 'returns.inspect';

    public const INSPECT_EVIDENCE = 'returns.inspect.evidence';

    public const EVIDENCE_CLASSIFICATIONS = ['damaged', 'reprocess', 'discard', 'unidentified'];

    public function __construct(
        private readonly MobilePortalReturnIntake $intake,
        private readonly ReturnWorkflow $workflow,
    ) {}

    public function page(User $actor, int $client, int $warehouse, int $page, int $limit, bool $inspection = false): array
    {
        return DB::transaction(function () use ($actor, $client, $warehouse, $page, $limit, $inspection): array {
            $this->intake->pair($actor, $client, $warehouse, arrival: true);
            $cases = $this->intake->cases($actor)->where('state', 'inspection')->whereNotNull('authorized_at')->whereNotNull('arrived_at')
                ->where('client_id', $client)->where('warehouse_id', $warehouse);
            $lines = ReturnLine::query()->whereIn('return_case_id', $cases->select('id'))
                ->where('state', $inspection ? 'pending' : 'expected')->whereNull('goods_receipt_id')
                ->when($inspection, fn ($query) => $query->where('received_units', '>', 0), fn ($query) => $query->whereNull('received_units'))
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
                ] + ($inspection ? ['receivedUnits' => (int) $line->received_units] : []))->all(),
                'page' => $page, 'nextPage' => $lines->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    /** The caller locks the actor and session until the canonical line receipt commits. */
    public function receive(User $actor, string $case, int $lineId, string $key, string $precondition, int $units, string $reason): array
    {
        return $this->apply($actor, $case, $lineId, $key, $precondition, $reason, ['received' => $units], self::OPERATION);
    }

    /** The caller locks the actor and session until the canonical conforming inspection commits. */
    public function inspect(User $actor, string $case, int $lineId, string $key, string $precondition, string $reason, array $observations): array
    {
        return $this->apply($actor, $case, $lineId, $key, $precondition, $reason, ['classification' => 'conforming'] + $observations, self::INSPECT);
    }

    /** The caller owns the session transaction and tracks the private file written by each attempt. */
    public function inspectWithEvidence(
        User $actor,
        string $case,
        int $lineId,
        string $key,
        string $precondition,
        string $reason,
        array $observations,
        UploadedFile $evidence,
        string $evidenceHash,
        Closure $evidenceStored,
    ): array {
        return $this->apply(
            $actor, $case, $lineId, $key, $precondition, $reason, $observations, self::INSPECT_EVIDENCE,
            $evidence, $evidenceHash, $evidenceStored,
        );
    }

    private function apply(
        User $actor,
        string $case,
        int $lineId,
        string $key,
        string $precondition,
        string $reason,
        array $input,
        string $operation,
        ?UploadedFile $evidence = null,
        ?string $evidenceHash = null,
        ?Closure $evidenceStored = null,
    ): array {
        $inspection = $operation !== self::OPERATION;
        $action = $inspection ? 'inspect' : 'receive';
        $record = $this->intake->lockedCase($actor, $case, arrival: true);
        $line = $record->lines()->lockForUpdate()->findOrFail($lineId);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        ksort($input);
        $intent = match ($operation) {
            self::OPERATION => [$input['received'], $reason],
            self::INSPECT => [$input, $reason],
            self::INSPECT_EVIDENCE => [$input, $reason, $evidenceHash],
        };
        $fingerprint = hash('sha256', json_encode([$operation, $case, $lineId, $precondition, ...$intent], JSON_THROW_ON_ERROR));
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $record->client_id,
                'warehouse_id' => $record->warehouse_id, 'operation' => $operation, 'subject_id' => $lineId,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $record->client_id
                && (int) $receipt->warehouse_id === (int) $record->warehouse_id, 404);
            if ($receipt->operation !== $operation || (int) $receipt->subject_id !== $lineId
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($record, $line, $receipt, $operation);
        }

        abort_unless($record->state === 'inspection' && $record->arrived_at !== null && $record->authorized_at !== null
            && $line->state === ($inspection ? 'pending' : 'expected')
            && ($inspection ? $line->received_units > 0 : $line->received_units === null) && $line->goods_receipt_id === null
            && hash_equals($this->precondition($record, $line), $precondition), 409);
        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);
        $this->workflow->execute($actor, $record, $action, [
            'operation_key' => $key, 'line_id' => $lineId, 'reason' => $reason,
        ] + $input, $evidence, $evidenceStored);
        $event = $record->events()->where('operation_key', $key)->where('action', $action)
            ->where('return_line_id', $lineId)->where('user_id', $actor->id)->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->created_at]);

        return $this->receipt($record, $line, $receipts->sharedLock()->firstOrFail(), $operation);
    }

    public function operation(User $actor, string $case, int $lineId, string $key, string $operation = self::OPERATION): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: true);
        $line = $record->lines()->sharedLock()->findOrFail($lineId);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', $operation)
            ->where('subject_id', $lineId)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($record, $line, $receipt, $operation);
    }

    /** @param list<string> $paths Private paths written by this request and not confirmed by its successful attempt. */
    public function discardUncommittedEvidence(int $lineId, array $paths, bool $ownsTransaction): void
    {
        if ($paths === []) {
            return;
        }

        try {
            $connection = DB::connection();
            $pdo = $connection->getPdo();
            // The final failed commit can leave PDO open after Laravel decrements its transaction level.
            if ($ownsTransaction && $connection->transactionLevel() === 0 && $pdo->inTransaction()) {
                $pdo->rollBack();
                app('db.transactions')->rollback($connection->getName(), 0);
            }
        } catch (Throwable) {
            Log::warning('No se pudo determinar el estado de la transacción de evidencia de devolución.');

            return;
        }

        foreach ($paths as $path) {
            try {
                $disk = Storage::disk('local');
                if ($disk->exists($path) && ! ReturnLine::query()->useWritePdo()->whereKey($lineId)->where('evidence_path', $path)->exists()
                    && ! $disk->delete($path)) {
                    Log::warning('No se pudo retirar una evidencia de devolución sin confirmar.');
                }
            } catch (Throwable) {
                Log::warning('No se pudo conciliar una evidencia de devolución tras cerrar la transacción.');
            }
        }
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

    private function receipt(ReturnCase $case, ReturnLine $line, object $receipt, string $operation): array
    {
        abort_if($receipt->completed_at === null, 404);
        $inspection = $operation !== self::OPERATION;
        $event = $case->events()->where('operation_key', $receipt->operation_key)->where('action', $inspection ? 'inspect' : 'receive')
            ->where('return_line_id', $line->id)->where('user_id', $receipt->actor_id)->sharedLock()->firstOrFail();
        $after = $event->details['after'] ?? [];
        $state = $after['state'] ?? null;
        $classification = $after['classification'] ?? null;
        $valid = match ($operation) {
            self::OPERATION => in_array($state, ['pending', 'missing'], true),
            self::INSPECT => $state === 'inspected' && $classification === 'conforming',
            self::INSPECT_EVIDENCE => $state === 'inspected' && in_array($classification, self::EVIDENCE_CLASSIFICATIONS, true)
                && ($event->details['evidence_recorded'] ?? null) === true,
        };
        abort_unless($valid && isset($after['received_units']), 404);

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'lineId' => (string) $line->id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'expectedUnits' => (int) $after['expected_units'], 'receivedUnits' => (int) $after['received_units'], 'state' => $after['state'],
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ] + ($inspection ? ['classification' => $classification] : [])
            + ($operation === self::INSPECT_EVIDENCE ? ['evidenceRecorded' => true] : []);
    }
}
