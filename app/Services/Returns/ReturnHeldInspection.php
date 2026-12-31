<?php

namespace App\Services\Returns;

use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\StockPallet;

final class ReturnHeldInspection
{
    public const CLASSIFICATIONS = ['damaged', 'reprocess', 'discard', 'unidentified'];

    public const CASE_STATES = ['inspection', 'closed'];

    public function __construct(private readonly ReturnEvidenceFile $evidence) {}

    public function activeHold(ReturnCase $case, ReturnLine $line, bool $currentRead = false): ?ReceiptQuarantineCase
    {
        if (! in_array($case->state, self::CASE_STATES, true) || $line->state !== 'held'
            || ! in_array($line->classification, self::CLASSIFICATIONS, true) || $line->received_units <= 0) {
            return null;
        }

        $receipt = $currentRead ? $line->receipt()->sharedLock()->first() : $line->receipt;
        if ($receipt === null || (int) $receipt->client_id !== (int) $case->client_id
            || ! $receipt->isConfirmed() || ! $receipt->hasStockApplied()) {
            return null;
        }

        $holds = $currentRead ? $receipt->quarantineCases()->limit(2)->sharedLock()->get() : $receipt->quarantineCases;
        $hold = $holds->count() === 1 ? $holds->first() : null;
        if ($hold === null || $hold->status !== ReceiptQuarantineCase::HELD
            || $hold->held_at === null || $hold->released_at !== null
            || (int) $hold->warehouse_id !== (int) $case->warehouse_id || $hold->quantity_units !== (int) $line->received_units) {
            return null;
        }

        $batch = $currentRead ? $hold->stockPallet()->sharedLock()->first() : $hold->stockPallet;
        if ($batch === null || ! $batch->active || $batch->status !== StockPallet::STATUS_BLOCKED
            || $batch->blocked_reason !== $hold->batchMarker() || (int) $batch->quantity_units !== $hold->quantity_units
            || (int) $batch->goods_receipt_id !== (int) $receipt->id || (int) $batch->client_id !== (int) $case->client_id) {
            return null;
        }

        return $hold;
    }

    public function requiresCurrentEvidence(ReturnCase $case, ReturnLine $line): ReceiptQuarantineCase
    {
        $hold = $this->activeHold($case, $line, currentRead: true);
        abort_unless($hold !== null && $this->evidence->read($line) !== null, 409);

        return $hold;
    }
}
