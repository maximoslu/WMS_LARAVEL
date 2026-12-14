<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'merchandise_request_id', 'user_id', 'goods_dispatch_id', 'reverts_event_id', 'operation_key', 'fingerprint',
        'event', 'before_units', 'after_units', 'reason', 'details',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(StockReservation::class, 'stock_reservation_id');
    }
}
