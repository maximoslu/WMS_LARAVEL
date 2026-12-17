<?php

namespace App\Services\Stock;

use App\Models\InventoryMovement;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\StockReservation;
use Illuminate\Support\Collection;

final class PilotRetirementInventory
{
    public function __construct(private readonly StockAvailability $availability) {}

    public function capture(Collection $locations): array
    {
        $batches = StockPallet::query()->whereIn('location_id', $locations->modelKeys())
            ->where('active', true)->where('quantity_units', '>', 0)->orderBy('id')->lockForUpdate()->get();
        $ids = $batches->modelKeys();
        abort_if($this->availability->preparations(collect($ids), current: true)->isNotEmpty(), 409,
            'Hay una preparación o expedición incompatible con la conciliación.');
        $units = LogisticUnit::query()->inStock()->whereIn('stock_pallet_id', $ids)
            ->orderBy('id')->sharedLock()->get()->groupBy('stock_pallet_id');
        $profiles = LocationCapacitySetting::query()->whereIn('location_id', $locations->modelKeys())
            ->orderBy('location_id')->sharedLock()->get()->keyBy('location_id');
        $physical = [];
        foreach ($locations as $location) {
            $counts = $batches->where('location_id', $location->id)->values()->map(function (StockPallet $batch) use ($units): array {
                $serials = $batch->serialNumbers();
                sort($serials, SORT_STRING);
                $identified = $units->get($batch->id, collect());

                return [
                    'batch_id' => $batch->id, 'item_id' => (int) $batch->item_id, 'quantity_units' => (int) $batch->quantity_units,
                    'lot' => $batch->lot, 'serials' => $serials,
                    'retained' => str_starts_with((string) $batch->getRawOriginal('blocked_reason'), ReceiptQuarantineCase::BATCH_MARKER),
                    'units' => $identified->map(fn (LogisticUnit $unit) => [
                        'id' => $unit->id, 'code' => $unit->code, 'quantity_units' => $unit->quantity(),
                    ])->values()->all(),
                ];
            })->all();
            $physical[] = [
                'location_id' => $location->id, 'label' => $location->fullDisplayLabel(), 'batches' => $counts,
            ];
        }

        return [
            'physical' => $physical,
            'stock' => $batches->map(fn (StockPallet $batch) => $batch->only([
                'id', 'location_id', 'client_id', 'item_id', 'quantity_units', 'lot', 'status', 'stock_category',
                'expiry_date', 'best_before_date', 'units_per_pallet', 'pico_units',
            ]))->all(),
            'reserves' => StockReservation::query()->active()->whereIn('stock_pallet_id', $ids)->orderBy('id')
                ->sharedLock()->get()->map(fn (StockReservation $reservation) => $reservation->only([
                    'id', 'stock_pallet_id', 'logistic_unit_id', 'remaining_units', 'serials', 'expires_at',
                ]))->all(),
            'profiles' => $profiles->values()->map(fn (LocationCapacitySetting $profile) => $profile->only(['location_id', 'version', 'facts']))->all(),
            'movements' => InventoryMovement::query()->where(fn ($query) => $query->whereIn('stock_pallet_id', $ids)
                ->orWhereIn('from_location_id', $locations->modelKeys())->orWhereIn('to_location_id', $locations->modelKeys()))
                ->orderBy('id')->sharedLock()->get(['id', 'movement_type', 'stock_pallet_id', 'units_delta', 'from_location_id', 'to_location_id'])->toArray(),
        ];
    }
}
