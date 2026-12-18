<?php

namespace App\Services\CapacityPlanning;

use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

final class WarehouseCapacity
{
    /**
     * Internal read model. Callers authorize the complete warehouse before reading.
     * Physical reservations are already included in the observed stock.
     */
    public function snapshot(Warehouse $warehouse): array
    {
        $locations = $warehouse->locations()->orderBy('code')->get(['id', 'code', 'zone', 'active']);
        $ids = $locations->modelKeys();
        $facts = LocationCapacitySetting::query()->whereIntegerInRaw('location_id', $ids)->pluck('facts', 'location_id');
        $stock = StockPallet::query()->withPhysicalStock()->whereIntegerInRaw('location_id', $ids)
            ->get(['id', 'location_id', 'client_id', 'quantity_units', 'status', 'stock_category', 'blocked_reason']);
        $units = LogisticUnit::query()->inStock()->whereIntegerInRaw('stock_pallet_id', $stock->modelKeys())
            ->get(['id', 'stock_pallet_id', 'contents'])->groupBy('stock_pallet_id');
        $byLocation = $stock->groupBy('location_id');

        $rows = $locations->mapWithKeys(function ($location) use ($facts, $byLocation, $units): array {
            $entries = $byLocation->get($location->id, collect());
            $profile = $facts->get($location->id) ?? [];
            $held = $entries->contains(fn (StockPallet $batch) => $batch->status !== StockPallet::STATUS_AVAILABLE
                || $batch->stock_category === StockPallet::CATEGORY_BLOCKED
                || str_starts_with((string) $batch->blocked_reason, ReceiptQuarantineCase::BATCH_MARKER));
            $identified = $this->identified($entries, $units);

            return [$location->id => [
                'id' => $location->id,
                'code' => $location->code,
                'zone' => filled($location->zone) ? $location->zone : 'Sin zona',
                'active' => $location->active,
                'use' => $this->accredited($profile, 'use'),
                'facts' => $profile,
                'product_units' => $entries->sum(fn (StockPallet $batch) => max(0, $batch->quantity_units)),
                'logistic_units' => $identified,
                'physical_stock' => $entries->isNotEmpty(),
                'stock_client_ids' => $entries->pluck('client_id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
                'held' => $held,
            ]];
        });

        return [
            'warehouse_id' => $warehouse->id,
            'as_of' => now()->toIso8601String(),
            'locations' => $rows->all(),
            'coverage' => [
                'locations' => $rows->count(),
                'locations_with_accredited_places' => $rows->filter(fn ($row) => $this->accredited($row['facts'], 'logistic_units') !== null)->count(),
                'accredited_places' => $rows->sum(fn ($row) => $this->accredited($row['facts'], 'logistic_units') ?? 0),
                'locations_with_identified_occupation' => $rows->whereNotNull('logistic_units')->count(),
                'identified_occupied_places' => $rows->sum('logistic_units'),
            ],
        ];
    }

    private function identified(Collection $entries, Collection $units): ?int
    {
        $count = 0;
        foreach ($entries as $batch) {
            $labels = $units->get($batch->id, collect());
            if ($batch->quantity_units <= 0 || $labels->sum(fn (LogisticUnit $unit) => $unit->quantity()) !== $batch->quantity_units) {
                return null;
            }
            $count += $labels->count();
        }

        return $count;
    }

    private function accredited(array $facts, string $key): mixed
    {
        return ($facts[$key]['status'] ?? null) === 'accredited' ? $facts[$key]['value'] : null;
    }
}
