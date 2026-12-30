<?php

namespace App\Models;

use App\Support\Warehouses\WarehouseCode;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    protected $fillable = [
        'client_id',
        'code',
        'name',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $warehouse): void {
            $warehouse->code = WarehouseCode::normalize($warehouse->code);
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function filterLabel(bool $homonymous = false): string
    {
        $name = $this->name ?: $this->code;
        if (! $this->active) {
            return $name.' · Histórica #'.$this->id;
        }

        return $homonymous ? $name.' · '.$this->code.' #'.$this->id : $name;
    }

    public function unlocatedStockPallets(): HasMany
    {
        return $this->hasMany(StockPallet::class, 'unlocated_warehouse_id')->whereNull('location_id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class)->catalog();
    }
}
