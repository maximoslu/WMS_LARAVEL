<?php

namespace App\Services\Stock;

use App\Enums\StockRotationPolicy;
use App\Models\GoodsDispatch;
use App\Models\LogisticUnit;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Support\Stock\StockPhysicalComposition;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class StockRotationInventory
{
    public function __construct(private readonly StockAvailability $availability) {}

    /** @param Collection<int, StockPallet> $batches */
    public function snapshot(Collection $batches, ?int $dispatchId, bool $current = false): array
    {
        $ids = $batches->modelKeys();
        $loads = $this->availability->preparations(collect($ids), $current);
        $holds = StockReservation::query()->active()->whereIn('stock_pallet_id', $ids)
            ->with('logisticUnit')->when($current, fn ($query) => $query->lockForUpdate())->get()->groupBy('stock_pallet_id');
        $units = LogisticUnit::query()->inStock()->whereIn('stock_pallet_id', $ids)->orderBy('id')->when($current, fn ($query) => $query->lockForUpdate())->get()->groupBy('stock_pallet_id');
        $serials = DB::table('stock_serials')->whereIn('stock_pallet_id', $batches->where('serial_tracked', true)->modelKeys())
            ->orderBy('number_key')->when($current, fn ($query) => $query->lockForUpdate())->get(['stock_pallet_id', 'number'])->groupBy('stock_pallet_id');

        $shortages = $this->availability->pendingGuidedShortages(collect($ids));

        return $batches->mapWithKeys(fn (StockPallet $batch): array => [$batch->id => [
            'batch' => $batch,
            'physical' => StockPhysicalComposition::fromStockPallet($batch),
            'holds' => $holds->get($batch->id, collect()),
            'loads' => $loads->get($batch->id, collect())->where('dispatch_id', '!=', $dispatchId),
            'units' => $units->get($batch->id, collect())->toBase()->keyBy('code'),
            'serials' => $serials->get($batch->id, collect())->pluck('number')->all(),
            'eligible' => $this->availability->eligibleUnits($batch, pendingCount: $shortages->get($batch->id, 0)),
        ]])->all();
    }

    public function batches(GoodsDispatch $dispatch, Collection $itemIds, bool $lock = false, bool $forOrder = false): Collection
    {
        $batches = StockPallet::query()->with(['item', 'location.warehouse'])
            ->whereIn('item_id', $itemIds)
            ->when($forOrder, fn ($query) => $query->eligibleOrderStock($dispatch->client_id),
                fn ($query) => $query->where('client_id', $dispatch->client_id)
                    ->where('active', true)->where('stock_category', '!=', StockPallet::CATEGORY_MISC))
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();

        $policy = $dispatch->client->stock_rotation_policy
            ?? StockRotationPolicy::tryFrom($dispatch->stock_rotation_confirmation['policy'] ?? '');

        return $policy === null ? $batches : $batches->sortBy(fn (StockPallet $batch) => $policy->priority($batch))->values();
    }

    public function capacity(array $stock, ?int $requestLineId): array
    {
        $own = $requestLineId === null ? collect() : $stock['holds']->where('merchandise_request_line_id', $requestLineId);
        $foreign = $stock['holds']->diff($own);
        $loads = $stock['loads'];
        $remaining = $stock['eligible'] - $foreign->sum('remaining_units') - $loads->sum('units')
            + $this->availability->preparedOverlap($foreign, $loads);
        $hasUnassignedPartial = $loads->contains(fn (array $load): bool => ($load['partial'] ?? 0) > array_sum($load['peak_units'] ?? []));
        $unavailableCodes = $loads->pluck('codes')->flatten()->merge($foreign->map->logisticUnit->filter()->pluck('code'))->all();
        $unavailableSerials = $this->serialKeys($loads->pluck('serials')->flatten()->merge($foreign->pluck('serials')->flatten())->all());
        $claimedPeaks = $loads->pluck('peaks')->flatten()->map(fn ($slot) => (int) $slot)->all();
        $claimedPallets = max(0, (int) $loads->sum('pallets'));

        $units = $stock['units']->filter(fn (LogisticUnit $unit): bool => ! in_array($unit->code, $unavailableCodes, true)
            && ! array_intersect($unavailableSerials, $this->serialKeys(collect($unit->contents['pieces'])->pluck('serials')->flatten()->all())));
        // A load explicitly claiming a label also appears in the recorded pallet/peak counts.
        $heldOnly = $stock['units']->except($units->keys()->all())->except($loads->pluck('codes')->flatten()->all());
        $heldPieces = $heldOnly->flatMap(fn (LogisticUnit $unit) => $unit->contents['pieces']);
        $labelledPieces = $stock['units']->flatMap(fn (LogisticUnit $unit) => $unit->contents['pieces']);
        $loadedUnlabelled = $loads->where(fn (array $load) => $load['codes'] === []);

        return [
            'units' => max(0, (int) $remaining),
            'pallets' => max(0, $stock['physical']->fullPallets - $claimedPallets - $heldPieces->where('slot', 0)->count()),
            'peaks' => array_diff_key($stock['physical']->peaksBySlot, array_flip(array_merge($claimedPeaks, $heldPieces->pluck('slot')->all()))),
            'unlabelled_pallets' => $hasUnassignedPartial ? 0 : max(0, $stock['physical']->fullPallets - $labelledPieces->where('slot', 0)->count() - $loadedUnlabelled->sum('pallets')),
            'unlabelled_peaks' => $hasUnassignedPartial ? [] : array_diff_key($stock['physical']->peaksBySlot, array_flip(array_merge($claimedPeaks, $labelledPieces->pluck('slot')->all()))),
            'codes' => $units,
            'serials' => array_values(array_diff($this->serialKeys($stock['serials']), $unavailableSerials)),
        ];
    }

    /** @return list<string> */
    public function serialKeys(array $numbers): array
    {
        return array_map(mb_strtoupper(...), $numbers);
    }
}
