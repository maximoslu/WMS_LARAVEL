<?php

namespace App\Services\Stock;

use App\Enums\StockRotationPolicy;
use App\Models\GuidedPickingRun;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\StockReservationEvent;
use App\Models\User;
use App\Support\Stock\StockPhysicalComposition;
use App\Support\WmsLineType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GuidedPickingReplan
{
    public function __construct(private StockReservations $reservations, private StockAvailability $availability) {}

    public function proposal(GuidedPickingRun $run): array
    {
        $order = $run->order;
        $pending = $run->handoff['pending'] ?? [];
        $batches = $this->batches($order, (int) $run->task->warehouse_id, array_keys($pending))->get();

        return $this->alternatives($order, $pending, $batches, false);
    }

    /** The order and its latest closed run are already locked by GuidedPicking. */
    public function protectAndRelease(MerchandiseRequest $order, GuidedPickingRun $run, Collection $history, User $actor): void
    {
        $pending = $run->handoff['pending'];
        $affected = $this->batches($order, (int) $run->task->warehouse_id, array_keys($pending))->pluck('id');
        $held = $history->whereIn('merchandise_request_line_id', array_keys($pending))->whereNotNull('stock_reservation_id');
        StockPallet::query()->whereKey($affected->merge($held->pluck('stock_pallet_id'))->unique())
            ->orderBy('id')->lockForUpdate()->get(['id']);

        foreach ($held->groupBy('stock_reservation_id') as $id => $picked) {
            $shortages = DB::table('guided_picking_shortages')->whereIn('guided_picking_line_id', $picked->pluck('id'))
                ->whereNull('reconciled_at')->whereColumn('released_units', '<', 'missing_units')->orderBy('id')->lockForUpdate()->get();
            if ($shortages->isEmpty()) {
                continue;
            }

            $hold = StockReservation::query()->active()->where('merchandise_request_id', $order->id)->lockForUpdate()->find($id);
            if ($hold === null) {
                continue;
            }

            $consumed = StockReservationEvent::query()->where('stock_reservation_id', $hold->id)->where('event', 'consumed')
                ->whereNotExists(fn ($query) => $query->from('stock_reservation_events as reversal')
                    ->whereColumn('reversal.reverts_event_id', 'stock_reservation_events.id'))->get();
            $floor = max(0, $picked->sum('picked_units') - $consumed->sum(fn ($event) => $event->before_units - $event->after_units));
            $quantity = min(max(0, $hold->remaining_units - $floor), $shortages->sum(fn ($row) => $row->missing_units - $row->released_units));
            if ($quantity < 1) {
                continue;
            }

            $keep = $hold->remaining_units - $quantity;
            $pickedSerials = $picked->flatMap(fn ($row) => $row->observation['serials'] ?? [])->intersect($hold->serials ?? [])->all();
            $serials = array_slice(array_values(array_unique([...$pickedSerials, ...($hold->serials ?? [])])), 0, $keep);
            $this->reservations->revise($order, $hold->merchandise_request_line_id, $hold->stock_pallet_id, $keep,
                (string) Str::uuid(), $actor, $hold->id, $hold->logistic_unit_id, $serials,
                expiresAt: $hold->expires_at?->isFuture() ? $hold->expires_at : null, reason: 'Saldo no localizado en preparación '.$run->preparation_uuid, continuation: $run);

            // The released unlocated quantity remains unavailable until inventory reconciles it.
            foreach ($shortages as $row) {
                $release = min($quantity, $row->missing_units - $row->released_units);
                DB::table('guided_picking_shortages')->where('id', $row->id)->increment('released_units', $release);
                $quantity -= $release;
                if ($quantity === 0) {
                    break;
                }
            }
        }
    }

    public function reserveAlternatives(MerchandiseRequest $order, GuidedPickingRun $run, Collection $plan, User $actor): array
    {
        $pending = $plan->whereNull('stock_reservation_id')->pluck('planned_units', 'merchandise_request_line_id')->all();
        if ($pending === []) {
            return [];
        }

        $batches = $this->batches($order, (int) $run->task->warehouse_id, array_keys($pending))->lockForUpdate()->get();
        $suggestions = $this->alternatives($order, $pending, $batches, true);
        $reserved = [];
        foreach ($suggestions as $row) {
            $hold = $this->reservations->revise($order, $row['line_id'], $row['batch_id'], $row['units'], (string) Str::uuid(), $actor,
                logisticUnitId: $row['logistic_unit_id'], serials: $row['serials'],
                reason: 'Alternativa de preparación '.$run->preparation_uuid, continuation: $run);
            $reserved[$hold->id] = $row['units'];
        }

        return $reserved;
    }

    private function batches(MerchandiseRequest $order, int $warehouse, array $lineIds): Builder
    {
        return StockPallet::query()->with(['item', 'location.warehouse'])->where('client_id', $order->client_id)
            ->whereIn('item_id', $order->lines()->whereKey($lineIds)->select('item_id'))->where('active', true)
            ->whereHas('location', fn ($query) => $query->where('warehouse_id', $warehouse)->where('active', true))
            ->whereNotIn('location_id', DB::table('pilot_location_write_guards')->select('location_id'))
            ->where(fn ($query) => $query->whereNull('blocked_reason')->orWhere('blocked_reason', 'not like', ReceiptQuarantineCase::BATCH_MARKER.'%'))
            ->orderBy('id');
    }

    private function alternatives(MerchandiseRequest $order, array $pending, Collection $batches, bool $lock): array
    {
        $rotation = $order->client->stock_rotation_policy ?? StockRotationPolicy::Fifo;
        $loads = $this->availability->preparations($batches->pluck('id'));
        $holds = StockReservation::query()->active()->whereIn('stock_pallet_id', $batches->pluck('id'))
            ->with('logisticUnit')->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()->groupBy('stock_pallet_id');
        $units = LogisticUnit::query()->inStock()->whereIn('stock_pallet_id', $batches->pluck('id'))->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->groupBy('stock_pallet_id');
        $disputed = DB::table('guided_picking_shortages')->where('order_id', $order->id)
            ->whereNull('reconciled_at')->whereNotNull('stock_pallet_id')->get()->groupBy('order_line_id');
        $result = [];
        $assigned = [];
        $lines = $order->lines()->with('item')->whereKey(array_keys($pending))->orderBy('id')->get();
        foreach ($lines as $line) {
            $remaining = $pending[$line->id];
            $size = max(1, match ($line->lineType()) {
                WmsLineType::PALLET => (int) $line->units_per_pallet,
                WmsLineType::PEAK => (int) $line->units_per_peak,
                default => 1,
            });
            foreach ($batches->sortBy(fn (StockPallet $batch) => $rotation->priority($batch)) as $batch) {
                if ($remaining < $size) {
                    break;
                }
                $batchHolds = $holds->get($batch->id, collect());
                if (isset($assigned[$batch->id]) || ! $this->reservations->matchesBatch($line, $batch)
                    || ($line->stock_pallet_id && (int) $line->stock_pallet_id !== (int) $batch->id)
                    || $disputed->get($line->id, collect())->contains('stock_pallet_id', $batch->id)) {
                    continue;
                }

                $prepared = $loads->get($batch->id, collect());
                $available = $this->availability->eligibleUnits($batch) - $batchHolds->sum('remaining_units')
                    - $prepared->sum('units') + $this->availability->preparedOverlap($batchHolds, $prepared);
                $labels = $units->get($batch->id, collect());
                $options = $this->options($line, $batch, $batchHolds, $labels, min($remaining, $available), $size, $lock);
                foreach ($options as [$quantity, $label, $serials]) {
                    $result[] = [
                        'line_id' => $line->id, 'batch_id' => $batch->id, 'units' => $quantity, 'sku' => $line->item?->sku,
                        'lot' => $batch->lot, 'location' => $batch->fullLocationLabel(), 'logistic_unit_id' => $label?->id,
                        'serials' => $serials, 'rotation' => $rotation->label(),
                    ];
                    $remaining -= $quantity;
                    $assigned[$batch->id] = true;
                }
            }
        }

        return $result;
    }

    private function options(MerchandiseRequestLine $line, StockPallet $batch, Collection $holds, Collection $labels, int $limit, int $size, bool $lock): array
    {
        $physical = StockPhysicalComposition::fromStockPallet($batch);
        if ($limit < $size || in_array($physical->state, ['historical', 'deficit', 'unreconciled'], true)
            || ($line->isPalletLine() && (int) $batch->units_per_pallet !== $size)) {
            return [];
        }

        $result = [];
        foreach ($labels->whereNotIn('id', $holds->pluck('logistic_unit_id')->all()) as $label) {
            $pieces = collect($label->contents['pieces']);
            $quantity = $label->quantity();
            $serials = $pieces->flatMap(fn (array $piece) => $piece['serials'] ?? [])->all();
            $matches = match ($line->lineType()) {
                WmsLineType::PALLET => $pieces->every(fn ($piece) => (int) $piece['slot'] === 0),
                WmsLineType::PEAK => $pieces->every(fn ($piece) => (int) $piece['slot'] > 0 && (int) $piece['quantity'] === $size
                    && (! $line->stock_peak_index || (int) $piece['slot'] === (int) $line->stock_peak_index)),
                default => true,
            };
            if ($matches && $quantity > 0 && $quantity <= $limit && $quantity % $size === 0
                && (! $batch->serial_tracked || count($serials) === $quantity)) {
                $result[] = [$quantity, $label, $serials];
                $limit -= $quantity;
            }
        }

        $looseHolds = $holds->whereNull('logistic_unit_id');
        if ($looseHolds->contains('merchandise_request_line_id', $line->id)) {
            return $result;
        }
        $loose = $this->availability->eligibleUnits($batch) - $labels->sum(fn (LogisticUnit $unit) => $unit->quantity())
            - $looseHolds->sum('remaining_units');
        $limit = match ($line->lineType()) {
            WmsLineType::PALLET => min($limit, $physical->fullPallets * $size - $labels->sum(fn ($label) => collect($label->contents['pieces'])
                ->where('slot', 0)->sum('quantity')) - $looseHolds->sum('remaining_units')),
            WmsLineType::PEAK => $labels->isEmpty() && $holds->isEmpty() ? min($limit, $size * collect($physical->peaksBySlot)
                ->filter(fn ($quantity, $slot) => $quantity === $size && (! $line->stock_peak_index || $slot === (int) $line->stock_peak_index))->count()) : 0,
            default => $limit,
        };
        $quantity = intdiv(max(0, min($limit, $loose)), $size) * $size;
        $serials = [];
        if ($batch->serial_tracked && $quantity > 0) {
            $taken = $holds->flatMap(fn ($hold) => $hold->serials ?? [])->merge($labels
                ->flatMap(fn ($label) => collect($label->contents['pieces'])->flatMap(fn ($piece) => $piece['serials'] ?? [])))
                ->map(mb_strtoupper(...));
            $serials = DB::table('stock_serials')->where('stock_pallet_id', $batch->id)->orderBy('id')
                ->when($lock, fn ($query) => $query->lockForUpdate())->pluck('number')
                ->reject(fn ($serial) => $taken->contains(mb_strtoupper($serial)))->take($quantity)->values()->all();
            $quantity = intdiv(count($serials), $size) * $size;
            $serials = array_slice($serials, 0, $quantity);
        }
        if ($quantity > 0) {
            $result[] = [$quantity, null, $serials];
        }

        return $result;
    }
}
