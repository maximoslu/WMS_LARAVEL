<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockReservation extends Model
{
    protected $fillable = [
        'client_id', 'merchandise_request_id', 'merchandise_request_line_id',
        'stock_pallet_id', 'logistic_unit_id', 'remaining_units', 'serials', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'remaining_units' => 'integer',
            'serials' => 'array',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('remaining_units', '>', 0);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockPallet::class, 'stock_pallet_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(StockReservationEvent::class);
    }
}
