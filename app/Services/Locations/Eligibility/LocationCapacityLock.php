<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use App\Models\Location;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

final class LocationCapacityLock
{
    /**
     * Lock all relevant source and destination rows in primary-key order before accessing stock.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Location>
     */
    public function acquire(array $ids, ?int $warehouseId = null): Collection
    {
        if ((new Location)->getConnection()->transactionLevel() === 0) {
            throw new LogicException('El bloqueo de ubicación requiere una transacción del llamador.');
        }

        return Location::query()->whereKey($ids)
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->orderBy('id')->lockForUpdate()->get();
    }
}
