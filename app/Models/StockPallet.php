<?php

namespace App\Models;

use App\Enums\MerchandiseManagementMode;
use App\Models\Concerns\HasPeakBreakdown;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockReservations;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\PeakBreakdown;
use App\Support\Stock\ShelfLife;
use App\Support\Stock\StockBatchCalculator;
use Database\Factories\StockPalletFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockPallet extends Model
{
    /** @use HasFactory<StockPalletFactory> */
    use HasFactory;

    use HasPeakBreakdown;

    public const MAX_PEAK_COLUMNS = 10;

    public const PENDING_PLACEMENT_NOTICE = 'Esta mercancía está pendiente de ubicación física. Puede prepararse y expedirse directamente desde su nave';

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_OBSOLETE = 'obsolete';

    public const CATEGORY_IN_USE = Item::CATEGORY_IN_USE;

    public const CATEGORY_BLOCKED = Item::CATEGORY_BLOCKED;

    public const CATEGORY_OBSOLETE = Item::CATEGORY_OBSOLETE;

    public const CATEGORY_MISC = Item::CATEGORY_MISC;

    private bool $palletEvidenceProvided = false;

    protected $fillable = [
        'client_id',
        'item_id',
        'goods_receipt_id',
        'stock_import_id',
        'location_id',
        'unlocated_warehouse_id',
        'location_text',
        'pallet_code',
        'lot',
        'shelf_life',
        'serial_tracked',
        'quantity_units',
        'units_per_pallet',
        'full_pallets',
        'peaks_count',
        'warehouse_pallets',
        'peak_1',
        'peak_2',
        'peak_3',
        'peak_4',
        'peak_5',
        'peak_6',
        'peak_7',
        'peak_8',
        'peak_9',
        'peak_10',
        'additional_peaks',
        'received_at',
        'imported_at',
        'status',
        'stock_category',
        'blocked_reason',
        'source_sheet',
        'notes',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'shelf_life' => 'array',
            'serial_tracked' => 'boolean',
            'quantity_units' => 'integer',
            'units_per_pallet' => 'integer',
            'full_pallets' => 'integer',
            'peaks_count' => 'integer',
            'warehouse_pallets' => 'decimal:2',
            'pallet_count_evidenced' => 'boolean',
            'peak_1' => 'integer',
            'peak_2' => 'integer',
            'peak_3' => 'integer',
            'peak_4' => 'integer',
            'peak_5' => 'integer',
            'peak_6' => 'integer',
            'peak_7' => 'integer',
            'peak_8' => 'integer',
            'peak_9' => 'integer',
            'peak_10' => 'integer',
            'additional_peaks' => 'array',
            'received_at' => 'date',
            'imported_at' => 'datetime',
            'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $stockPallet): void {
            if ($stockPallet->exists && $stockPallet->isDirty()) {
                $stockPallet->assertOutsideReceiptQuarantine();
            }
            if ($stockPallet->isDirty('shelf_life')) {
                $stockPallet->shelf_life_key = ShelfLife::key($stockPallet->shelf_life);
            }

            $itemClientId = $stockPallet->item?->client_id
                ?? Item::query()->whereKey($stockPallet->item_id)->value('client_id');

            if ($itemClientId === null) {
                throw ValidationException::withMessages([
                    'item_id' => 'El articulo seleccionado no existe.',
                ]);
            }

            if ($stockPallet->client_id !== null && (int) $stockPallet->client_id !== (int) $itemClientId) {
                throw ValidationException::withMessages([
                    'client_id' => 'El cliente de la partida debe coincidir con el cliente del articulo.',
                ]);
            }

            $stockPallet->client_id = (int) $itemClientId;

            if ($stockPallet->location_id !== null) {
                $stockPallet->unlocated_warehouse_id = null;
                $locationCode = $stockPallet->location?->code
                    ?? Location::query()->whereKey($stockPallet->location_id)->value('code');

                if ($locationCode !== null) {
                    $stockPallet->location_text = $locationCode;
                }
            }

            $stockPallet->pallet_code = filled($stockPallet->pallet_code)
                ? trim((string) $stockPallet->pallet_code)
                : null;
            $stockPallet->lot = LotNormalizer::normalize($stockPallet->lot);

            $stockPallet->status = in_array((string) $stockPallet->status, self::statuses(), true)
                ? $stockPallet->status
                : self::STATUS_AVAILABLE;
            $stockPallet->stock_category = in_array((string) $stockPallet->stock_category, self::stockCategories(), true)
                ? $stockPallet->stock_category
                : self::CATEGORY_IN_USE;

            $explicitPeaks = array_filter($stockPallet->peakPositions(), fn (int $units): bool => $units > 0);
            $declaredWarehousePallets = $stockPallet->warehouse_pallets;

            if ((int) $stockPallet->units_per_pallet > 0 && (int) $stockPallet->quantity_units >= 0) {
                if ($explicitPeaks !== []) {
                    $peakTotal = array_sum($explicitPeaks);
                    $remainingUnits = max(0, (int) $stockPallet->quantity_units - $peakTotal);

                    $stockPallet->full_pallets = intdiv($remainingUnits, (int) $stockPallet->units_per_pallet);
                    $stockPallet->peaks_count = count(array_filter($explicitPeaks, fn (int $value): bool => $value > 0));

                    $stockPallet->fill(PeakBreakdown::attributes($explicitPeaks));
                } else {
                    $breakdown = StockBatchCalculator::calculateBreakdown(
                        (int) $stockPallet->quantity_units,
                        (int) $stockPallet->units_per_pallet,
                    );

                    $stockPallet->full_pallets = $breakdown['full_pallets'];
                    $stockPallet->peaks_count = $breakdown['peaks_count'];

                    foreach (range(1, self::MAX_PEAK_COLUMNS) as $peakNumber) {
                        $stockPallet->{'peak_'.$peakNumber} = $breakdown['peak_'.$peakNumber] ?? 0;
                    }
                }
            } elseif (
                $explicitPeaks !== []
                || ($stockPallet->stock_import_id !== null && ((int) $stockPallet->full_pallets > 0 || (int) $stockPallet->quantity_units > 0))
            ) {
                $stockPallet->full_pallets = max(0, (int) $stockPallet->full_pallets);
                $stockPallet->peaks_count = count(array_filter($explicitPeaks, fn (int $value): bool => $value > 0));

                $stockPallet->fill(PeakBreakdown::attributes($explicitPeaks));
            } else {
                $stockPallet->full_pallets = 0;
                $stockPallet->peaks_count = 0;

                foreach (range(1, self::MAX_PEAK_COLUMNS) as $peakNumber) {
                    $stockPallet->{'peak_'.$peakNumber} = 0;
                }
            }

            if ($declaredWarehousePallets === null || $declaredWarehousePallets === '') {
                $stockPallet->warehouse_pallets = (int) $stockPallet->full_pallets + (int) $stockPallet->peaks_count;
            }

            if ($stockPallet->pallet_count_evidenced && ($stockPallet->evidencedPallets(allowPeaks: true) === null
                || (! $stockPallet->palletEvidenceProvided && $stockPallet->isDirty(['quantity_units', 'units_per_pallet', 'full_pallets', 'peaks_count', 'warehouse_pallets', 'additional_peaks',
                    ...array_map(fn (int $number): string => 'peak_'.$number, range(1, self::MAX_PEAK_COLUMNS))])))) {
                $stockPallet->pallet_count_evidenced = false;
            }
            $stockPallet->palletEvidenceProvided = false;

            if ($stockPallet->exists && $stockPallet->isDirty()) {
                app(LogisticUnits::class)->assertCovered($stockPallet);
                app(StockReservations::class)->assertCovered($stockPallet);
            }
        });

        static::deleting(function (self $batch): void {
            $batch->assertOutsideReceiptQuarantine();
            app(StockReservations::class)->assertDeletable([$batch->id]);
            if ($batch->logisticUnits()->inStock()->lockForUpdate()->first(['id']) !== null) {
                throw ValidationException::withMessages(['logistic_units' => 'La partida tiene matrículas en almacén.']);
            }
        });
    }

    public function setPalletCountEvidence(bool $evidenced): void
    {
        $this->palletEvidenceProvided = true;
        $this->pallet_count_evidenced = $evidenced;
    }

    public function evidencedPallets(bool $allowPeaks = false): ?int
    {
        $quantity = (int) $this->quantity_units;
        $perPallet = (int) $this->units_per_pallet;
        $full = (int) $this->full_pallets;

        if ($allowPeaks && $this->pallet_count_evidenced && (int) $this->peaks_count > 0) {
            $supports = (float) $this->warehouse_pallets;
            $peaks = $this->peakPositions();

            return $perPallet > 0 && count($peaks) === (int) $this->peaks_count
                && $quantity === $full * $perPallet + array_sum($peaks)
                && $supports === (float) (int) $supports && $supports > $full ? (int) $supports : null;
        }

        return $this->pallet_count_evidenced && $quantity >= 0 && $perPallet > 0
            && (int) $this->peaks_count === 0 && $quantity === $full * $perPallet
            && (float) $this->warehouse_pallets === (float) $full ? $full : null;
    }

    public function hasReceiptQuarantine(): bool
    {
        return str_starts_with((string) $this->getRawOriginal('blocked_reason'), ReceiptQuarantineCase::BATCH_MARKER);
    }

    public function assertOutsideReceiptQuarantine(string $field = 'stock'): void
    {
        if ($this->hasReceiptQuarantine()) {
            throw ValidationException::withMessages([
                $field => 'La partida está en cuarentena de entrada. Administración debe resolverla desde el albarán.',
            ]);
        }
    }

    public function getLotAttribute(mixed $value): string
    {
        return LotNormalizer::normalize($value);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function stockImport(): BelongsTo
    {
        return $this->belongsTo(StockImport::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function unlocatedWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'unlocated_warehouse_id');
    }

    public function scopeInWarehouse(Builder $query, int $warehouseId): Builder
    {
        return $query->where(fn (Builder $batches) => $batches
            ->whereHas('location', fn (Builder $location) => $location->where('warehouse_id', $warehouseId))
            ->orWhere(fn (Builder $unlocated) => $unlocated->whereNull('location_id')
                ->where('unlocated_warehouse_id', $warehouseId)));
    }

    public function stockWarehouseId(): ?int
    {
        return $this->location_id === null ? $this->unlocated_warehouse_id : $this->location?->warehouse_id;
    }

    public function scopeForGuidedPicking(Builder $query, int $warehouseId): Builder
    {
        return $query->where(fn (Builder $origin) => $origin
            ->where(fn (Builder $physical) => $physical
                ->whereHas('location', fn (Builder $location) => $location->where('warehouse_id', $warehouseId)->where('active', true))
                ->whereNotIn('location_id', DB::table('pilot_location_write_guards')->select('location_id')))
            ->orWhere(fn (Builder $pending) => $pending->pendingPlacement()
                ->where('unlocated_warehouse_id', $warehouseId)
                ->whereHas('unlocatedWarehouse', fn (Builder $warehouse) => $warehouse->where('active', true)
                    ->where(fn (Builder $owner) => $owner->whereNull('client_id')->orWhereColumn('warehouses.client_id', 'stock_pallets.client_id')))));
    }

    public function canSplitLooseUnits(): bool
    {
        return (int) $this->units_per_pallet === 0
            && (int) $this->full_pallets === 0
            && (int) $this->peaks_count === 0
            && $this->warehouse_pallets === '0.00'
            && $this->item?->effectiveMerchandiseManagementMode() !== MerchandiseManagementMode::Pallets;
    }

    public function fullLocationLabel(): ?string
    {
        $location = $this->relationLoaded('location') ? $this->getRelation('location') : null;
        $warehouse = $location?->relationLoaded('warehouse') ? $location->getRelation('warehouse') : null;
        $label = $warehouse?->client_id === null || (int) $warehouse->client_id === (int) $this->client_id
            ? $location?->fullDisplayLabel()
            : null;

        if ($label !== null && $label !== '') {
            return $label;
        }

        $locationText = trim((string) $this->location_text);

        return $this->unlocatedWarehouseLabel() ?? ($locationText !== '' ? $locationText : null);
    }

    public function unlocatedWarehouseLabel(): ?string
    {
        if (! $this->isPendingPlacement()) {
            return null;
        }
        $warehouse = $this->loadMissing('unlocatedWarehouse')->unlocatedWarehouse;

        return $warehouse
            && ($warehouse->client_id === null || (int) $warehouse->client_id === (int) $this->client_id)
                ? ($warehouse->name ?: $warehouse->code).' · SIN UBICAR' : null;
    }

    public function isPendingPlacement(): bool
    {
        return $this->location_id === null && $this->unlocated_warehouse_id !== null;
    }

    public function pickingLocationLabel(): ?string
    {
        if ($this->location !== null) {
            return $this->location->displayLabel();
        }

        $locationText = trim((string) $this->location_text);

        return $this->unlocatedWarehouseLabel() ?? ($locationText !== '' ? $locationText : null);
    }

    /** @return list<string> */
    public function serialNumbers(): array
    {
        return $this->serial_tracked
            ? DB::table('stock_serials')->where('stock_pallet_id', $this->id)->orderBy('id')->pluck('number')->all()
            : [];
    }

    public function hasReferencesPreventingPeakRemap(): bool
    {
        if ($this->reservations()->active()->exists()) {
            return true;
        }

        if ($this->peakPositions() === []) {
            return false;
        }

        return InventoryMovement::query()->where('stock_pallet_id', $this->id)->whereNotNull('peaks_delta')->exists()
            || MerchandiseRequestLine::query()->where('stock_pallet_id', $this->id)->whereNotNull('stock_peak_index')->exists()
            || GoodsDispatchLine::query()->where('stock_pallet_id', $this->id)->whereNotNull('stock_peak_index')->exists()
            || GoodsDispatchLineAllocation::query()->where('stock_pallet_id', $this->id)->whereJsonLength('selected_peaks', '>', 0)->exists();
    }

    public function logisticUnits(): HasMany
    {
        return $this->hasMany(LogisticUnit::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    /**
     * @return list<string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_AVAILABLE,
            self::STATUS_BLOCKED,
            self::STATUS_OBSOLETE,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            self::STATUS_AVAILABLE => 'Disponible',
            self::STATUS_BLOCKED => 'Bloqueado',
            self::STATUS_OBSOLETE => 'Obsoleto',
        ];
    }

    public static function statusLabelFor(?string $status): string
    {
        return self::statusOptions()[$status ?? ''] ?? 'Disponible';
    }

    /**
     * @return list<string>
     */
    public static function stockCategories(): array
    {
        return Item::stockCategories();
    }

    /**
     * @return array<string, string>
     */
    public static function stockCategoryOptions(): array
    {
        return Item::stockCategoryOptions();
    }

    public static function stockCategoryLabelFor(?string $stockCategory): string
    {
        return Item::stockCategoryLabelFor($stockCategory);
    }

    public function statusLabel(): string
    {
        return self::statusLabelFor($this->status);
    }

    public function stockCategoryLabel(): string
    {
        return self::stockCategoryLabelFor($this->stock_category);
    }

    public function scopeWithPhysicalStock(Builder $query): Builder
    {
        return $query
            ->where('active', true)
            ->where(function (Builder $query): void {
                $query
                    ->where('quantity_units', '>', 0)
                    ->orWhere('full_pallets', '>', 0)
                    ->orWhere('peaks_count', '>', 0)
                    ->orWhere('warehouse_pallets', '>', 0);
            });
    }

    public function scopeWithStockOrDeficit(Builder $query): Builder
    {
        return $query
            ->where('active', true)
            ->where(function (Builder $query): void {
                $query
                    ->where('quantity_units', '<>', 0)
                    ->orWhere('full_pallets', '>', 0)
                    ->orWhere('peaks_count', '>', 0)
                    ->orWhere('warehouse_pallets', '>', 0);
            });
    }

    public function scopeEligibleOrderStock(Builder $query, int $clientId): Builder
    {
        $warehouse = fn (Builder $query) => $query->where('active', true)
            ->where(fn (Builder $owners) => $owners->whereNull('client_id')->orWhere('client_id', $clientId));

        return $query->where('stock_pallets.client_id', $clientId)
            ->where(fn (Builder $query) => $query
                ->whereHas('location', fn (Builder $location) => $location->catalog()->where('active', true)
                    ->whereHas('warehouse', $warehouse))
                ->orWhere(fn (Builder $unlocated) => $unlocated->whereNull('location_id')
                    ->where(fn (Builder $site) => $site->whereNull('unlocated_warehouse_id')
                        ->orWhereHas('unlocatedWarehouse', $warehouse))))
            ->whereNotExists(fn ($pending) => $pending->selectRaw('1')->from('pilot_guided_moves')
                ->whereColumn('pilot_guided_moves.stock_pallet_id', 'stock_pallets.id')
                ->whereNotNull('waiting_location_id')->whereNull('inventory_movement_id'))
            ->where('active', true)->where('status', self::STATUS_AVAILABLE)
            ->where('stock_category', '!=', self::CATEGORY_MISC)
            ->where(fn (Builder $query) => $query->whereNull('blocked_reason')
                ->orWhere('blocked_reason', 'not like', ReceiptQuarantineCase::BATCH_MARKER.'%'));
    }

    public function scopeWithLocation(Builder $query): Builder
    {
        return $query->whereNotNull('location_id');
    }

    public function scopeWithoutLocation(Builder $query): Builder
    {
        return $query->whereNull('location_id');
    }

    public function scopePendingPlacement(Builder $query): Builder
    {
        return $query->withoutLocation()->whereNotNull('unlocated_warehouse_id');
    }

    public function scopeOfficial(Builder $query): Builder
    {
        return $query
            ->withPhysicalStock()
            ->whereIn('stock_category', [self::CATEGORY_IN_USE, self::CATEGORY_BLOCKED])
            ->whereHas('item', fn (Builder $itemQuery) => $itemQuery->whereRaw("SUBSTR(sku, 1, 1) <> '_'"));
    }
}
