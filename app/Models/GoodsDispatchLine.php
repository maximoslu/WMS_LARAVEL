<?php

namespace App\Models;

use App\Models\Concerns\NormalizesLotAttribute;
use App\Support\Stock\LotNormalizer;
use App\Support\WmsLineType;
use Database\Factories\GoodsDispatchLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class GoodsDispatchLine extends Model
{
    /** @use HasFactory<GoodsDispatchLineFactory> */
    use HasFactory;

    use NormalizesLotAttribute;

    protected $fillable = [
        'goods_dispatch_id',
        'item_id',
        'stock_pallet_id',
        'line_type',
        'box_package',
        'stock_peak_index',
        'sku',
        'description',
        'lot',
        'destination_location',
        'units_per_pallet',
        'units_per_peak',
        'pallets',
        'requested_units',
        'requested_pallets',
        'requested_peaks',
        'loaded_pallets',
        'loaded_peaks',
        'loaded_partial_units',
        'automatic_unit_allocation',
        'loading_notes',
        'confirmed_by',
        'confirmed_at',
        'is_extra_line',
        'source_request_line_id',
        'fill_truck',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'stock_pallet_id' => 'integer',
            'box_package' => 'array',
            'stock_peak_index' => 'integer',
            'units_per_pallet' => 'integer',
            'units_per_peak' => 'integer',
            'pallets' => 'integer',
            'requested_units' => 'integer',
            'requested_pallets' => 'integer',
            'requested_peaks' => 'integer',
            'loaded_pallets' => 'integer',
            'loaded_peaks' => 'integer',
            'loaded_partial_units' => 'integer',
            'automatic_unit_allocation' => 'boolean',
            'confirmed_at' => 'datetime',
            'is_extra_line' => 'boolean',
            'fill_truck' => 'boolean',
        ];
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(GoodsDispatch::class, 'goods_dispatch_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function stockPallet(): BelongsTo
    {
        return $this->belongsTo(StockPallet::class);
    }

    public function sourceRequestLine(): BelongsTo
    {
        return $this->belongsTo(MerchandiseRequestLine::class, 'source_request_line_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(GoodsDispatchLineAllocation::class);
    }

    public function recordedDispatchMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'source_line_id')
            ->where('source_line_type', $this->getMorphClass())
            ->where('source_type', (new GoodsDispatch)->getMorphClass())
            ->where('movement_type', InventoryMovement::DISPATCH)->where('units_delta', '<', 0)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('inventory_movements as reversal')
                ->whereColumn('reversal.reversal_of_id', 'inventory_movements.id')->where('reversal.movement_type', InventoryMovement::REVERSAL))
            ->with(['originLocation.warehouse', 'originWarehouse'])
            ->orderBy('inventory_movements.id');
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

    public function requestedPallets(): int
    {
        return $this->isPalletLine()
            ? (int) ($this->requested_pallets ?? $this->pallets ?? 0)
            : 0;
    }

    public function requestedPeaks(): int
    {
        return $this->isPeakLine()
            ? (int) ($this->requested_peaks ?? 0)
            : 0;
    }

    public function loadedPallets(): int
    {
        if ($this->hasLoadingAllocations()) {
            return (int) $this->loadingAllocations()->sum(fn (GoodsDispatchLineAllocation $allocation): int => $allocation->loadedPallets());
        }

        return $this->isPalletLine()
            ? (int) ($this->loaded_pallets ?? $this->requestedPallets())
            : 0;
    }

    public function loadedPeaks(): int
    {
        return $this->isPeakLine()
            ? (int) ($this->loaded_peaks ?? $this->requestedPeaks())
            : 0;
    }

    public function loadedPartialUnits(): int
    {
        if ($this->automatic_unit_allocation) {
            return (int) $this->loaded_partial_units;
        }

        if ($this->hasLoadingAllocations()) {
            return (int) $this->loadingAllocations()->sum(fn (GoodsDispatchLineAllocation $allocation): int => $allocation->loadedPartialUnits());
        }

        if ($this->loaded_partial_units !== null) {
            return max(0, (int) $this->loaded_partial_units);
        }

        if ($this->isPeakLine() && $this->loadedPeaks() > 0) {
            return max(0, (int) ($this->units_per_peak ?? 0)) * $this->loadedPeaks();
        }

        return 0;
    }

    public function requestedQuantity(): int
    {
        return match ($this->lineType()) {
            WmsLineType::UNIT => $this->requestedUnitsTotal(),
            WmsLineType::PEAK => $this->requestedPeaks(),
            default => $this->requestedPallets(),
        };
    }

    public function requestedUnitsTotal(): int
    {
        if ($this->isPeakLine()) {
            $unitsFromPeaks = $this->requestedPeaks() * max(0, (int) ($this->units_per_peak ?? 0));

            return $unitsFromPeaks > 0 ? $unitsFromPeaks : max(0, (int) $this->requested_units);
        }

        $unitsFromPallets = $this->requestedPallets() * max(0, (int) ($this->units_per_pallet ?? 0));

        return $unitsFromPallets > 0 ? $unitsFromPallets : max(0, (int) $this->requested_units);
    }

    public function loadedQuantity(): int
    {
        return match ($this->lineType()) {
            WmsLineType::UNIT => $this->loadedPartialUnits(),
            WmsLineType::PEAK => $this->loadedPeaks(),
            default => $this->loadedPallets(),
        };
    }

    public function loadedUnitsTotal(): int
    {
        if ($this->automatic_unit_allocation) {
            return $this->loadedPartialUnits();
        }

        if ($this->hasLoadingAllocations()) {
            return (int) $this->loadingAllocations()
                ->sum(fn (GoodsDispatchLineAllocation $allocation): int => $allocation->loadedUnits());
        }

        return ($this->loadedPallets() * max(0, (int) ($this->units_per_pallet ?? 0)))
            + $this->loadedPartialUnits();
    }

    public function hasLoadingAllocations(): bool
    {
        if ($this->relationLoaded('allocations')) {
            return $this->allocations->isNotEmpty();
        }

        if (! $this->exists) {
            return false;
        }

        return $this->allocations()->exists();
    }

    /**
     * @return Collection<int, GoodsDispatchLineAllocation>
     */
    public function loadingAllocations()
    {
        if (! $this->relationLoaded('allocations')) {
            $this->load('allocations');
        }

        return $this->allocations;
    }

    public function requestedQuantityLabel(): string
    {
        $quantity = $this->requestedQuantity();

        return $this->box_package !== null
            ? $this->boxQuantityLabel($quantity)
            : number_format($quantity, 0, ',', '.').' '.WmsLineType::quantityLabel($this->lineType(), $quantity);
    }

    public function loadedQuantityLabel(): string
    {
        if ($this->box_package !== null) {
            return $this->boxQuantityLabel($this->loadedUnitsTotal());
        }

        if ($this->lineType() === WmsLineType::UNIT) {
            $quantity = $this->loadedQuantity();

            return number_format($quantity, 0, ',', '.').' '.WmsLineType::quantityLabel($this->lineType(), $quantity);
        }

        if ($this->loadedPartialUnits() > 0) {
            $parts = [];

            if ($this->loadedPallets() > 0) {
                $parts[] = number_format($this->loadedPallets(), 0, ',', '.').' '.WmsLineType::quantityLabel(WmsLineType::PALLET, $this->loadedPallets());
            }

            $parts[] = 'Pico: '.number_format($this->loadedPartialUnits(), 0, ',', '.').' uds';

            return implode(' + ', $parts);
        }

        $quantity = $this->loadedQuantity();

        return number_format($quantity, 0, ',', '.').' '.WmsLineType::quantityLabel($this->lineType(), $quantity);
    }

    private function boxQuantityLabel(int $units): string
    {
        $factor = $this->box_package['units_per_box'];
        $boxes = intdiv($units, $factor);

        return number_format($boxes, 0, ',', '.').' '.($boxes === 1 ? 'caja' : 'cajas')
            .' × '.number_format($factor, 0, ',', '.').' uds';
    }

    public function hasLoadingDifference(): bool
    {
        return $this->requestedUnitsTotal() !== $this->loadedUnitsTotal();
    }

    public function requiredUnits(): ?int
    {
        if (isset($this->sourceRequestLine?->logistics_authorization['pallets'][0]['quantity_units'])) {
            return (int) $this->requested_units;
        }
        $requiredUnits = (int) ($this->sourceRequestLine?->required_units ?? 0);

        return $requiredUnits > 0 ? $requiredUnits : null;
    }

    public function requiredUnitsLabel(): ?string
    {
        $requiredUnits = $this->requiredUnits();

        return $requiredUnits === null
            ? null
            : 'Necesidad a cubrir: '.number_format($requiredUnits, 0, ',', '.').' uds.';
    }

    public function requiredUnitsCoverageStatus(): ?string
    {
        $requiredUnits = $this->requiredUnits();

        if ($requiredUnits === null) {
            return null;
        }

        $loadedUnits = $this->loadedUnitsTotal();

        if ($loadedUnits < $requiredUnits) {
            return 'pending';
        }

        if ($loadedUnits > $requiredUnits) {
            return 'over';
        }

        return 'covered';
    }

    public function requiredUnitsCoverageLabel(): ?string
    {
        return match ($this->requiredUnitsCoverageStatus()) {
            'pending' => 'Pendiente',
            'covered' => 'Cubierta',
            'over' => 'Exceso operativo',
            default => null,
        };
    }

    public function loadingStatus(): string
    {
        $loadedUnits = $this->loadedUnitsTotal();
        $requestedUnits = $this->requestedUnitsTotal();

        if ($loadedUnits <= 0) {
            return 'pending';
        }

        if ($requestedUnits > 0 && $loadedUnits < $requestedUnits) {
            return 'partial';
        }

        if ($requestedUnits > 0 && $loadedUnits > $requestedUnits) {
            return 'superior';
        }

        return 'complete';
    }

    public function loadingStatusLabel(): string
    {
        return match ($this->loadingStatus()) {
            'partial' => 'Parcial',
            'complete' => 'Completo',
            'superior' => 'Carga superior a lo solicitado',
            default => 'Sin preparar',
        };
    }

    public function hasDeliveredQuantity(): bool
    {
        return $this->loadedUnitsTotal() > 0;
    }

    public function hasActualLoadedQuantity(): bool
    {
        if ((int) ($this->loaded_pallets ?? 0) > 0
            || (int) ($this->loaded_peaks ?? 0) > 0
            || (int) ($this->loaded_partial_units ?? 0) > 0) {
            return true;
        }

        return $this->relationLoaded('allocations')
            ? $this->allocations->contains(fn (GoodsDispatchLineAllocation $allocation): bool => $allocation->loadedPallets() > 0 || $allocation->loadedPartialUnits() > 0)
            : $this->allocations()->where(function ($query): void {
                $query
                    ->where('loaded_pallets', '>', 0)
                    ->orWhere('loaded_partial_units', '>', 0);
            })->exists();
    }

    public function lineOriginLabel(): string
    {
        return $this->is_extra_line ? 'Extra' : 'Pedido';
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

        return number_format((int) ($this->units_per_pallet ?? 0), 0, ',', '.').' uds/pallet';
    }

    /**
     * @return Collection<int, array{location: string, lot: string|null, quantity: string|null, units: int}>
     */
    public function pickingLocationSummaries(bool $fullLocation = false): Collection
    {
        $historical = $this->usesRecordedPickingOrigin();
        if ($historical) {
            $recorded = $this->recordedDispatchMovements->where('source_id', $this->goods_dispatch_id)
                ->where('client_id', $this->dispatch->client_id);

            if ($recorded->isNotEmpty()) {
                return $recorded->map(function (InventoryMovement $movement) use ($fullLocation): array {
                    $snapshot = $this->allocations->firstWhere('stock_pallet_id', $movement->stock_pallet_id)?->location_text;
                    $units = -(int) $movement->units_delta;

                    return [
                        'location' => $movement->dispatchOriginLabel($fullLocation) ?? (filled($snapshot) ? $snapshot : 'Sin origen acreditado'),
                        'lot' => $movement->lot,
                        'quantity' => number_format($units, 0, ',', '.').' uds',
                        'units' => $units,
                    ];
                })->values();
            }

            if ($this->allocations->isEmpty() && $this->stock_pallet_id !== null) {
                return collect([[
                    'location' => 'Sin origen acreditado',
                    'lot' => $this->lot,
                    'quantity' => $this->loadedQuantityLabel(),
                    'units' => $this->loadedUnitsTotal(),
                ]]);
            }

            return $this->allocations->map(fn (GoodsDispatchLineAllocation $allocation): array => [
                'location' => filled($allocation->location_text) ? $allocation->location_text : 'Sin origen acreditado',
                'lot' => $allocation->lot,
                'quantity' => $allocation->pickingQuantityLabel($this->lineType() === WmsLineType::UNIT),
                'units' => $allocation->loadedUnits(),
            ])->values();
        }

        if ($this->automatic_unit_allocation) {
            return collect();
        }

        if (! $this->relationLoaded('allocations')) {
            $this->load('allocations.stockPallet.location.warehouse');
        } else {
            $this->allocations->loadMissing('stockPallet.location.warehouse');
        }

        if ($this->allocations->isNotEmpty()) {
            return $this->allocations->map(fn (GoodsDispatchLineAllocation $allocation): array => [
                'location' => $allocation->pickingLocationLabel($fullLocation) ?? 'Sin ubicación registrada',
                'lot' => $allocation->lot,
                'quantity' => $allocation->pickingQuantityLabel($this->lineType() === WmsLineType::UNIT),
                'units' => $allocation->loadedUnits(),
            ])->values();
        }

        if ($this->stock_pallet_id === null && $this->stockPallet === null) {
            return collect();
        }

        $this->loadMissing('stockPallet.location.warehouse');
        $hasRecordedLoading = $this->confirmed_at !== null
            || $this->loaded_pallets !== null
            || $this->loaded_peaks !== null
            || $this->loaded_partial_units !== null;

        return collect([[
            'location' => ($fullLocation ? $this->stockPallet?->fullLocationLabel() : $this->stockPallet?->pickingLocationLabel()) ?? 'Sin ubicación registrada',
            'lot' => $this->lot,
            'quantity' => $hasRecordedLoading ? $this->loadedQuantityLabel() : null,
            'units' => $hasRecordedLoading ? $this->loadedUnitsTotal() : 0,
        ]]);
    }

    public function usesRecordedPickingOrigin(): bool
    {
        return $this->dispatch?->hasStockApplied()
            && in_array($this->dispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true);
    }

    /**
     * @return list<array{lot: string|null, units: int}>
     */
    public function automaticDeliveryNoteLots(): array
    {
        $lots = $this->allocations->sortBy('id')
            ->filter(fn (GoodsDispatchLineAllocation $allocation): bool => $allocation->loadedPartialUnits() > 0)
            ->groupBy(fn (GoodsDispatchLineAllocation $allocation): string => LotNormalizer::normalize($allocation->lot))
            ->map(fn (Collection $allocations, string|int $lot): array => [
                'lot' => (string) $lot,
                'units' => $allocations->sum->loadedPartialUnits(),
            ])->values();

        $unassigned = $this->loadedUnitsTotal() - $lots->sum('units');
        if ($unassigned > 0) {
            $lots->push(['lot' => null, 'units' => $unassigned]);
        }

        return $lots->all();
    }

    public function deliveryNoteDescription(int $limit = 90): string
    {
        $description = trim((string) preg_replace('/\s+/u', ' ', (string) $this->description));
        $sku = trim((string) $this->sku);

        if ($sku !== '' && $description !== '') {
            $withoutRepeatedSku = preg_replace(
                '/^'.preg_quote($sku, '/').'\s*(?:[-:|·]\s*)?/iu',
                '',
                $description,
                1,
            );

            if (filled($withoutRepeatedSku)) {
                $description = trim((string) $withoutRepeatedSku);
            }
        }

        return Str::limit($description !== '' ? $description : 'Sin descripción', $limit);
    }
}
