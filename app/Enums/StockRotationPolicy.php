<?php

namespace App\Enums;

use App\Models\StockPallet;
use App\Support\Stock\ShelfLife;

enum StockRotationPolicy: string
{
    case Fifo = 'fifo';
    case Fefo = 'fefo';

    public function label(): string
    {
        return strtoupper($this->value);
    }

    /** @return array{string, string, int} */
    public function priority(StockPallet $batch): array
    {
        $expiry = $batch->shelf_life['expiry'] ?? ShelfLife::UNKNOWN;

        return [
            $this === self::Fefo && $expiry !== ShelfLife::UNKNOWN ? $expiry : '9999-12-31',
            $batch->received_at?->toDateString() ?? '9999-12-31',
            (int) $batch->id,
        ];
    }
}
