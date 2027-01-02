<?php

namespace App\Services\Locations;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsDispatchLineAllocation;
use App\Models\StockPallet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RetirementDispatches
{
    public const ACTIVE = 'Salidas con carga física confirmada';

    public const UNRECONCILED = 'Salidas con carga confirmada pendiente de conciliación';

    public function inspect(Collection $stock): array
    {
        $batchIds = $stock->modelKeys();
        $dispatches = GoodsDispatch::query()
            ->where('status', '<>', GoodsDispatch::STATUS_CANCELLED)
            ->whereIn('id', DB::table('goods_dispatch_lines')->where(fn (Builder $lines) => $lines
                ->whereIn('stock_pallet_id', $batchIds)
                ->orWhereIn('id', DB::table('goods_dispatch_line_allocations')
                    ->whereIn('stock_pallet_id', $batchIds)->select('goods_dispatch_line_id')))
                ->select('goods_dispatch_id'))
            ->orderBy('id')->lockForUpdate()->get();

        $open = [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING];
        $final = [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED];
        $candidates = $dispatches->reject(fn (GoodsDispatch $dispatch): bool => in_array($dispatch->status, $final, true)
            && $dispatch->hasStockApplied());
        $lines = GoodsDispatchLine::query()->whereIn('goods_dispatch_id', $candidates->modelKeys())
            ->whereNotNull('confirmed_at')
            ->where(fn ($query) => $query->whereIn('stock_pallet_id', $batchIds)
                ->orWhereIn('id', DB::table('goods_dispatch_line_allocations')
                    ->whereIn('stock_pallet_id', $batchIds)->select('goods_dispatch_line_id')))
            ->orderBy('id')->lockForUpdate()->get();
        $allocations = GoodsDispatchLineAllocation::query()->whereIn('goods_dispatch_line_id', $lines->modelKeys())
            ->orderBy('id')->lockForUpdate()->get()->groupBy('goods_dispatch_line_id');
        $batches = $stock->keyBy('id');
        $loaded = [];
        foreach ($lines as $line) {
            $assigned = $allocations->get($line->id);
            if ($assigned === null) {
                $line->setRelation('allocations', collect());
                if ($batches->has($line->stock_pallet_id)
                    && ($line->loadedUnitsTotal() > 0 || $line->loadedPallets() > 0 || $line->loadedPeaks() > 0)) {
                    $loaded[$line->goods_dispatch_id][$line->stock_pallet_id] = true;
                }

                continue;
            }

            foreach ($assigned as $allocation) {
                if ($batches->has($allocation->stock_pallet_id)
                    && ($allocation->loadedPallets() > 0 || $allocation->loadedPartialUnits() > 0 || $allocation->selectedPeakUnitsByIndex() !== [])) {
                    $loaded[$line->goods_dispatch_id][$allocation->stock_pallet_id] = true;
                }
            }
        }

        $blocking = $candidates->filter(fn (GoodsDispatch $dispatch): bool => isset($loaded[$dispatch->id]))
            ->map(function (GoodsDispatch $dispatch) use ($open, $loaded, $batches): array {
                $active = in_array($dispatch->status, $open, true) && ! $dispatch->hasStockApplied();
                $affected = $batches->only(array_keys($loaded[$dispatch->id]));

                return [
                    'id' => $dispatch->id,
                    'number' => $dispatch->dispatchNumber(),
                    'url' => route('dispatches.show', $dispatch, absolute: false),
                    'status' => $dispatch->statusLabel(),
                    'reason' => $active ? self::ACTIVE : self::UNRECONCILED,
                    'action' => $active
                        ? 'Finaliza la expedición o corrige la carga confirmada en la salida. Después, vuelve a revisar la retirada.'
                        : 'Comprueba el estado de la expedición y del movimiento de stock con Almacén. Concilia la carga antes de volver a revisar la retirada.',
                    'locations' => $affected->map(fn (StockPallet $batch): array => [
                        'id' => (int) $batch->location_id,
                        'code' => $batch->location->code,
                    ])->unique('id')->values()->all(),
                    'batch_ids' => $affected->modelKeys(),
                ];
            })->values();

        return [
            'open_ids' => $dispatches->whereIn('status', $open)->modelKeys(),
            'blocking' => $blocking->all(),
            'blockers' => $blocking->countBy('reason')->all(),
        ];
    }
}
