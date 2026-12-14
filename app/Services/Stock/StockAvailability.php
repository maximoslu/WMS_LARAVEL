<?php

namespace App\Services\Stock;

use App\Models\Item;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Support\Stock\ShelfLife;
use Illuminate\Support\Collection;

final class StockAvailability
{
    public function eligibleUnits(StockPallet $batch, ?int $registeredUnits = null): int
    {
        $item = $batch->item;
        $expiry = $batch->shelf_life['expiry'] ?? ShelfLife::UNKNOWN;

        if (! $batch->active
            || $batch->status !== StockPallet::STATUS_AVAILABLE
            || in_array($batch->stock_category, [StockPallet::CATEGORY_BLOCKED, StockPallet::CATEGORY_OBSOLETE], true)
            || in_array($item?->status, [Item::STATUS_BLOCKED, Item::STATUS_OBSOLETE], true)
            || in_array($item?->stock_category, [Item::CATEGORY_BLOCKED, Item::CATEGORY_OBSOLETE], true)
            || ($expiry !== ShelfLife::UNKNOWN && $expiry < today()->toDateString())) {
            return 0;
        }

        return max(0, $registeredUnits ?? (int) $batch->quantity_units);
    }

    /** @param iterable<StockPallet> $batches */
    public function forBatches(iterable $batches): Collection
    {
        $batches = collect($batches);
        if ($batches->isEmpty()) {
            return collect();
        }

        $reserved = StockReservation::query()->active()
            ->whereIn('stock_pallet_id', $batches->pluck('id'))
            ->groupBy('stock_pallet_id')
            ->selectRaw('stock_pallet_id, SUM(remaining_units) as units')
            ->pluck('units', 'stock_pallet_id');

        return $batches->mapWithKeys(function (StockPallet $batch) use ($reserved): array {
            $eligible = $this->eligibleUnits($batch);
            $held = (int) ($reserved[$batch->id] ?? 0);

            return [$batch->id => [
                'registered' => (int) $batch->quantity_units,
                'eligible' => $eligible,
                'reserved' => $held,
                'blocked' => max(0, (int) $batch->quantity_units - $eligible),
                'available' => max(0, $eligible - $held),
            ]];
        });
    }
}
