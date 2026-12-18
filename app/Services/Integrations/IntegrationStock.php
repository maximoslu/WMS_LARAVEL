<?php

namespace App\Services\Integrations;

use App\Models\Item;
use App\Models\StockPallet;
use App\Services\Stock\StockAvailability;

final class IntegrationStock
{
    public function __construct(private readonly StockAvailability $availability) {}

    /** @return array{registered:int, available:int, reserved:int, blocked:int} */
    public function forItem(Item $item): array
    {
        $totals = ['registered' => 0, 'available' => 0, 'reserved' => 0, 'blocked' => 0];
        StockPallet::query()->where('client_id', $item->client_id)->where('item_id', $item->id)->official()->with('item')
            ->chunkById(100, function ($batches) use (&$totals): void {
                $values = $this->availability->forBatches($batches);
                foreach ($totals as $field => $total) {
                    $totals[$field] = $total + (int) $values->sum($field);
                }
            });

        return $totals;
    }
}
