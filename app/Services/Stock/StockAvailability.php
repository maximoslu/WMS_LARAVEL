<?php

namespace App\Services\Stock;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsDispatchLineAllocation;
use App\Models\Item;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Support\Stock\ShelfLife;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class StockAvailability
{
    public function eligibleUnits(StockPallet $batch, ?int $registeredUnits = null, ?int $pendingCount = null): int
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

        $pendingCount ??= $this->pendingGuidedShortages(collect([$batch->id]))->get($batch->id, 0);

        return max(0, ($registeredUnits ?? (int) $batch->quantity_units) - $pendingCount);
    }

    public function pendingGuidedShortages(Collection $batchIds): Collection
    {
        if ($batchIds->isEmpty() || ! GuidedPicking::enabled()) {
            return collect();
        }

        return DB::table('guided_picking_shortages')->whereIn('stock_pallet_id', $batchIds)
            ->whereNull('reconciled_at')->where('released_units', '>', 0)
            ->orderBy('stock_pallet_id')->orderBy('id')
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->sharedLock())
            ->get(['stock_pallet_id', 'released_units'])->groupBy('stock_pallet_id')
            ->map(fn (Collection $rows): int => (int) $rows->sum('released_units'));
    }

    /** @param iterable<StockPallet> $batches */
    public function forBatches(iterable $batches): Collection
    {
        $batches = collect($batches);
        if ($batches->isEmpty()) {
            return collect();
        }

        $ids = $batches->pluck('id');
        $reserved = StockReservation::query()->active()->whereIn('stock_pallet_id', $ids)->with('logisticUnit')->get()->groupBy('stock_pallet_id');
        $prepared = $this->preparations($ids);

        return $batches->mapWithKeys(function (StockPallet $batch) use ($reserved, $prepared): array {
            $eligible = $this->eligibleUnits($batch);
            $holds = $reserved->get($batch->id, collect());
            $loads = $prepared->get($batch->id, collect());
            $reservedUnits = (int) $holds->sum('remaining_units');
            $preparedUnits = (int) $loads->sum('units');
            $overlap = $this->preparedOverlap($holds, $loads);

            return [$batch->id => [
                'registered' => (int) $batch->quantity_units,
                'eligible' => $eligible,
                'reserved' => $reservedUnits,
                'prepared' => $preparedUnits,
                'prepared_reserved' => $overlap,
                'blocked' => max(0, (int) $batch->quantity_units - $eligible),
                'available' => max(0, $eligible - $reservedUnits - ($preparedUnits - $overlap)),
            ]];
        });
    }

    public function preparations(Collection $batchIds, bool $current = false): Collection
    {
        $open = [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING];
        $allocated = GoodsDispatchLineAllocation::query()
            ->join('goods_dispatch_lines as loading_line', 'loading_line.id', '=', 'goods_dispatch_line_allocations.goods_dispatch_line_id')
            ->join('goods_dispatches as loading_dispatch', 'loading_dispatch.id', '=', 'loading_line.goods_dispatch_id')
            ->whereIn('goods_dispatch_line_allocations.stock_pallet_id', $batchIds)
            ->whereNotNull('loading_line.confirmed_at')
            ->whereNull('loading_dispatch.stock_applied_at')->whereIn('loading_dispatch.status', $open)
            ->select('goods_dispatch_line_allocations.*', 'loading_line.source_request_line_id', 'loading_line.goods_dispatch_id')
            ->when($current, fn (Builder $query) => $query->lockForUpdate())
            ->with([
                'line' => fn ($relation) => $current ? $relation->lockForUpdate() : $relation,
                'stockPallet' => fn ($relation) => $current ? $relation->lockForUpdate() : $relation,
            ])->get()
            ->map(fn (GoodsDispatchLineAllocation $allocation): array => [
                'batch_id' => $allocation->stock_pallet_id,
                'line_id' => $allocation->source_request_line_id,
                'dispatch_id' => $allocation->goods_dispatch_id,
                'units' => $allocation->loadedUnits(),
                'pallets' => $allocation->loadedPallets(),
                'peaks' => array_keys($allocation->selectedPeakUnitsByIndex()),
                'peak_units' => $allocation->selectedPeakUnitsByIndex(),
                'partial' => $allocation->loadedPartialUnits(),
                'automatic_units' => (bool) $allocation->line?->automatic_unit_allocation,
                'serials' => $allocation->serial_numbers ?? [],
                'codes' => $allocation->logistic_unit_codes ?? [],
            ]);
        $legacy = GoodsDispatchLine::query()
            ->join('goods_dispatches as loading_dispatch', 'loading_dispatch.id', '=', 'goods_dispatch_lines.goods_dispatch_id')
            ->leftJoin('goods_dispatch_line_allocations as loading_allocation', 'loading_allocation.goods_dispatch_line_id', '=', 'goods_dispatch_lines.id')
            ->whereIn('goods_dispatch_lines.stock_pallet_id', $batchIds)
            ->whereNull('loading_allocation.id')->whereNotNull('goods_dispatch_lines.confirmed_at')
            ->whereNull('loading_dispatch.stock_applied_at')->whereIn('loading_dispatch.status', $open)
            ->select('goods_dispatch_lines.*')
            ->when($current, fn (Builder $query) => $query->lockForUpdate())
            ->get()
            ->each(fn (GoodsDispatchLine $line) => $line->setRelation('allocations', collect()))
            ->map(fn (GoodsDispatchLine $line): array => [
                'batch_id' => $line->stock_pallet_id,
                'line_id' => $line->source_request_line_id,
                'dispatch_id' => $line->goods_dispatch_id,
                'units' => $line->loadedUnitsTotal(),
                'pallets' => $line->loadedPallets(),
                'peaks' => $line->stock_peak_index ? [(int) $line->stock_peak_index] : [],
                'peak_units' => $line->stock_peak_index ? [(int) $line->stock_peak_index => (int) $line->units_per_peak] : [],
                'partial' => $line->loadedPartialUnits(),
                'serials' => [],
                'codes' => [],
            ]);

        return $allocated->concat($legacy)->filter(fn (array $row): bool => $row['units'] > 0)->groupBy('batch_id');
    }

    public function preparedOverlap(Collection $holds, Collection $loads): int
    {
        return $holds->groupBy('merchandise_request_line_id')->map(function (Collection $lineHolds, $lineId) use ($loads): int {
            if ($lineId === '') {
                return 0;
            }

            $selected = $loads->where('line_id', $lineId);
            $codes = $selected->pluck('codes')->flatten()->all();
            $serials = $selected->pluck('serials')->flatten()->map(fn (string $number) => mb_strtoupper($number))->all();

            $identified = $lineHolds->sum(fn (StockReservation $entry): int => match (true) {
                $entry->logistic_unit_id !== null => in_array($entry->logisticUnit?->code, $codes, true) ? $entry->remaining_units : 0,
                ! empty($entry->serials) => count(array_intersect(array_map(mb_strtoupper(...), $entry->serials), $serials)),
                default => 0,
            });
            $anonymous = $lineHolds->whereNull('logistic_unit_id')->filter(fn (StockReservation $entry) => empty($entry->serials));

            return min($identified + $anonymous->sum('remaining_units'), (int) $selected->sum('units'));
        })->sum();
    }
}
