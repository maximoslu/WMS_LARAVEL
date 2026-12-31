<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptQuarantineCase extends Model
{
    public const PENDING = 'pending';

    public const HELD = 'held';

    public const RELEASED = 'released';

    public const CANCELLED = 'cancelled';

    public const REJECTED = 'rejected';

    public const BATCH_MARKER = 'CUARENTENA-U05.3:';

    protected $hidden = ['evidence_path', 'evidence_hash', 'operation_key', 'release_operation_key'];

    protected function casts(): array
    {
        return [
            'quantity_units' => 'integer',
            'held_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function batchMarker(): string
    {
        return self::BATCH_MARKER.$this->id;
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    public function receiptLine(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptLine::class, 'goods_receipt_line_id');
    }

    public function stockPallet(): BelongsTo
    {
        return $this->belongsTo(StockPallet::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
