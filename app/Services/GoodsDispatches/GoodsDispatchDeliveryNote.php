<?php

namespace App\Services\GoodsDispatches;

use App\Models\GoodsDispatch;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;

final class GoodsDispatchDeliveryNote
{
    public function __construct(private readonly GoodsDispatchWorkflowService $workflow) {}

    public function prepare(GoodsDispatch $dispatch): void
    {
        $dispatch->load(['client', 'merchandiseRequest', 'lines.item', 'lines.stockPallet', 'lines.allocations', 'lines.sourceRequestLine']);
        abort_unless(in_array($dispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true), 403);
        $this->workflow->ensureDeliveryNoteCanBeGenerated($dispatch);
    }

    public function render(GoodsDispatch $dispatch): PdfDocument
    {
        return Pdf::loadView('dispatches.delivery-note-pdf', ['dispatch' => $dispatch]);
    }
}
