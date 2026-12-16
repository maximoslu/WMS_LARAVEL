<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use App\Models\Location;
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
}
