<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use App\Models\Item;
use App\Models\LogisticUnit;
use App\Models\StockPallet;
use Illuminate\Support\Collection;

final class OperationalOccupation
{
    /** @param list<int> $locationIds */
    public function read(array $locationIds, bool $current = false): Collection
    {
        $stock = StockPallet::query()->withPhysicalStock()->whereIntegerInRaw('location_id', $locationIds)
            ->orderBy('id')->when($current, fn ($query) => $query->lockForUpdate())
            ->get(['id', 'location_id', 'item_id', 'quantity_units', 'units_per_pallet', 'full_pallets', 'peaks_count', 'warehouse_pallets']);
        $items = Item::query()->whereIntegerInRaw('id', $stock->pluck('item_id')->unique())
            ->when($current, fn ($query) => $query->sharedLock())->pluck('catalog', 'id');
        $labels = LogisticUnit::query()->inStock()->whereIntegerInRaw('stock_pallet_id', $stock->modelKeys())
            ->orderBy('id')->when($current, fn ($query) => $query->lockForUpdate())
            ->get(['id', 'stock_pallet_id', 'contents'])->groupBy('stock_pallet_id');

        return $stock->groupBy('location_id')->map(function (Collection $batches) use ($items, $labels): array {
            $amounts = $this->empty();
            foreach ($batches as $batch) {
                $quantity = max(0, (int) $batch->quantity_units);
                $identified = $labels->get($batch->id, collect());
                $load = $this->article($items->get($batch->item_id) ?? [], $quantity)->amounts;
                $load['logistic_units'] = $quantity > 0 && $identified->sum(fn (LogisticUnit $unit) => $unit->quantity()) === $quantity
                    ? $identified->count() : null;
                if (! $this->unitHandled($batch) || $identified->isNotEmpty()) {
                    $load['weight_g'] = $load['volume_cm3'] = null;
                }
                if ($quantity === 0) {
                    // A legacy physical record without reconciled units makes its contribution unknown.
                    $load = array_fill_keys(array_keys($amounts), null);
                }
                foreach ($amounts as $axis => $amount) {
                    $addition = $load[$axis];
                    $amounts[$axis] = $amount === null || $addition === null || $addition > PHP_INT_MAX - $amount
                        ? null : $amount + $addition;
                }
            }

            return $amounts;
        });
    }

    /** @return array<string, int> */
    public function empty(): array
    {
        return array_fill_keys(array_keys(LocationAccreditation::MEASURES), 0);
    }

    /**
     * Catalog measurements describe one unit of the stocked article. They do
     * not describe a loaded pallet, stacking height or packaging outside the SKU.
     */
    public function article(array $catalog, int $quantity, ?int $logisticUnits = null, bool $unitHandled = true, ?int $pallets = null): LocationMeasures
    {
        $length = $this->rounded($catalog['length_mm'] ?? null);
        $width = $this->rounded($catalog['width_mm'] ?? null);
        $height = $this->rounded($catalog['height_mm'] ?? null);
        $weight = $this->rounded($catalog['gross_weight_kg'] ?? null, 1000 * $quantity);
        $volume = $length === null || $width === null || $height === null
            ? null : $this->rounded((float) $length * $width * $height, $quantity / 1000);

        return new LocationMeasures([
            'product_units' => $quantity,
            'logistic_units' => $logisticUnits,
            'weight_g' => $weight,
            'volume_cm3' => $volume,
        ], $length, $width, $height, physicalLoadKnown: $unitHandled, pallets: $pallets);
    }

    public function unitHandled(StockPallet $batch): bool
    {
        return (int) $batch->units_per_pallet === 0 && (int) $batch->full_pallets === 0
            && (int) $batch->peaks_count === 0 && (float) $batch->warehouse_pallets === 0.0;
    }

    private function rounded(mixed $value, float $multiplier = 1): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }
        $rounded = ceil((float) $value * $multiplier);

        return $rounded > 0 && $rounded < PHP_INT_MAX ? (int) $rounded : null;
    }
}
