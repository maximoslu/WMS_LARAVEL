<?php

namespace App\Services\Activity;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;

final class ReceiptAuditContext
{
    public static function for(GoodsReceipt $receipt): array
    {
        $receipt->loadMissing('lines.location');
        $warehouses = $receipt->lines->map(fn (GoodsReceiptLine $line) => $line->location?->warehouse_id ?? $line->unlocated_warehouse_id)
            ->filter()->map(fn ($id): int => (int) $id)->unique()->values();

        return [
            'warehouse_id' => $warehouses->count() === 1 ? $warehouses->first() : null,
            'warehouse_ids' => $warehouses->all(),
            'receipt_number' => $receipt->receipt_number,
            'quantity_units' => $receipt->lines->sum('quantity_units'),
            'line_count' => $receipt->lines->count(),
        ];
    }
}
