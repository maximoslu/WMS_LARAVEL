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
        $valid = is_string($expiry) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $expiry, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);

        return [
            $this === self::Fefo && $valid ? $expiry : '9999-12-31',
            $batch->received_at?->toDateString() ?? '9999-12-31',
            (int) $batch->id,
        ];
    }
}
