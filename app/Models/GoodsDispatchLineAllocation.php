<?php

namespace App\Models;

use App\Models\Concerns\NormalizesLotAttribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsDispatchLineAllocation extends Model
{
    use NormalizesLotAttribute;

    protected $fillable = [
        'goods_dispatch_line_id',
        'stock_pallet_id',
        'lot',
        'location_text',
        'units_per_pallet',
        'loaded_pallets',
        'loaded_partial_units',
        'selected_peaks',
        'serial_numbers',
        'logistic_unit_codes',
    ];

    protected function casts(): array
    {
        return [
            'stock_pallet_id' => 'integer',
            'units_per_pallet' => 'integer',
            'loaded_pallets' => 'integer',
            'loaded_partial_units' => 'integer',
            'selected_peaks' => 'array',
            'serial_numbers' => 'array',
            'logistic_unit_codes' => 'array',
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(GoodsDispatchLine::class, 'goods_dispatch_line_id');
    }

    public function stockPallet(): BelongsTo
    {
        return $this->belongsTo(StockPallet::class);
    }

    public function pickingLocationLabel(bool $fullLocation = false): ?string
    {
        $stockLocation = $fullLocation ? $this->stockPallet?->fullLocationLabel() : $this->stockPallet?->pickingLocationLabel();

        if ($stockLocation !== null) {
            return $stockLocation;
        }

        $locationText = trim((string) $this->location_text);

        return $locationText !== '' ? $locationText : null;
    }

    public function pickingQuantityLabel(bool $unitLine = false): ?string
    {
        $parts = [];
        $pallets = $this->loadedPallets();
        $partialUnits = $this->loadedPartialUnits();

        if ($pallets > 0) {
            $unitsPerPallet = $this->actualUnitsPerPallet();
            $palletLabel = number_format($pallets, 0, ',', '.').' '.($pallets === 1 ? 'pallet' : 'pallets');
            $parts[] = $unitsPerPallet > 0
                ? $palletLabel.' × '.number_format($unitsPerPallet, 0, ',', '.').' uds = '.number_format($pallets * $unitsPerPallet, 0, ',', '.').' uds'
                : $palletLabel;
        }

        if ($partialUnits > 0) {
            $parts[] = ($unitLine ? '' : 'pico ').number_format($partialUnits, 0, ',', '.').' uds';
        }

        return $parts !== [] ? implode(' + ', $parts) : null;
    }

    public function actualUnitsPerPallet(): int
    {
        $snapshot = max(0, (int) $this->units_per_pallet);

        if ($snapshot > 0) {
            return $snapshot;
        }

        return max(0, (int) ($this->stockPallet?->units_per_pallet ?? $this->line?->units_per_pallet ?? 0));
    }

    public function loadedUnits(): int
    {
        return ($this->loadedPallets() * $this->actualUnitsPerPallet()) + $this->loadedPartialUnits();
    }

    public function loadedPallets(): int
    {
        return max(0, (int) $this->loaded_pallets);
    }

    public function loadedPartialUnits(): int
    {
        return max(0, (int) $this->loaded_partial_units);
    }

    /**
     * @return array<int, int>
     */
    public function selectedPeakUnitsByIndex(): array
    {
        $peaks = [];

        foreach ((array) ($this->selected_peaks ?? []) as $peak) {
            if (! is_array($peak)) {
                continue;
            }

            $index = (int) ($peak['index'] ?? 0);
            $units = (int) ($peak['units'] ?? 0);

            if ($index > 0 && $units > 0) {
                $peaks[$index] = $units;
            }
        }

        return $peaks;
    }
}
