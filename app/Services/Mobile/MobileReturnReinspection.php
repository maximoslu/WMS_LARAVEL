<?php

namespace App\Services\Mobile;

use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\ReturnEvent;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\Returns\ReturnEvidenceFile;
use App\Services\Returns\ReturnHeldInspection;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobileReturnReinspection
{
    public const OPERATION = 'returns.reinspect';

    public function __construct(
        private readonly MobilePortalReturnIntake $intake,
        private readonly ReturnHeldInspection $heldInspection,
        private readonly ReturnEvidenceFile $evidence,
        private readonly ReturnWorkflow $workflow,
    ) {}

    public function page(User $actor, int $clientId, int $warehouseId, int $page, int $limit): array
    {
        $this->intake->pair($actor, $clientId, $warehouseId, lock: true, arrival: true);
        $cases = $this->intake->scopedCases($actor)->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
            ->whereIn('state', ReturnHeldInspection::CASE_STATES)
            ->whereHas('dispatch', fn (Builder $dispatch) => $dispatch->whereColumn('goods_dispatches.client_id', 'return_cases.client_id'));
        $lines = ReturnLine::query()->whereIn('return_case_id', $cases->select('id'))
            ->where('state', 'held')->whereIn('classification', ReturnHeldInspection::CLASSIFICATIONS)
            ->whereNotNull('evidence_path')->whereNotNull('evidence_hash')
            ->whereHas('receipt.quarantineCases', fn (Builder $query) => $query->where('status', ReceiptQuarantineCase::HELD))
            ->with(['returnCase.dispatch:id,dispatch_number', 'movement:id,sku', 'receipt.quarantineCases.stockPallet'])
            ->orderBy('return_case_id')->orderBy('id')->simplePaginate($limit, page: $page);
        $versions = ReturnEvent::query()->whereIn('return_line_id', $lines->getCollection()->modelKeys())
            ->selectRaw('return_line_id, max(id) as version')->groupBy('return_line_id')->pluck('version', 'return_line_id');
        $items = [];
        foreach ($lines as $line) {
            $case = $line->returnCase;
            $hold = $this->heldInspection->activeHold($case, $line);
            if ($hold === null || ! $this->evidence->exists($line) || ! isset($versions[$line->id])) {
                continue;
            }
            $items[] = [
                'caseId' => $case->public_id, 'lineId' => (string) $line->id, 'reference' => $case->external_reference,
                'dispatchReference' => $case->dispatch->dispatchNumber(), 'sku' => $line->movement?->sku,
                'lot' => $line->observations['lot'] ?? null, 'receivedUnits' => (int) $line->received_units,
                'caseState' => $case->state, 'state' => 'held', 'classification' => $line->classification, 'evidenceRecorded' => true,
                'precondition' => $this->precondition($case, $line, $hold, (string) $versions[$line->id]),
            ];
        }

        return [
            'clientId' => (string) $clientId, 'warehouseId' => (string) $warehouseId, 'items' => $items,
            'page' => $page, 'nextPage' => $lines->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** The caller keeps the Mobile actor and session locked through the inspection and its receipt. */
    public function reinspect(User $actor, string $case, string $lineId, string $key, string $precondition, string $reason): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: true, portalOnly: false);
        $line = $record->lines()->whereKey($lineId)->lockForUpdate()->firstOrFail();
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $case, $lineId, $precondition, $reason], JSON_THROW_ON_ERROR));
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'operation' => self::OPERATION, 'actor_id' => $actor->id,
                'client_id' => $record->client_id, 'warehouse_id' => $record->warehouse_id, 'subject_id' => $line->id,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            $this->authorizeReceipt($receipt, $record, $actor);
            if ($receipt->operation !== self::OPERATION || (string) $receipt->subject_id !== $lineId
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($record, $line, $receipt);
        }

        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);
        $this->workflow->reinspectHeld($actor, $record, $lineId, $reason, $key,
            function (ReturnCase $case, ReturnLine $line, ReceiptQuarantineCase $hold) use ($precondition): void {
                $latest = $case->events()->where('return_line_id', $line->id)->reorder('id', 'desc')->sharedLock()->first(['id']);
                abort_unless($latest !== null && hash_equals(
                    $this->precondition($case, $line, $hold, (string) $latest->id), $precondition,
                ), 409);
            });
        $event = $this->event($record, $line, $key, $actor->id);
        $receipts->update(['completed_at' => $event->created_at]);

        return $this->receipt($record, $line, $receipts->sharedLock()->firstOrFail(), $event);
    }

    public function operation(User $actor, string $case, string $lineId, string $key): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: true, portalOnly: false);
        $line = $record->lines()->whereKey($lineId)->sharedLock()->firstOrFail();
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $line->id)->sharedLock()->firstOrFail();
        $this->authorizeReceipt($receipt, $record, $actor);

        return $this->receipt($record, $line, $receipt);
    }

    private function precondition(ReturnCase $case, ReturnLine $line, ReceiptQuarantineCase $hold, string $version): string
    {
        return hash('sha256', json_encode([
            $case->public_id, $case->state, $case->client_id, $case->warehouse_id, $case->closed_at, $version,
            $line->id, $line->state, $line->classification, $line->received_units, $line->goods_receipt_id,
            $line->getRawOriginal('observations'), $line->evidence_path, $line->evidence_mime, $line->evidence_hash,
            $hold->id, $hold->stock_pallet_id, $hold->quantity_units, $hold->held_at,
        ], JSON_THROW_ON_ERROR));
    }

    private function authorizeReceipt(object $receipt, ReturnCase $case, User $actor): void
    {
        abort_unless((int) $receipt->actor_id === (int) $actor->id && (int) $receipt->client_id === (int) $case->client_id
            && (int) $receipt->warehouse_id === (int) $case->warehouse_id, 404);
    }

    private function event(ReturnCase $case, ReturnLine $line, string $key, int $actorId): ReturnEvent
    {
        return $case->events()->where('operation_key', $key)->where('return_line_id', $line->id)
            ->where('user_id', $actorId)->where('action', 'inspect')->sharedLock()->firstOrFail();
    }

    private function receipt(ReturnCase $case, ReturnLine $line, object $receipt, ?ReturnEvent $event = null): array
    {
        abort_unless($receipt->completed_at !== null, 404);
        $event ??= $this->event($case, $line, $receipt->operation_key, (int) $receipt->actor_id);
        $after = $event->details['after'] ?? [];
        abort_unless(($event->details['held_reinspection'] ?? null) === true && ($event->details['evidence_retained'] ?? null) === true
            && isset($event->details['quarantine_id'], $after['received_units'])
            && ($after['state'] ?? null) === 'held' && ($after['classification'] ?? null) === 'conforming', 404);

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'lineId' => (string) $line->id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'quarantineId' => (string) $event->details['quarantine_id'], 'receivedUnits' => (int) $after['received_units'],
            'state' => 'held', 'classification' => 'conforming', 'evidenceRecorded' => true,
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
    }
}
