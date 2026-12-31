<?php

declare(strict_types=1);

use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function auditGroupedMobileCohort(string $cohort, string $label): array
{
    DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

    return DB::transaction(function () use ($cohort, $label): array {
        $prefix = 'MOB-'.$cohort;
        $receipt = GoodsReceipt::query()->where('receipt_number', $prefix.'-ENT')
            ->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA'))->sole();
        $lines = $receipt->lines()->get()->keyBy('sku');
        if ($lines->count() !== 3 || ! $receipt->hasStockApplied()) {
            throw new RuntimeException('Falta la entrada de las tres partidas.');
        }

        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->sole();
        $stock = [];
        foreach (['REPLAY' => false, 'RACE' => false, 'LOSS' => true] as $case => $expectedTransfer) {
            $line = $lines->get($prefix.'-'.$case);
            if ($line === null || (int) $line->quantity_units !== 7) {
                throw new RuntimeException('Falta una línea sintética de siete unidades.');
            }
            $batch = StockPallet::query()->where('client_id', $receipt->client_id)
                ->where('item_id', $line->item_id)->where('goods_receipt_id', $receipt->id)->sole();
            $movements = InventoryMovement::query()->where('stock_pallet_id', $batch->id)->orderBy('id')->get();
            $seed = $movements->first();
            $receipts = DB::table('mobile_operation_receipts')->where('operation', 'stock.relocate')
                ->where('client_id', $batch->client_id)->where('subject_id', $batch->id)->get();
            if ((int) $batch->quantity_units !== 7 || ! $batch->active
                || $seed?->movement_type !== InventoryMovement::RECEIPT || (int) $seed->units_delta !== 7
                || $movements->count() !== 1 + (int) $expectedTransfer || $receipts->count() !== (int) $expectedTransfer
                || (int) $seed->location_id !== (int) $line->location_id
                || $batch->location?->code !== $prefix.($expectedTransfer ? '-C' : '-ORIGIN')) {
                throw new RuntimeException('El saldo, la ubicación o el número de traslados no concilia.');
            }

            $auditCount = 0;
            if ($expectedTransfer) {
                $saved = $receipts->sole();
                $transfer = $movements[1];
                $auditCount = DB::table('audit_logs')->where('event', 'stock_batch_relocated')
                    ->where('source', 'mobile')->where('correlation_id', $transfer->correlation_id)->count();
                if ($transfer->movement_type !== InventoryMovement::TRANSFER || (int) $transfer->units_delta !== 0
                    || (int) $transfer->from_location_id !== (int) $line->location_id
                    || (int) $transfer->to_location_id !== (int) $batch->location_id
                    || (int) $saved->actor_id !== (int) $operator->id
                    || (int) $saved->inventory_movement_id !== (int) $transfer->id || $saved->completed_at === null
                    || $saved->correlation_id !== $transfer->correlation_id || $auditCount !== 1) {
                    throw new RuntimeException('El traslado LOSS, su recibo y la auditoría no concilian.');
                }
            }

            $stock[$case] = [
                'units' => 7, 'transfers' => (int) $expectedTransfer, 'transferDelta' => 0,
                'receipts' => $receipts->count(), 'audits' => $auditCount,
            ];
        }

        $holder = User::query()->where('email', 'aurora@mobile-lab.test')->sole();
        $draft = MerchandiseRequest::query()->where('notes', 'MOB-DRAFT-'.$cohort.'-UI')
            ->where('client_id', $receipt->client_id)->sole();
        $draftLine = $draft->lines()->with('item')->sole();
        $draftReceipt = DB::table('mobile_portal_draft_receipts')->where('merchandise_request_id', $draft->id)->sole();
        $reserved = StockReservation::query()->where('merchandise_request_id', $draft->id)->count();
        $dispatches = $draft->goodsDispatches()->count();
        if ($draft->status !== MerchandiseRequest::STATUS_DRAFT || (int) $draft->requested_by !== (int) $holder->id
            || $draft->shipped_at !== null || $draftLine->item?->sku !== $prefix.'-REPLAY' || (int) $draftLine->requested_units !== 1
            || (int) $draftReceipt->actor_id !== (int) $holder->id || (int) $draftReceipt->client_id !== (int) $draft->client_id
            || $draftReceipt->completed_at === null || $reserved !== 0 || $dispatches !== 0) {
            throw new RuntimeException('El borrador, su línea y su recibo no concilian.');
        }

        $notice = InboundNotice::query()->where('notes', $label)->sole();
        $read = DB::table('mobile_inbound_alert_reads as reads')
            ->join('inbound_notice_alerts as alerts', 'reads.inbound_notice_alert_id', '=', 'alerts.id')
            ->where('alerts.inbound_notice_id', $notice->id)->select('reads.user_id', 'reads.read_at')->sole();
        if ((int) $read->user_id !== (int) $operator->id || $read->read_at === null) {
            throw new RuntimeException('La lectura del aviso no pertenece al operario sintético.');
        }

        return [
            'cohort' => $cohort, 'stockUnits' => 21, 'relocations' => $stock,
            'draft' => ['orders' => 1, 'lines' => 1, 'receipts' => 1, 'reservations' => $reserved, 'dispatches' => $dispatches],
            'inbox' => ['personalReads' => 1],
        ];
    });
}
