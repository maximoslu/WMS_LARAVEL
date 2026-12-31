<?php

namespace App\Services\Mobile;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Support\Stock\StockBatchIdentity;

final class StockRelocationPrecondition
{
    public static function for(User $actor, StockPallet $batch, Location $destination, bool $currentRead = false): string
    {
        $latestMovement = InventoryMovement::query()->where('stock_pallet_id', $batch->id)->latest('id')
            ->when($currentRead, fn ($query) => $query->sharedLock())->value('id');
        $quantity = $batch->only([
            'quantity_units', 'full_pallets', 'warehouse_pallets', 'peaks_count', 'pallet_count_evidenced',
            ...array_map(fn (int $number): string => 'peak_'.$number, range(1, StockPallet::MAX_PEAK_COLUMNS)),
        ]);
        $state = [
            'mobile-stock-relocation-v1',
            (int) $actor->id, (int) $batch->id, StockBatchIdentity::fromStockPallet($batch)->hash(),
            (int) ($batch->location?->warehouse_id ?? $batch->unlocated_warehouse_id),
            $quantity, (int) $latestMovement, $batch->getRawOriginal('updated_at'),
            (int) $destination->id, (int) $destination->warehouse_id, $destination->code,
        ];

        return hash_hmac('sha256', json_encode($state, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }
}
