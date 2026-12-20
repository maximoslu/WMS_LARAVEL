<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use App\Models\Location;
use App\Models\LogisticUnit;
use LogicException;

final class RecordedLocationStock
{
    /**
     * Positive product units registered in active stock, including held stock and every client.
     * Use as occupied product units only where the physical scope has been reconciled.
     */
    public function positiveProductUnits(Location $location, bool $currentRead): int
    {
        if ($currentRead && $location->getConnection()->transactionLevel() === 0) {
            throw new LogicException('La lectura de stock actual requiere una transacción.');
        }

        $query = $location->stockPallets()->where('active', true)->where('quantity_units', '>', 0);

        return $currentRead
            ? (int) $query->orderBy('id')->lockForUpdate()->pluck('quantity_units')->sum()
            : (int) $query->sum('quantity_units');
    }

    public function identifiedLogisticUnits(Location $location, bool $currentRead): ?int
    {
        $stock = $location->stockPallets()->where('active', true)->where('quantity_units', '>', 0)
            ->orderBy('id')->when($currentRead, fn ($query) => $query->lockForUpdate())->pluck('quantity_units', 'id');
        if ($stock->isEmpty()) {
            return 0;
        }
        $units = LogisticUnit::query()->inStock()->whereIn('stock_pallet_id', $stock->keys())
            ->orderBy('id')->when($currentRead, fn ($query) => $query->lockForUpdate())->get()->groupBy('stock_pallet_id');
        foreach ($stock as $id => $quantity) {
            if ((int) $quantity !== $units->get($id, collect())->sum(fn (LogisticUnit $unit) => $unit->quantity())) {
                return null;
            }
        }

        return $units->sum(fn ($entries) => $entries->count());
    }
}
