<?php

namespace App\Services\GoodsDispatches;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsDispatchLineAllocation;
use App\Models\LogisticUnit;
use App\Services\Stock\PackingStation;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ManifestLoadSource
{
    /** @return list<array{code: string, kind: string, source_reference: string, quantity_units: int}> */
    public function units(GoodsDispatch $dispatch, int $warehouseId, bool $lock = false): array
    {
        $dispatch->loadMissing('lines.allocations.stockPallet.location');
        $allocations = $dispatch->lines->flatMap(fn (GoodsDispatchLine $line) => $line->allocations)
            ->filter(fn (GoodsDispatchLineAllocation $allocation) => $allocation->loadedUnits() > 0);
        if (! $dispatch->hasConfirmedLoading() || $dispatch->loadedUnitsCount() < 1
            || $allocations->sum(fn (GoodsDispatchLineAllocation $allocation) => $allocation->loadedUnits()) !== $dispatch->loadedUnitsCount()) {
            $this->invalid('Guarda la preparación y sus asignaciones de stock antes de asignar el vehículo.');
        }

        foreach ($allocations as $allocation) {
            $batch = $allocation->stockPallet;
            if ($batch === null || (int) $batch->client_id !== $dispatch->client_id
                || (int) $batch->location?->warehouse_id !== $warehouseId) {
                $this->invalid('Todas las asignaciones del albarán deben pertenecer al cliente y la nave del manifiesto.');
            }
            $batch->assertOutsideReceiptQuarantine();
        }

        $parcels = $this->packingParcels($dispatch, $warehouseId, $lock);
        if ($parcels !== []) {
            return $parcels;
        }

        $codes = $allocations->flatMap(fn (GoodsDispatchLineAllocation $allocation) => $allocation->logistic_unit_codes ?? [])
            ->map(self::scanCode(...));
        $units = LogisticUnit::query()->inStock()->where('client_id', $dispatch->client_id)
            ->whereIn('code', $codes->all())->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()->keyBy('code');
        if ($codes->isEmpty() || $units->count() !== $codes->count()) {
            $this->invalid('La salida necesita identificadores físicos vigentes y exclusivos para toda la carga.');
        }

        return $allocations->flatMap(function (GoodsDispatchLineAllocation $allocation) use ($units): Collection {
            $batch = $allocation->stockPallet;
            $physicalUnits = collect($allocation->logistic_unit_codes ?? [])
                ->map(fn (string $code) => $units->get(self::scanCode($code)));
            if ($physicalUnits->contains(fn (LogisticUnit $unit) => (int) $unit->stock_pallet_id !== (int) $batch->id)
                || $physicalUnits->sum(fn (LogisticUnit $unit) => $unit->quantity()) !== $allocation->loadedUnits()) {
                $this->invalid('Las matrículas deben cubrir las cantidades preparadas de su propia partida.');
            }

            return $physicalUnits->map(fn (LogisticUnit $unit): array => [
                'code' => $unit->code,
                'kind' => $unit->kind === 'pallet' ? 'matricula' : 'bulto',
                'source_reference' => 'logistic-unit:'.$unit->id,
                'quantity_units' => $unit->quantity(),
            ]);
        })->sortBy('code')->values()->all();
    }

    public static function scanCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    /**
     * U06.3 and U06.6 can run in separate worktrees. When U06.3 is installed, an
     * enabled packing profile requires its own confirmed handoff for order dispatches.
     *
     * @return list<array{code: string, kind: string, source_reference: string, quantity_units: int}>
     */
    private function packingParcels(GoodsDispatch $dispatch, int $warehouseId, bool $lock): array
    {
        if (! class_exists(PackingStation::class) || $dispatch->merchandise_request_id === null) {
            return [];
        }
        $station = app(PackingStation::class);
        $parcels = $station->handoffParcelsForDispatch($dispatch->id, $dispatch->client_id, $warehouseId);
        if ($parcels === [] && ! $station->profile($dispatch->client_id, $warehouseId, $lock)?->enabled) {
            return [];
        }
        if ($parcels === []) {
            $this->invalid('dispatch', 'Packing debe entregar y vincular sus bultos a este albarán.');
        }

        $contents = [];
        $units = [];
        foreach ($parcels as $parcel) {
            $code = self::scanCode($parcel['code']);
            $detail = $station->handoffParcel($code, $dispatch->client_id, $warehouseId);
            if (! preg_match('/^PKG-[0-9A-F]{32}$/D', $code) || isset($units[$code]) || $detail === null
                || (int) $detail['id'] !== $parcel['id'] || (int) $detail['goods_dispatch_id'] !== $dispatch->id
                || (int) $detail['merchandise_request_id'] !== $dispatch->merchandise_request_id || $parcel['quantity_units'] < 1) {
                $this->invalid('dispatch', 'Los identificadores de packing no coinciden con el albarán vinculado.');
            }
            foreach ($station->decode($detail['contents']) as $line => $quantity) {
                $contents[$line] = ($contents[$line] ?? 0) + $quantity;
            }
            $units[$code] = [
                'code' => $code, 'kind' => 'bulto', 'source_reference' => 'packing-parcel:'.$parcel['id'],
                'quantity_units' => $parcel['quantity_units'],
            ];
        }
        $prepared = $dispatch->lines->filter(fn (GoodsDispatchLine $line) => $line->loadedUnitsTotal() > 0)
            ->groupBy('source_request_line_id')->map(fn ($lines) => $lines->sum(fn ($line) => $line->loadedUnitsTotal()))->all();
        ksort($prepared);
        ksort($contents);
        if ($contents !== $prepared) {
            $this->invalid('dispatch', 'El contenido entregado por packing no coincide con las cantidades preparadas por línea del albarán.');
        }
        ksort($units);

        return array_values($units);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['dispatch' => $message]);
    }
}
