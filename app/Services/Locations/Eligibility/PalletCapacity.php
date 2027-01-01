<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use App\Models\GoodsReceiptLine;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\StockPallet;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

final class PalletCapacity
{
    /** @param list<int> $ids */
    public function read(array $ids, bool $current = false, ?int $exceptHold = null): Collection
    {
        if ($ids === []) {
            return collect();
        }
        if (DB::transactionLevel() === 0) {
            if ($current) {
                throw new LogicException('La ocupación actual requiere una transacción con las ubicaciones bloqueadas.');
            }

            return DB::transaction(fn () => $this->read($ids, exceptHold: $exceptHold));
        }

        $settings = LocationCapacitySetting::query()->whereIntegerInRaw('location_id', $ids)
            ->orderBy('location_id')->when($current, fn ($query) => $query->sharedLock())->get()->keyBy('location_id');
        $stock = StockPallet::query()->withPhysicalStock()->whereIntegerInRaw('location_id', $ids)
            ->orderBy('id')->when($current, fn ($query) => $query->lockForUpdate())->get();
        $holds = DB::table('stock_putaways')->whereIntegerInRaw('held_location_id', $ids)
            ->when($exceptHold !== null, fn ($query) => $query->where('operational_task_id', '<>', $exceptHold))
            ->orderBy('operational_task_id')->when($current, fn ($query) => $query->sharedLock())
            ->get(['held_location_id', 'logistic_unit_id'])->keyBy('held_location_id');
        $labels = LogisticUnit::query()->inStock()->where(fn ($query) => $query->whereIntegerInRaw('stock_pallet_id', $stock->modelKeys())
            ->orWhereIntegerInRaw('id', $holds->pluck('logistic_unit_id')))
            ->orderBy('id')->when($current, fn ($query) => $query->sharedLock())
            ->get(['id', 'stock_pallet_id', 'contents']);
        $byBatch = $labels->groupBy('stock_pallet_id');
        $byLocation = $stock->groupBy('location_id');
        $commitments = $labels->keyBy('id');

        return collect($ids)->mapWithKeys(function (int $id) use ($settings, $byLocation, $byBatch, $holds, $commitments): array {
            $batches = $byLocation->get($id, collect());
            $physical = 0;
            $identified = 0;
            foreach ($batches as $batch) {
                $labelled = self::labelledPallets((int) $batch->quantity_units, $byBatch->get($batch->id, collect()));
                $identified += $labelled['identified'];
                $exact = $labelled['occupied'] ?? $batch->evidencedPallets(allowPeaks: true);
                $physical = $physical === null || $exact === null ? null : $physical + $exact;
            }

            $hold = $holds->get($id);
            $unit = $hold === null ? null : $commitments->get($hold->logistic_unit_id);
            $committed = $hold === null || ($unit !== null && $batches->contains('id', $unit->stock_pallet_id)) ? 0
                : ($unit === null ? null : self::labelledPallets($unit->quantity(), collect([$unit]))['occupied']);
            $facts = $settings->get($id)?->facts ?? [];
            $max = self::limit($facts);

            return [$id => [
                'max' => $max,
                'occupied' => $physical,
                'identified' => $identified,
                'committed' => $committed,
                'available' => $max === null || $physical === null || $committed === null ? null : max(0, $max - $physical - $committed),
                'percent' => $max === null || $physical === null ? null : (int) floor(100.0 * $physical / $max),
                'has_stock' => $batches->isNotEmpty(),
                'managed' => self::managed($facts),
            ]];
        });
    }

    public static function managed(array $facts): bool
    {
        return ($facts['logistic_units']['source'] ?? null) === 'designer';
    }

    /** @return array{status: string, reason: string, message: string, metric: string}|null */
    public function restriction(?array $tally, ?int $incoming): ?array
    {
        $max = $tally['max'] ?? null;
        if ($max === null) {
            return null;
        }

        $minimumUsed = ($tally['occupied'] ?? $tally['identified']) + ($tally['committed'] ?? 0);
        if ($minimumUsed + ($incoming ?? 1) > $max || $tally['available'] === 0) {
            return ['status' => 'rejected', 'reason' => 'insufficient_capacity',
                'message' => 'No quedan plazas suficientes para los palés en esta calle.', 'metric' => 'logistic_units'];
        }

        if ($tally['available'] === null || $incoming === null) {
            return ['status' => 'review', 'reason' => 'measure_missing',
                'message' => 'Acredita los palés de la entrada y la ocupación de la calle para comprobar las plazas disponibles.', 'metric' => 'logistic_units'];
        }

        return null;
    }

    public function used(?array $tally, Closure $recordedLogisticUnits): ?int
    {
        if (($tally['max'] ?? null) === null) {
            return $recordedLogisticUnits();
        }

        return $tally['occupied'] === null || $tally['committed'] === null ? null : $tally['occupied'] + $tally['committed'];
    }

    public static function limit(array $facts): ?int
    {
        $pallets = $facts['logistic_units']['value'] ?? null;

        return self::managed($facts) && ($facts['logistic_units']['status'] ?? null) === 'accredited'
            && is_int($pallets) && $pallets > 0 ? $pallets : null;
    }

    public static function declaredReceiptPallets(GoodsReceiptLine $line, int $unitsPerPallet, int $quantity): ?int
    {
        $pallets = $line->physical_pallet_count;
        if ($unitsPerPallet <= 0 || $pallets === null || $quantity <= 0 || $line->observed_pallet_count !== null) {
            return null;
        }

        $full = (int) $line->pallet_count;
        $partialUnits = array_sum($line->peakUnits());
        if ($full === 0 && $partialUnits === 0 && $quantity === $pallets * $unitsPerPallet) {
            $full = $pallets;
        }

        return $full * $unitsPerPallet + $partialUnits === $quantity
            && self::receiptSupportsMatch($pallets, $full, $partialUnits) ? $pallets : null;
    }

    public static function receiptSupportsMatch(int $supports, int $full, int $partialUnits): bool
    {
        return $supports > 0 && ($partialUnits > 0 ? $supports > $full : $supports === $full);
    }

    /** @param Collection<int, LogisticUnit> $units */
    public static function labelledPallets(int $quantity, Collection $units): array
    {
        // A grouped label can cover several physical positions. Retired labels are
        // excluded by the caller so regrouping does not duplicate the original positions.
        $pieces = $units->flatMap(fn (LogisticUnit $unit): array => $unit->contents['pieces'] ?? []);
        $identified = $pieces->filter(fn (array $piece): bool => ($piece['slot'] ?? null) === 0 && ($piece['quantity'] ?? 0) > 0)->count();
        $complete = $quantity > 0 && $identified === $pieces->count() && $pieces->sum('quantity') === $quantity;

        return ['identified' => $identified, 'occupied' => $complete ? $identified : null];
    }
}
