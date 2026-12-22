<?php

namespace App\Services\Stock;

use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Support\Stock\StockBatchIdentity;
use Closure;
use Illuminate\Validation\ValidationException;

class StockBatchRelocationService
{
    public function __construct(
        private readonly StockBatchIdentityService $batchIdentities,
    ) {}

    /**
     * Locks both the current and destination identities in deterministic order,
     * then locks the stock row. The caller must already be in a transaction.
     */
    public function lockForRelocation(int $stockPalletId, ?Location $destination, string $destinationErrorKey = 'destination_location_id'): StockPallet
    {
        $candidate = StockPallet::query()->findOrFail($stockPalletId);
        $sourceIdentity = StockBatchIdentity::fromStockPallet($candidate);
        $destinationIdentity = $this->destinationIdentity($candidate, $destination);

        $this->batchIdentities->lockIdentities([$sourceIdentity, $destinationIdentity]);

        $stockPallet = StockPallet::query()
            ->with(['client', 'item', 'location.warehouse'])
            ->lockForUpdate()
            ->findOrFail($stockPalletId);

        if (StockBatchIdentity::fromStockPallet($stockPallet)->hash() !== $sourceIdentity->hash()) {
            throw ValidationException::withMessages([
                'stock_pallet_id' => 'La identidad de la partida ha cambiado durante la reubicacion. Vuelve a intentarlo.',
            ]);
        }

        if (! (bool) $stockPallet->active) {
            throw ValidationException::withMessages([
                'stock_pallet_id' => 'La partida ya no esta activa para reubicar. Actualiza la pantalla y vuelve a intentarlo.',
            ]);
        }

        $stockPallet->assertOutsideReceiptQuarantine($destinationErrorKey);
        GuidedPicking::assertBatchRelocatable($stockPallet->id, $destinationErrorKey);

        $destinationIdentity = $this->destinationIdentity($stockPallet, $destination);
        $collisions = $this->batchIdentities->getAfterLock($destinationIdentity)
            ->reject(fn (StockPallet $candidate): bool => (int) $candidate->id === (int) $stockPallet->id);

        if ($collisions->isNotEmpty()) {
            throw ValidationException::withMessages([
                $destinationErrorKey => 'Ya existe una partida activa con la misma identidad en la ubicacion destino.',
            ]);
        }

        return $stockPallet;
    }

    /**
     * @param  list<array{location: Location, pallets: int, units?: int, error_key: string, serial_numbers?: list<string>, logistic_unit_codes?: list<string>}>  $allocations
     * @return array{
     *     source: StockPallet,
     *     source_before: array<string, mixed>,
     *     origin_location_id: int|null,
     *     origin_warehouse_id: int|null,
     *     transfers: list<array{stock_pallet: StockPallet, location: Location, pallets: int, units: int, serials: array, logistic_unit_codes: list<string>}>
     * }
     */
    public function splitFullPallets(int $stockPalletId, array $allocations, ?User $actor = null, ?Closure $validateSource = null): array
    {
        $candidate = StockPallet::query()
            ->with('location.warehouse')
            ->findOrFail($stockPalletId);
        $sourceIdentity = StockBatchIdentity::fromStockPallet($candidate);
        $destinationIdentities = collect($allocations)
            ->map(fn (array $allocation): StockBatchIdentity => $this->destinationIdentity($candidate, $allocation['location']));

        $this->batchIdentities->lockIdentities([
            $sourceIdentity,
            ...$destinationIdentities,
        ]);

        $stockPallet = StockPallet::query()
            ->with(['client', 'item', 'location.warehouse'])
            ->lockForUpdate()
            ->findOrFail($stockPalletId);

        if (StockBatchIdentity::fromStockPallet($stockPallet)->hash() !== $sourceIdentity->hash()) {
            throw ValidationException::withMessages([
                'stock_pallet_id' => 'La identidad de la partida ha cambiado durante la reubicacion. Vuelve a intentarlo.',
            ]);
        }

        if (! (bool) $stockPallet->active) {
            throw ValidationException::withMessages([
                'stock_pallet_id' => 'La partida ya no esta activa para reubicar. Actualiza la pantalla y vuelve a intentarlo.',
            ]);
        }

        GuidedPicking::assertBatchRelocatable($stockPallet->id, 'allocations');
        $validateSource?->__invoke($stockPallet);
        $loose = $stockPallet->canSplitLooseUnits();
        $requestedPallets = collect($allocations)->sum('pallets');
        $requestedUnits = collect($allocations)->sum('units');

        if ($loose && ($requestedPallets !== 0 || $requestedUnits < 1 || $requestedUnits > (int) $stockPallet->quantity_units)) {
            throw ValidationException::withMessages(['allocations' => 'Las unidades solicitadas ya no coinciden con la partida.']);
        }

        if (! $loose && ($requestedUnits !== 0 || $requestedPallets < 1 || $requestedPallets > (int) $stockPallet->full_pallets)) {
            throw ValidationException::withMessages([
                'allocations' => 'La cantidad total a repartir ya no coincide con los palets completos disponibles. Vuelve a intentarlo.',
            ]);
        }

        $unitsPerPallet = (int) $stockPallet->units_per_pallet;

        if (! $loose && $unitsPerPallet <= 0) {
            throw ValidationException::withMessages([
                'allocations' => 'La partida no tiene unidades por palet validas para poder dividirla.',
            ]);
        }

        $movedUnits = $loose ? $requestedUnits : $requestedPallets * $unitsPerPallet;
        $remainingUnits = (int) $stockPallet->quantity_units - $movedUnits;
        $peakUnits = collect(range(1, StockPallet::MAX_PEAK_COLUMNS))
            ->sum(fn (int $peakNumber): int => (int) ($stockPallet->{'peak_'.$peakNumber} ?? 0));

        if ($remainingUnits < $peakUnits) {
            throw ValidationException::withMessages([
                'allocations' => 'La composicion fisica de la partida ha cambiado y ya no permite repartir esa cantidad. Actualiza la pantalla.',
            ]);
        }

        $sourceBefore = $stockPallet->only([
            'location_id',
            'location_text',
            'quantity_units',
            'full_pallets',
            'peaks_count',
            'warehouse_pallets',
            'active',
        ]);
        $originLocationId = $stockPallet->location_id !== null ? (int) $stockPallet->location_id : null;
        $originWarehouseId = $stockPallet->location?->warehouse_id !== null
            ? (int) $stockPallet->location->warehouse_id
            : $stockPallet->unlocated_warehouse_id;
        $transfers = [];
        $unitsAtSource = (int) $stockPallet->quantity_units;

        foreach ($allocations as $allocation) {
            $destination = $allocation['location'];

            if ($originLocationId !== null && (int) $destination->id === $originLocationId) {
                throw ValidationException::withMessages([
                    $allocation['error_key'] => 'No añadas la ubicación actual: los palets no repartidos ya permanecen en ella.',
                ]);
            }

            $destinationIdentity = $this->destinationIdentity($stockPallet, $destination);
            $destinationBatches = $this->batchIdentities->getAfterLock($destinationIdentity)
                ->reject(fn (StockPallet $candidate): bool => (int) $candidate->id === (int) $stockPallet->id)
                ->values();

            if ($destinationBatches->count() > 1) {
                throw ValidationException::withMessages([
                    $allocation['error_key'] => 'Hay varias partidas activas equivalentes en la ubicación destino. Deben sanearse antes de repartir stock.',
                ]);
            }

            $pallets = (int) $allocation['pallets'];
            $units = $loose ? (int) $allocation['units'] : $pallets * $unitsPerPallet;
            $serials = StockSerials::take($stockPallet, $allocation['serial_numbers'] ?? [], $units, $allocation['error_key']);
            $destinationStock = $destinationBatches->first();

            if ($destinationStock instanceof StockPallet) {
                $destinationStock->quantity_units = (int) $destinationStock->quantity_units + $units;
                if (! $loose) {
                    $destinationStock->warehouse_pallets = null;
                }
                $destinationStock->save();
            } else {
                $destinationStock = $this->createDestinationBatch($stockPallet, $destination, $units);
            }
            StockSerials::register($destinationStock, $serials, $allocation['error_key']);
            $codes = $allocation['logistic_unit_codes'] ?? [];
            app(LogisticUnits::class)->relocate($stockPallet, $destinationStock, $codes, $pallets, array_column($serials, 'number'));

            $unitsAtSource -= $units;
            app(StockReservations::class)->transfer(
                $stockPallet, $destinationStock, $unitsAtSource, $units, array_column($serials, 'number'), $codes, $actor,
            );

            $transfers[] = [
                'stock_pallet' => $destinationStock->fresh(['client', 'item', 'location.warehouse']),
                'location' => $destination,
                'pallets' => $pallets,
                'units' => $units,
                'serials' => $serials,
                'logistic_unit_codes' => $codes,
            ];
        }

        $stockPallet->quantity_units = $remainingUnits;
        if (! $loose) {
            $stockPallet->warehouse_pallets = null;
        }
        $stockPallet->active = (int) $stockPallet->quantity_units > 0;
        $stockPallet->save();

        return [
            'source' => $stockPallet->fresh(['client', 'item', 'location.warehouse']),
            'source_before' => $sourceBefore,
            'origin_location_id' => $originLocationId,
            'origin_warehouse_id' => $originWarehouseId,
            'transfers' => $transfers,
        ];
    }

    private function destinationIdentity(StockPallet $stockPallet, ?Location $destination): StockBatchIdentity
    {
        return new StockBatchIdentity(
            clientId: (int) $stockPallet->client_id,
            itemId: (int) $stockPallet->item_id,
            lot: $stockPallet->lot,
            locationId: $destination?->id,
            locationText: $destination?->code,
            unitsPerPallet: (int) $stockPallet->units_per_pallet,
            status: $stockPallet->status,
            stockCategory: $stockPallet->stock_category,
            blockedReason: $stockPallet->blocked_reason,
            shelfLifeKey: $stockPallet->shelf_life_key,
            serialTracked: (bool) $stockPallet->serial_tracked,
            unlocatedWarehouseId: $destination === null ? $stockPallet->unlocated_warehouse_id : null,
        );
    }

    private function createDestinationBatch(StockPallet $source, Location $destination, int $units): StockPallet
    {
        $attributes = $source->only([
            'client_id',
            'item_id',
            'goods_receipt_id',
            'stock_import_id',
            'lot',
            'shelf_life',
            'serial_tracked',
            'units_per_pallet',
            'received_at',
            'imported_at',
            'status',
            'stock_category',
            'blocked_reason',
            'source_sheet',
            'notes',
        ]);
        $attributes = [
            ...$attributes,
            'location_id' => $destination->id,
            'location_text' => $destination->code,
            'pallet_code' => null,
            'quantity_units' => $units,
            'warehouse_pallets' => null,
            'active' => true,
        ];

        foreach (range(1, StockPallet::MAX_PEAK_COLUMNS) as $peakNumber) {
            $attributes['peak_'.$peakNumber] = 0;
        }

        return StockPallet::query()
            ->create($attributes)
            ->fresh(['client', 'item', 'location.warehouse']);
    }
}
