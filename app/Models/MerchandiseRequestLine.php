<?php

namespace App\Models;

use App\Models\Concerns\NormalizesLotAttribute;
use App\Support\WmsLineType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchandiseRequestLine extends Model
{
    use HasFactory;
    use NormalizesLotAttribute;

    protected $fillable = [
        'merchandise_request_id',
        'item_id',
        'stock_pallet_id',
        'line_type',
        'box_package',
        'stock_peak_index',
        'lot',
        'destination_location',
        'units_per_pallet',
        'units_per_peak',
        'requested_pallets',
        'requested_peaks',
        'requested_units',
        'required_units',
        'fill_truck',
        'prepared_pallets',
        'prepared_peaks',
        'prepared_units',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'box_package' => 'array',
            'stock_pallet_id' => 'integer',
            'stock_peak_index' => 'integer',
            'requested_units' => 'integer',

            'required_units' => 'integer',
            'fill_truck' => 'boolean',
            'units_per_pallet' => 'integer',
            'units_per_peak' => 'integer',
            'requested_pallets' => 'integer',
            'requested_peaks' => 'integer',
            'prepared_pallets' => 'integer',
            'prepared_peaks' => 'integer',
            'prepared_units' => 'integer',
            'logistics_authorization' => 'array',
        ];
    }

    public function merchandiseRequest(): BelongsTo
    {
        return $this->belongsTo(MerchandiseRequest::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function stockPallet(): BelongsTo
    {
        return $this->belongsTo(StockPallet::class);
    }

    public function lineType(): string
    {
        return in_array((string) $this->line_type, WmsLineType::values(), true)
            ? (string) $this->line_type
            : WmsLineType::PALLET;
    }

    public function isPalletLine(): bool
    {
        return $this->lineType() === WmsLineType::PALLET;
    }

    public function isPeakLine(): bool
    {
        return $this->lineType() === WmsLineType::PEAK;
    }

    public function lineTypeLabel(): string
    {
        return $this->box_package === null ? WmsLineType::label($this->lineType()) : 'Caja';
    }

    public function requestedPalletsCount(): int
    {
        return $this->isPalletLine()
            ? (int) ($this->requested_pallets ?? 0)
            : 0;
    }

    public function requestedPeaksCount(): int
    {
        return $this->isPeakLine()
            ? (int) ($this->requested_peaks ?? 0)
            : 0;
    }

    public function requestedQuantity(): int
    {
        if ($this->box_package !== null) {
            return intdiv($this->requestedUnitsTotal(), $this->box_package['units_per_box']);
        }

        return match ($this->lineType()) {
            WmsLineType::UNIT => $this->requestedUnitsTotal(),
            WmsLineType::PEAK => $this->requestedPeaksCount(),
            default => $this->requestedPalletsCount(),
        };
    }

    public function draftSelection(): array
    {
        return [
            'item_id' => $this->item_id,
            'stock_pallet_id' => $this->stock_pallet_id,
            'line_type' => $this->box_package === null ? $this->lineType() : 'box',
            'box_name' => $this->box_package['name'] ?? null,
            'box_factor' => $this->box_package['units_per_box'] ?? null,
            'stock_peak_index' => $this->stock_peak_index,
            'quantity' => $this->requestedQuantity(),
            'destination_location' => $this->destination_location,
            'required_units' => $this->required_units,
            'fill_truck' => (bool) $this->fill_truck,
        ];
    }

    public function requestedQuantityLabel(): string
    {
        $quantity = $this->requestedQuantity();

        if ($this->box_package !== null) {
            return number_format($quantity, 0, ',', '.').' '.($quantity === 1 ? 'caja' : 'cajas')
                .' × '.number_format($this->box_package['units_per_box'], 0, ',', '.').' uds';
        }

        return number_format($quantity, 0, ',', '.').' '.WmsLineType::quantityLabel($this->lineType(), $quantity);
    }

    public function requestedUnitsTotal(): int
    {
        if ($this->isPeakLine()) {
            $unitsFromPeaks = $this->requestedPeaksCount() * max(0, (int) ($this->units_per_peak ?? 0));

            return $unitsFromPeaks > 0 ? $unitsFromPeaks : max(0, (int) $this->requested_units);
        }

        $unitsFromPallets = $this->requestedPalletsCount() * max(0, (int) ($this->units_per_pallet ?? 0));

        return $unitsFromPallets > 0 ? $unitsFromPallets : max(0, (int) $this->requested_units);
    }

    public function fulfillmentTargetUnits(): int
    {
        return $this->logistics_authorization['authorized_units'] ?? $this->requiredUnits() ?? $this->requestedUnitsTotal();
    }

    public function requiredUnits(): ?int
    {
        $requiredUnits = (int) ($this->required_units ?? 0);

        return $requiredUnits > 0 ? $requiredUnits : null;
    }

    public function requiredUnitsLabel(): ?string
    {
        $requiredUnits = $this->requiredUnits();

        return $requiredUnits === null
            ? null
            : 'Necesidad a cubrir: '.number_format($requiredUnits, 0, ',', '.').' uds.';
    }

    public function fillTruckLabel(): ?string
    {
        return $this->fill_truck ? 'PARA RELLENAR CAMION' : null;
    }

    public function unitsLabel(): string
    {
        if ($this->box_package !== null) {
            return $this->box_package['name'].' · '.number_format($this->box_package['units_per_box'], 0, ',', '.').' uds/caja';
        }

        if ($this->lineType() === WmsLineType::UNIT) {
            return 'Por unidades';
        }

        if ($this->isPeakLine()) {
            return number_format((int) ($this->units_per_peak ?? 0), 0, ',', '.').' uds';
        }

        return number_format((int) $this->units_per_pallet, 0, ',', '.').' uds/pallet';
    }
}
