<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickingReplenishment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['assessment' => 'array', 'closed_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(PickingReplenishmentRule::class, 'rule_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockPallet::class, 'stock_pallet_id');
    }
}
