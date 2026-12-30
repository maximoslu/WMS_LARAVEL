<?php

namespace App\Services\Stock;

use App\Http\Requests\StoreStockAdjustmentRequest;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockPallet;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Support\Stock\StockBatchIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockAdjustmentService
{
    public function __construct(
        private readonly InventoryMovementService $movements,
        private readonly AuditLogService $audit,
        private readonly StockBatchIdentityService $batchIdentities,
        private readonly LocationCapacityLock $locationLock,
        private readonly LocationAccreditation $accreditation,
        private readonly OperationalCapacity $capacity,
    ) {}

    public function apply(StoreStockAdjustmentRequest $request): StockPallet
    {
        return DB::transaction(function () use ($request): StockPallet {
            $correlationId = $this->audit->correlationId();
            $stockPallet = $request->mode() === StoreStockAdjustmentRequest::MODE_EXISTING
                || $request->action() === StoreStockAdjustmentRequest::ACTION_REMOVE
                    ? $this->adjustExistingStock($request)
                    : $this->createNewStock($request);

            $stockPallet->loadMissing(['client', 'item', 'location.warehouse']);
            $after = $this->movements->snapshot($stockPallet);
            $before = $request->attributes->get('stock_adjustment_before_snapshot');
            $metadata = $this->metadata($request);

            $this->movements->record(
                before: is_array($before) ? $before : $this->movements->snapshot(null),
                after: $after,
                movementType: InventoryMovement::MANUAL_ADJUSTMENT,
                idempotencyKey: "stock-adjustment:{$stockPallet->id}:{$correlationId}",
                correlationId: $correlationId,
                source: $stockPallet,
                user: $request->user(),
                metadata: $metadata,
                sourceLabel: 'manual_superadmin_adjustment',
            );

            $this->audit->record(
                event: $request->action() === StoreStockAdjustmentRequest::ACTION_REMOVE
                    ? 'stock_manual_adjustment_removed'
                    : 'stock_manual_adjustment_added',
                module: 'stock',
                description: $request->action() === StoreStockAdjustmentRequest::ACTION_REMOVE
                    ? 'Regularizacion manual de stock por superadmin: baja de unidades.'
                    : 'Regularizacion manual de stock por superadmin: alta de unidades.',
                auditable: $stockPallet,
                user: $request->user(),
                clientId: $stockPallet->client_id,
                oldValues: is_array($before) ? $before : [],
                newValues: $after,
                metadata: $metadata,
                correlationId: $correlationId,
                severity: 'important',
                request: $request,
            );

            return $stockPallet;
        }, 3);
    }

    private function adjustExistingStock(StoreStockAdjustmentRequest $request): StockPallet
    {
        $candidate = StockPallet::query()->findOrFail($request->stockPalletId());
        $location = $candidate->location_id === null ? null : $this->locationLock->acquire([(int) $candidate->location_id])->first();
        $sourceIdentity = StockBatchIdentity::fromStockPallet($candidate);
        $futureUnitsPerPallet = (int) $candidate->quantity_units <= 0
            ? $request->unitsPerPallet()
            : ((int) $candidate->units_per_pallet > 0 ? (int) $candidate->units_per_pallet : $request->unitsPerPallet());
        $destinationIdentity = $this->identityWithUnitsPerPallet($candidate, $futureUnitsPerPallet);
        $this->batchIdentities->lockIdentities([$sourceIdentity, $destinationIdentity]);

        $stockPallet = StockPallet::query()
            ->with(['client', 'item', 'location.warehouse'])
            ->lockForUpdate()
            ->findOrFail($request->stockPalletId());

        if (StockBatchIdentity::fromStockPallet($stockPallet)->hash() !== $sourceIdentity->hash()) {
            throw ValidationException::withMessages([
                'stock_pallet_id' => 'La identidad de la partida ha cambiado durante la regularizacion. Vuelve a intentarlo.',
            ]);
        }

        $isEmptyBatch = (int) $stockPallet->quantity_units <= 0;

        if ($request->integer('quantity_units') > 0 && ! $stockPallet->canSplitLooseUnits()) {
            throw ValidationException::withMessages([
                'quantity_units' => 'La composición de la partida ha cambiado. Revisa la regularización.',
            ]);
        }

        if (
            ! $isEmptyBatch
            && (int) $stockPallet->units_per_pallet > 0
            && (int) $stockPallet->units_per_pallet !== $request->unitsPerPallet()
        ) {
            throw ValidationException::withMessages([
                'units_per_pallet' => 'Las unidades por pallet deben coincidir con la partida existente.',
            ]);
        }

        if ($destinationIdentity->hash() !== $sourceIdentity->hash()) {
            $collision = $this->batchIdentities->getAfterLock($destinationIdentity)
                ->first(fn (StockPallet $candidate): bool => (int) $candidate->id !== (int) $stockPallet->id);

            if ($collision instanceof StockPallet) {
                throw ValidationException::withMessages([
                    'units_per_pallet' => 'El cambio de unidades por pallet colisionaria con otra partida activa.',
                ]);
            }
        }

        $before = $this->movements->snapshot($stockPallet);
        $quantityDelta = $request->quantityDelta();
        if ($stockPallet->serial_tracked && $quantityDelta > 0) {
            throw ValidationException::withMessages([
                'stock_pallet_id' => 'Los ajustes de esta partida requieren identificar las unidades serializadas mediante una entrada o salida.',
            ]);
        }
        $afterQuantity = $request->action() === StoreStockAdjustmentRequest::ACTION_REMOVE
            ? (int) $stockPallet->quantity_units - $quantityDelta
            : (int) $stockPallet->quantity_units + $quantityDelta;

        if ($afterQuantity < 0) {
            throw ValidationException::withMessages([
                'full_pallets' => 'No puedes quitar mas stock del disponible en la partida seleccionada.',
            ]);
        }
        $pallets = $this->countedPallets($request);
        if ($request->action() === StoreStockAdjustmentRequest::ACTION_ADD) {
            $this->assertPalletAdmission($location, $stockPallet->item, $quantityDelta, $pallets);
        }
        if ($pallets !== null && ($stockPallet->evidencedPallets() !== null || $isEmptyBatch && (float) $stockPallet->warehouse_pallets === 0.0)) {
            $stockPallet->setPalletCountEvidence(true);
        }

        $this->applyBreakdown($stockPallet, $request, $afterQuantity);
        $stockPallet->units_per_pallet = $isEmptyBatch
            ? $request->unitsPerPallet()
            : ((int) $stockPallet->units_per_pallet > 0 ? (int) $stockPallet->units_per_pallet : $request->unitsPerPallet());
        $stockPallet->warehouse_pallets = null;

        $stockPallet->save();
        $request->attributes->set('stock_adjustment_before_snapshot', $before);

        return $stockPallet->fresh(['client', 'item', 'location.warehouse']);
    }

    private function identityWithUnitsPerPallet(StockPallet $stockPallet, int $unitsPerPallet): StockBatchIdentity
    {
        return new StockBatchIdentity(
            clientId: (int) $stockPallet->client_id,
            itemId: (int) $stockPallet->item_id,
            lot: $stockPallet->lot,
            locationId: $stockPallet->location_id !== null ? (int) $stockPallet->location_id : null,
            locationText: $stockPallet->location_text,
            unitsPerPallet: $unitsPerPallet,
            status: $stockPallet->status,
            stockCategory: $stockPallet->stock_category,
            blockedReason: $stockPallet->blocked_reason,
            shelfLifeKey: $stockPallet->shelf_life_key,
            serialTracked: (bool) $stockPallet->serial_tracked,
        );
    }

    private function createNewStock(StoreStockAdjustmentRequest $request): StockPallet
    {
        $item = Item::query()->findOrFail($request->itemId());
        $location = $request->locationId() !== null
            ? $this->locationLock->acquire([$request->locationId()])->firstOrFail()
            : null;
        $pallets = $this->countedPallets($request);
        $this->assertPalletAdmission($location, $item, $request->quantityDelta(), $pallets);
        $attributes = [
            'client_id' => $request->clientId(),
            'item_id' => $item->id,
            'location_id' => $location?->id,
            'location_text' => $location?->code,
            'lot' => $request->lot(),
            'quantity_units' => $request->quantityDelta(),
            'units_per_pallet' => $request->unitsPerPallet(),
            'warehouse_pallets' => null,
            'status' => $request->stockStatus(),
            'stock_category' => $request->stockCategory(),
            'source_sheet' => 'REGULARIZACION',
            'notes' => $request->note() ?: 'Regularizacion manual superadmin.',
            'active' => true,
        ];

        foreach ($this->peakColumns($request->peaks()) as $column => $value) {
            $attributes[$column] = $value;
        }
        $identity = new StockBatchIdentity(
            clientId: $request->clientId(),
            itemId: (int) $item->id,
            lot: $request->lot(),
            locationId: $location?->id,
            locationText: null,
            unitsPerPallet: $request->unitsPerPallet(),
            status: $request->stockStatus(),
            stockCategory: $request->stockCategory(),
            blockedReason: null,
        );
        $existing = $this->batchIdentities->lockAndGet($identity);

        if ($existing->count() > 1) {
            throw ValidationException::withMessages([
                'stock_pallet_id' => 'Existen varias partidas historicas con esta identidad; deben sanearse antes de regularizarla.',
            ]);
        }

        $stockPallet = $existing->first();

        if ($stockPallet instanceof StockPallet) {
            if ($request->integer('quantity_units') > 0 && ! $stockPallet->canSplitLooseUnits()) {
                throw ValidationException::withMessages([
                    'quantity_units' => 'La partida existente tiene ocupación física o composición de palés.',
                ]);
            }

            $request->attributes->set('stock_adjustment_before_snapshot', $this->movements->snapshot($stockPallet));
            if ($pallets !== null && $stockPallet->evidencedPallets() !== null) {
                $stockPallet->setPalletCountEvidence(true);
            }
            $this->applyBreakdown(
                $stockPallet,
                $request,
                (int) $stockPallet->quantity_units + $request->quantityDelta(),
            );
            $stockPallet->warehouse_pallets = null;

            $stockPallet->save();

            return $stockPallet->fresh(['client', 'item', 'location.warehouse']);
        }

        $request->attributes->set('stock_adjustment_before_snapshot', $this->movements->snapshot(null));

        $stock = new StockPallet($attributes);
        if ($pallets !== null) {
            $stock->setPalletCountEvidence(true);
        }
        $stock->save();

        return $stock->fresh(['client', 'item', 'location.warehouse']);
    }

    private function countedPallets(StoreStockAdjustmentRequest $request): ?int
    {
        return $request->integer('quantity_units') === 0 && $request->peakUnits() === 0
            && $request->fullPallets() > 0 && $request->unitsPerPallet() > 0 ? $request->fullPallets() : null;
    }

    private function assertPalletAdmission(?Location $location, Item $item, int $quantity, ?int $pallets): void
    {
        if ($location === null || PalletCapacity::limit($this->accreditation->settings($location, currentRead: true)?->facts ?? []) === null) {
            return;
        }

        $this->capacity->assertAdmission($location, $item, $this->capacity->receiptLoad($item, $quantity, pallets: $pallets), 'location_id');
    }

    /** @return array<string, mixed> */
    private function metadata(StoreStockAdjustmentRequest $request): array
    {
        return [
            'origin' => 'regularizacion manual superadmin',
            'action' => $request->action(),
            'mode' => $request->mode(),
            'quantity_delta_requested' => $request->signedQuantityDelta(),
            'full_pallets_requested' => $request->action() === StoreStockAdjustmentRequest::ACTION_REMOVE
                ? -1 * $request->fullPallets()
                : $request->fullPallets(),
            'peak_units_requested' => $request->action() === StoreStockAdjustmentRequest::ACTION_REMOVE
                ? -1 * $request->peakUnits()
                : $request->peakUnits(),
            'peaks_requested' => $request->peaks(),
            'units_per_pallet_requested' => $request->unitsPerPallet(),
            'note' => $request->note(),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            'does_not_create_goods_receipt' => true,
            'does_not_create_goods_dispatch' => true,
        ];
    }

    private function applyBreakdown(StockPallet $stockPallet, StoreStockAdjustmentRequest $request, int $quantityUnits): void
    {
        $peaks = $this->peakValues($stockPallet);

        if ($request->action() === StoreStockAdjustmentRequest::ACTION_REMOVE) {
            foreach ($request->peaks() as $peak) {
                $index = array_search($peak, $peaks, true);

                if ($index === false) {
                    throw ValidationException::withMessages([
                        'peaks' => 'Cada pico a quitar debe coincidir con un pico existente en la partida seleccionada.',
                    ]);
                }

                unset($peaks[$index]);
            }
        } else {
            $peaks = [...$peaks, ...$request->peaks()];
        }

        $stockPallet->quantity_units = $quantityUnits;

        foreach ($this->peakColumns(array_values($peaks)) as $column => $value) {
            $stockPallet->{$column} = $value;
        }
    }

    /** @return list<int> */
    private function peakValues(StockPallet $stockPallet): array
    {
        return collect(range(1, StockPallet::MAX_PEAK_COLUMNS))
            ->map(fn (int $index): int => (int) ($stockPallet->{'peak_'.$index} ?? 0))
            ->filter(fn (int $peak): bool => $peak > 0)
            ->values()
            ->all();
    }

    /** @param list<int> $peaks
     * @return array<string, int>
     */
    private function peakColumns(array $peaks): array
    {
        $columns = [];

        foreach (range(1, StockPallet::MAX_PEAK_COLUMNS) as $index) {
            $columns['peak_'.$index] = (int) ($peaks[$index - 1] ?? 0);
        }

        return $columns;
    }
}
