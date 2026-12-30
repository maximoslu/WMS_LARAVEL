<?php

namespace App\Models;

use App\Support\Locations\LocationCode;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    protected $fillable = [
        'warehouse_id',
        'code',
        'name',
        'zone',
        'aisle',
        'rack',
        'level',
        'position',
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
        static::saving(function (self $location): void {
            $location->code = LocationCode::normalize($location->code);
            if ($location->isDirty(['code', 'warehouse_id', 'catalog_version']) && ! $location->retired()) {
                $owner = LocationCodeAlias::owner($location->warehouse_id, $location->code);
                if ($owner !== null && $owner !== $location->id) {
                    throw ValidationException::withMessages([
                        'code' => 'El código '.$location->code.' corresponde a una etiqueta anterior de otra ubicación de esta nave.',
                    ]);
                }
            }
        });
    }

    public function codeAliases(): HasMany
    {
        return $this->hasMany(LocationCodeAlias::class);
    }

    public function scopeWhereCodeAlias(Builder $query, string $code): Builder
    {
        return $query->whereHas('codeAliases', fn (Builder $aliases) => $aliases
            ->whereColumn('location_code_aliases.warehouse_id', 'locations.warehouse_id')->where('code', $code));
    }

    public function scopeCatalog(Builder $query): Builder
    {
        return $query->where('locations.catalog_version', 0);
    }

    public function retired(): bool
    {
        return (int) $this->catalog_version !== 0;
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function stockPallets(): HasMany
    {
        return $this->hasMany(StockPallet::class);
    }

    public function defaultItems(): HasMany
    {
        return $this->hasMany(Item::class, 'default_location_id');
    }

    public function goodsReceiptLines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }

    public function stockInventoryLocations(): HasMany
    {
        return $this->hasMany(StockInventoryLocation::class);
    }

    public function fullDisplayLabel(): string
    {
        $warehouse = $this->relationLoaded('warehouse') ? $this->getRelation('warehouse') : null;
        $warehouseName = trim((string) $warehouse?->name);
        $warehouseName = $warehouseName !== '' ? $warehouseName : trim((string) $warehouse?->code);
        $segment = trim((string) $this->name);
        $segment = $segment !== '' ? $segment : trim((string) $this->code);

        if ($warehouseName === '' || $segment === '') {
            return $warehouseName === '' ? $segment : $warehouseName;
        }

        $prefix = preg_quote($warehouseName, '/');
        if (preg_match('/^'.$prefix.'(?:$|[\s:\/\-–—])/iu', $segment) === 1) {
            return $segment;
        }

        return $warehouseName.' - '.$segment;
    }

    public function displayLabel(): string
    {
        $code = LocationCode::normalize($this->code);
        $warehouseName = trim((string) ($this->warehouse?->name ?: $this->warehouse?->code));
        $warehouseIdentity = LocationCode::normalize(($this->warehouse?->code ?? '').' '.$warehouseName);
        $name = trim((string) $this->name);
        $segment = $this->isStreetCode($code)
            ? 'Calle '.$code
            : ($name !== '' ? $name : 'Ubicacion '.$code);

        if (preg_match('/(^|\s)(NAVE\s*)?38($|\s)/u', $warehouseIdentity) === 1) {
            return 'NAVE 38 - '.$segment;
        }

        return $warehouseName !== ''
            ? $warehouseName.' - '.$segment
            : $segment;
    }

    private function isStreetCode(string $code): bool
    {
        return $code !== '' && (ctype_digit($code) || in_array($code, range('A', 'F'), true));
    }
}
