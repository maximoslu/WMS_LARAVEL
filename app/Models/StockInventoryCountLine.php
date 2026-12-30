<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockInventoryCountLine extends Model
{
    public const STATES = [
        'first' => 'Pendiente',
        'second' => 'Segundo recuento',
        'review' => 'Revisión administrativa',
        'stale' => 'Stock cambiado',
        'matched' => 'Coincide',
        'adjusted' => 'Ajustada',
        'dismissed' => 'Cerrada sin ajuste',
    ];

    protected $fillable = [
        'stock_inventory_location_id', 'stock_pallet_id', 'identity', 'expected_units',
        'stock_signature', 'state', 'version', 'decided_by', 'decided_at', 'decision_reason', 'movement_id',
    ];

    protected function casts(): array
    {
        return ['identity' => 'array', 'decided_at' => 'datetime'];
    }

    public function inventoryLocation(): BelongsTo
    {
        return $this->belongsTo(StockInventoryLocation::class, 'stock_inventory_location_id');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(StockInventoryReading::class)->orderBy('id');
    }

    public function comparison(): array
    {
        $current = $this->readings->where('version', $this->version);
        $first = $current->firstWhere('round', 1);
        $second = $current->firstWhere('round', 2);
        $physical = ($second ?? $first)?->physical_units;

        return [
            'readings' => $current,
            'first' => $first,
            'second' => $second,
            'delta' => $physical === null ? null : $physical - $this->expected_units,
        ];
    }

    public function capturesSerials(): bool
    {
        return isset($this->identity['expected_serials']);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
