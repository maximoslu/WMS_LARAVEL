<?php

namespace App\Services\Stock;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Support\Stock\StockBatchIdentity;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockBatchRelocationService
{
    public function __construct(
        private readonly StockBatchIdentityService $batchIdentities,
        private readonly LocationCapacityLock $locationLock,
        private readonly OperationalCapacity $operationalCapacity,
        private readonly InventoryMovementService $movements,
        private readonly AuditLogService $audit,
    ) {}

    /** The caller authorizes the operation and validates the selected batch and destination. */
    public function relocateWhole(
        int $stockPalletId,
        int $destinationLocationId,
        User $actor,
        ?Closure $validateLocked = null,
        ?string $mobileCorrelationId = null,
    ): InventoryMovement {
        return DB::transaction(function () use ($stockPalletId, $destinationLocationId, $actor, $validateLocked, $mobileCorrelationId): InventoryMovement {
            $destination = Location::query()->with('warehouse')->findOrFail($destinationLocationId);
            $stockPallet = $this->lockForRelocation(
                $stockPalletId, $destination, validateLocked: $validateLocked, requireAccredited: $mobileCorrelationId !== null,
            );
            $correlationId = $this->audit->correlationId($mobileCorrelationId);
            $before = $this->movements->snapshot($stockPallet);
            $oldValues = $stockPallet->only(['location_id', 'location_text']);

            StockPallet::query()->whereKey($stockPallet->id)->update([
                'location_id' => $destination->id,
                'location_text' => $destination->code,
                'unlocated_warehouse_id' => null,
                'updated_at' => now(),
            ]);

            $fresh = $stockPallet->fresh(['client', 'item', 'location.warehouse']);
            $movement = $this->movements->record(
                before: $before,
                after: $this->movements->snapshot($fresh),
                movementType: InventoryMovement::TRANSFER,
                idempotencyKey: "stock-relocation:{$fresh->id}:{$correlationId}",
                correlationId: $correlationId,
                source: $fresh,
                user: $actor,
                metadata: ['reason' => 'Reubicacion operativa de stock sin cambio de cantidad.'],
            );

            $this->audit->record(
                event: 'stock_batch_relocated',
                module: 'stock',
                description: 'Partida de stock reubicada sin modificar cantidades.',
                auditable: $fresh,
                user: $actor,
                clientId: $fresh->client_id,
                oldValues: $oldValues,
                newValues: $fresh->only(['location_id', 'location_text']),
                metadata: ['item_id' => $fresh->item_id, 'sku' => $fresh->item?->sku, 'lot' => $fresh->lot],
                correlationId: $correlationId,
                source: $mobileCorrelationId === null ? 'web' : 'mobile',
                severity: 'important',
            );

            return $movement;
        }, 3);
    }

    /**
     * The caller keeps the transaction open through the transfer. Guided pilots pass
     * `validateCapacity: false` as they already lock locations and check a stricter profile.
     */
    public function lockForRelocation(
        int $stockPalletId,
        ?Location $destination,
        string $destinationErrorKey = 'destination_location_id',
        bool $validateCapacity = true,
        ?Closure $validateLocked = null,
        bool $requireAccredited = false,
    ): StockPallet {
        $candidate = StockPallet::query()->findOrFail($stockPalletId);
        if ($validateCapacity) {
            $locations = $this->locationLock->acquire(array_values(array_filter([$candidate->location_id, $destination?->id])));
            if ($destination !== null) {
                $destination = $this->lockedDestination($destination, $locations->find($destination->id), $destinationErrorKey);
            }
        }

        $sourceIdentity = StockBatchIdentity::fromStockPallet($candidate);
        $destinationIdentity = $this->destinationIdentity($candidate, $destination);

        $this->batchIdentities->lockIdentities([$sourceIdentity, $destinationIdentity]);

        $stockPallet = StockPallet::query()
            ->with(['client', 'item', 'location.warehouse'])
            ->lockForUpdate()
            ->findOrFail($stockPalletId);

        $validateLocked?->__invoke($stockPallet, $destination);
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

        $this->assertPlacementWithinWarehouse($stockPallet, $destination, $destinationErrorKey);
        $stockPallet->assertOutsideReceiptQuarantine($destinationErrorKey);
        GuidedPicking::assertBatchRelocatable($stockPallet->id, $destinationErrorKey);

        // An accounting deficit without physical stock does not consume warehouse space.
        $occupiesSpace = $stockPallet->quantity_units > 0 || $stockPallet->full_pallets > 0
            || $stockPallet->peaks_count > 0 || (float) $stockPallet->warehouse_pallets > 0;
        if ($validateCapacity && $destination !== null && $destination->id !== $stockPallet->location_id && $occupiesSpace) {
            $this->operationalCapacity->assertAdmission(
                $destination,
                $stockPallet->item,
                $this->operationalCapacity->stockLoad($stockPallet),
                $destinationErrorKey,
                requireAccredited: $requireAccredited,
            );
        }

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
        $locations = $this->locationLock->acquire(array_values(array_filter([
            $candidate->location_id,
            ...array_map(fn (array $allocation): int => (int) $allocation['location']->id, $allocations),
        ])))->keyBy('id');
        foreach ($allocations as &$allocation) {
            $destination = $allocation['location'];
            $allocation['location'] = $this->lockedDestination($destination, $locations->get($destination->id), $allocation['error_key']);
        }
        unset($allocation);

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
        $sourcePallets = $loose ? null : $this->operationalCapacity->stockLoad($stockPallet)->pallets;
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
            $this->assertPlacementWithinWarehouse($stockPallet, $destination, $allocation['error_key']);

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
            $codes = $allocation['logistic_unit_codes'] ?? [];
            $this->operationalCapacity->assertAdmission(
                $destination,
                $stockPallet->item,
                $this->operationalCapacity->stockLoad($stockPallet, $units, $codes, pallets: $loose ? null : $pallets),
                $allocation['error_key'],
            );
            $serials = StockSerials::take($stockPallet, $allocation['serial_numbers'] ?? [], $units, $allocation['error_key']);
            $destinationStock = $destinationBatches->first();

            if ($destinationStock instanceof StockPallet) {
                $destinationPallets = $loose ? null : $this->operationalCapacity->stockLoad($destinationStock)->pallets;
                $destinationStock->quantity_units = (int) $destinationStock->quantity_units + $units;
                if (! $loose) {
                    $destinationStock->warehouse_pallets = null;
                }
                if ($destinationPallets !== null && (int) $destinationStock->quantity_units === ($destinationPallets + $pallets) * $unitsPerPallet) {
                    $destinationStock->setPalletCountEvidence(true);
                }
                $destinationStock->save();
            } else {
                $destinationStock = $this->createDestinationBatch($stockPallet, $destination, $units, evidenced: ! $loose);
            }
            StockSerials::register($destinationStock, $serials, $allocation['error_key']);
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
        if ($sourcePallets !== null && $remainingUnits === ($sourcePallets - $requestedPallets) * $unitsPerPallet) {
            $stockPallet->setPalletCountEvidence(true);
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

    private function lockedDestination(Location $selected, ?Location $current, string $errorKey): Location
    {
        if ($current === null || ! $current->active || $current->retired()
            || $current->code !== $selected->code || $current->warehouse_id !== $selected->warehouse_id) {
            throw ValidationException::withMessages([$errorKey => 'La ubicación destino ha cambiado. Selecciónala de nuevo.']);
        }

        return $current;
    }

    private function assertPlacementWithinWarehouse(StockPallet $source, ?Location $destination, string $errorKey): void
    {
        if ($source->isPendingPlacement() && $destination !== null
            && (int) $destination->warehouse_id !== (int) $source->unlocated_warehouse_id) {
            throw ValidationException::withMessages([$errorKey => 'Selecciona un destino físico de la misma nave de SIN UBICAR.']);
        }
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
            unlocatedWarehouseId: $destination === null
                ? ($stockPallet->location?->warehouse_id ?? $stockPallet->unlocated_warehouse_id)
                : null,
        );
    }

    private function createDestinationBatch(StockPallet $source, Location $destination, int $units, bool $evidenced): StockPallet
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

        $stock = new StockPallet($attributes);
        $stock->setPalletCountEvidence($evidenced);
        $stock->save();

        return $stock->fresh(['client', 'item', 'location.warehouse']);
    }
}
