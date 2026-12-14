<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LogisticUnit extends Model
{
    public const ACTIVE = 'active';

    public const DISPATCHED = 'dispatched';

    public const RETIRED = 'retired';

    public const CODE_PATTERN = 'WMS-[0-9A-F]{20}';

    protected $fillable = [
        'code', 'client_id', 'stock_pallet_id', 'status', 'kind', 'contents',
        'operation_key', 'operation_index', 'operation_fingerprint',
    ];

    protected function casts(): array
    {
        return ['contents' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE);
    }

    public function stockPallet(): BelongsTo
    {
        return $this->belongsTo(StockPallet::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LogisticUnitEvent::class);
    }

    public function quantity(): int
    {
        return array_sum(array_column($this->contents['pieces'], 'quantity'));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::ACTIVE => 'En almacén',
            self::DISPATCHED => 'Expedida',
            default => 'Retirada',
        };
    }
}
