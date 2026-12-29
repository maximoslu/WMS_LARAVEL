<?php

namespace App\Support\Stock;

use App\Enums\MerchandiseManagementMode;
use App\Models\Item;
use App\Models\StockPallet;
use App\Services\Search\SearchTerm;
use App\Services\Stock\StockAvailability;
use App\Support\WmsLineType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class StockVariantCatalog
{
    public function __construct(private readonly StockAvailability $availability) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, ?int $clientId = null, int $limit = 10, bool $activeOnly = true, bool $requireAvailableStock = false, bool $forOrder = false, bool $includeBoxes = false): array
    {
        $normalizedQuery = trim($query);
        $lotQuery = LotNormalizer::isNoLotAlias($normalizedQuery)
            ? LotNormalizer::NO_LOT
            : $normalizedQuery;

        if (mb_strlen($normalizedQuery) < 2) {
            return [];
        }

        $items = Item::query()
            ->with([
                'client',
                'stockPallets.location.warehouse',
                'stockPallets' => fn ($query) => $query
                    ->where('active', true)
                    ->where('status', StockPallet::STATUS_AVAILABLE)
                    ->whereNotIn('stock_category', [
                        StockPallet::CATEGORY_BLOCKED,
                        StockPallet::CATEGORY_OBSOLETE,
                        StockPallet::CATEGORY_MISC,
                    ])
                    ->orderByDesc('received_at')
                    ->orderBy('lot'),
            ])
            ->when($clientId !== null, fn (Builder $builder) => $builder->where('client_id', $clientId))
            ->when($activeOnly, fn (Builder $builder) => $builder->where('active', true))
            ->where(function (Builder $builder) use ($normalizedQuery, $lotQuery): void {
                $builder
                    ->where('sku', 'like', '%'.$normalizedQuery.'%')
                    ->orWhere('description', 'like', '%'.$normalizedQuery.'%')
                    ->orWhereHas('codes', fn (Builder $codes) => $codes->whereColumn('item_codes.client_id', 'items.client_id')->whereRaw("item_codes.value LIKE ? ESCAPE '!'", ['%'.SearchTerm::escapeLike($normalizedQuery).'%']))
                    ->orWhereHas('stockPallets', function (Builder $builder) use ($normalizedQuery, $lotQuery): void {
                        $builder
                            ->where('active', true)
                            ->where('status', StockPallet::STATUS_AVAILABLE)
                            ->whereNotIn('stock_category', [
                                StockPallet::CATEGORY_BLOCKED,
                                StockPallet::CATEGORY_OBSOLETE,
                                StockPallet::CATEGORY_MISC,
                            ])
                            ->where(function (Builder $builder) use ($normalizedQuery, $lotQuery): void {
                                $builder
                                    ->where('lot', 'like', '%'.$lotQuery.'%')
                                    ->orWhere('location_text', 'like', '%'.$normalizedQuery.'%')
                                    ->orWhere('pallet_code', 'like', '%'.$normalizedQuery.'%');
                            });
                    });
            })
            ->orderBy('sku')
            ->limit(max($limit, 15))
            ->get();

        $batches = $items->flatMap(fn (Item $item) => $item->stockPallets
            ->each(fn (StockPallet $batch) => $batch->setRelation('item', $item)));
        $balances = $this->availability->forBatches($batches);
        $variants = $items
            ->flatMap(fn (Item $item) => $this->variantsForItem($item, $balances, $requireAvailableStock, $forOrder, $includeBoxes))
            ->values()
            ->all();

        return array_slice($variants, 0, max($limit, 15));
    }

    /**
     * @param  iterable<mixed, mixed>  $submittedLines
     * @return array<int, array<string, mixed>>
     */
    public function hydrateSelections(iterable $submittedLines, ?int $clientId = null, bool $forOrder = false): array
    {
        $rows = collect($submittedLines)
            ->map(fn ($payload, $key) => is_array($payload)
                ? $payload
                : [
                    'item_id' => $key,
                    'line_type' => WmsLineType::PALLET,
                    'quantity' => $payload,
                ])
            ->filter(function (array $payload): bool {
                $quantity = is_numeric((string) ($payload['quantity'] ?? null))
                    ? (int) $payload['quantity']
                    : 0;

                return $quantity > 0;
            })
            ->values();

        if ($rows->isEmpty()) {
            return [];
        }

        $itemIds = $rows
            ->pluck('item_id')
            ->filter(fn ($itemId) => is_numeric((string) $itemId) && (int) $itemId > 0)
            ->map(fn ($itemId) => (int) $itemId)
            ->unique()
            ->values()
            ->all();

        $stockPalletIds = $rows
            ->pluck('stock_pallet_id')
            ->filter(fn ($stockPalletId) => is_numeric((string) $stockPalletId) && (int) $stockPalletId > 0)
            ->map(fn ($stockPalletId) => (int) $stockPalletId)
            ->unique()
            ->values()
            ->all();

        $items = Item::query()
            ->with('client')
            ->when($clientId !== null, fn (Builder $builder) => $builder->where('client_id', $clientId))
            ->whereIn('id', $itemIds)
            ->get()
            ->keyBy('id');

        $stockPallets = StockPallet::query()
            ->with(['item', 'location.warehouse'])
            ->when($clientId !== null, fn (Builder $builder) => $builder->where('client_id', $clientId))
            ->whereIn('id', $stockPalletIds)
            ->get()
            ->keyBy('id');

        $balances = $this->availability->forBatches($stockPallets);

        return $rows
            ->map(function (array $payload) use ($items, $stockPallets, $balances, $forOrder): ?array {
                $itemId = (int) ($payload['item_id'] ?? 0);
                $item = $items->get($itemId);

                if (! $item instanceof Item) {
                    return null;
                }

                $lineType = in_array($payload['line_type'] ?? null, WmsLineType::values(), true)
                    ? (string) $payload['line_type']
                    : WmsLineType::PALLET;
                $stockPalletId = is_numeric((string) ($payload['stock_pallet_id'] ?? null))
                    ? (int) $payload['stock_pallet_id']
                    : null;
                $stockPeakIndex = is_numeric((string) ($payload['stock_peak_index'] ?? null))
                    ? (int) $payload['stock_peak_index']
                    : null;
                $quantity = (int) ($payload['quantity'] ?? 0);
                $stockPallet = $stockPalletId !== null ? $stockPallets->get($stockPalletId) : null;

                if ($stockPallet !== null && (int) $stockPallet->item_id !== (int) $item->id) {
                    return null;
                }
                $balance = $balances->get($stockPalletId);
                $boxName = $payload['box_name'] ?? null;
                $box = is_string($boxName) ? ($item->boxPresentations()[$boxName] ?? null) : null;

                $variant = match (true) {
                    ($payload['line_type'] ?? null) === 'box' => $box !== null && $stockPallet !== null
                        ? $this->buildBoxVariant($item, $stockPallet, $balance, $box)
                        : null,
                    $lineType === WmsLineType::UNIT => $this->buildUnitVariant($item, $stockPallet, $balance, $forOrder && $stockPalletId === null && $item->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Units),
                    $lineType === WmsLineType::PEAK && $stockPallet instanceof StockPallet && $stockPeakIndex !== null => $this->buildPeakVariant($item, $stockPallet, $stockPeakIndex, max(0, (int) ($stockPallet->{'peak_'.$stockPeakIndex} ?? 0)), $balance),
                    $lineType === WmsLineType::PALLET && $stockPallet instanceof StockPallet => $this->buildPalletVariant($item, $stockPallet, $balance),
                    default => $this->buildFallbackVariant($item),
                };

                if ($variant === null) {
                    return null;
                }

                $variant['selected_quantity'] = $quantity;
                if ($variant['line_type'] === 'box' && isset($payload['box_factor'])) {
                    $variant['box_factor'] = (int) $payload['box_factor'];
                }
                $variant['destination_location'] = trim((string) ($payload['destination_location'] ?? '')) !== ''
                    ? trim((string) $payload['destination_location'])
                    : null;
                $variant['required_units'] = is_numeric((string) ($payload['required_units'] ?? null))
                    ? (int) $payload['required_units']
                    : null;
                $variant['fill_truck'] = filter_var($payload['fill_truck'] ?? false, FILTER_VALIDATE_BOOL);

                return $variant;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function variantsForItem(Item $item, Collection $balances, bool $requireAvailableStock, bool $forOrder, bool $includeBoxes): array
    {
        $variants = collect();
        $mode = $item->effectiveMerchandiseManagementMode();
        $allowDeficit = $mode !== MerchandiseManagementMode::Pallets && $item->client->allowsUnitStockDeficit();
        if ($forOrder && $mode === MerchandiseManagementMode::Units) {
            $available = $item->stockPallets->sum(fn (StockPallet $batch) => $balances[$batch->id]['available']);

            if ($requireAvailableStock && ! $allowDeficit && $available <= 0) {
                return [];
            }

            $variants->push($this->buildUnitVariant($item, balance: ['available' => $available], orderDemand: true));
            if ($includeBoxes) {
                foreach ($item->stockPallets as $batch) {
                    $variants->push(...$this->boxVariants($item, $batch, $balances[$batch->id]));
                }
            }

            return $variants->all();
        }

        $availableBatches = $item->stockPallets->filter(fn (StockPallet $stockPallet) => ($this->batchHasAvailableVariants($stockPallet)
            || ($mode !== MerchandiseManagementMode::Pallets && (int) $stockPallet->quantity_units > 0))
            && (! $requireAvailableStock || $balances[$stockPallet->id]['available'] > 0));

        if ($availableBatches->isEmpty()) {
            return $requireAvailableStock && ! $allowDeficit ? [] : [
                $mode === MerchandiseManagementMode::Pallets ? $this->buildFallbackVariant($item) : $this->buildUnitVariant($item),
            ];
        }

        foreach ($availableBatches as $stockPallet) {
            $balance = $balances[$stockPallet->id];
            if ($mode !== MerchandiseManagementMode::Pallets && $balance['available'] > 0) {
                $variants->push($this->buildUnitVariant($item, $stockPallet, $balance));
                if ($includeBoxes) {
                    $variants->push(...$this->boxVariants($item, $stockPallet, $balance));
                }
            }

            if ($mode === MerchandiseManagementMode::Units) {
                continue;
            }

            if ((int) $stockPallet->full_pallets > 0) {
                $variants->push($this->buildPalletVariant($item, $stockPallet, $balance));
            }

            foreach (range(1, StockPallet::MAX_PEAK_COLUMNS) as $peakIndex) {
                $peakUnits = max(0, (int) ($stockPallet->{'peak_'.$peakIndex} ?? 0));

                if ($peakUnits <= 0) {
                    continue;
                }

                $variants->push($this->buildPeakVariant($item, $stockPallet, $peakIndex, $peakUnits, $balance));
            }
        }

        return $variants->filter()->values()->all();
    }

    private function batchHasAvailableVariants(StockPallet $stockPallet): bool
    {
        if ((int) $stockPallet->full_pallets > 0) {
            return true;
        }

        foreach (range(1, StockPallet::MAX_PEAK_COLUMNS) as $peakIndex) {
            if ((int) ($stockPallet->{'peak_'.$peakIndex} ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFallbackVariant(Item $item): array
    {
        return [
            'variant_key' => $this->variantKey(WmsLineType::PALLET, $item->id),
            'id' => $this->variantKey(WmsLineType::PALLET, $item->id),
            'item_id' => $item->id,
            'client_id' => $item->client_id,
            'client_name' => $item->client?->name,
            'line_type' => WmsLineType::PALLET,
            'line_type_label' => WmsLineType::label(WmsLineType::PALLET),
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => LotNormalizer::NO_LOT,
            'location_text' => null,
            'location_label' => null,
            'stock_pallet_id' => null,
            'stock_peak_index' => null,
            'units_per_pallet' => (int) $item->units_per_pallet,
            'units_per_peak' => null,
            'available_pallets' => null,
            'available_peaks' => 0,
            'quantity_min' => 1,
            'quantity_max' => null,
            'meta' => trim(number_format((int) $item->units_per_pallet, 0, ',', '.').' uds/pallet · Sin desglose de stock'),
            'label' => $item->sku.' · '.$item->description,
            'search_value' => $item->sku,
            'summary' => 'Pallet genérico',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPalletVariant(Item $item, StockPallet $stockPallet, array $balance): array
    {
        $availablePallets = max(0, (int) $stockPallet->full_pallets);
        $availablePeaks = $this->countAvailablePeaks($stockPallet);
        $unitsPerPallet = max(0, (int) $stockPallet->units_per_pallet);
        $location = filled($stockPallet->location_text) ? trim((string) $stockPallet->location_text) : null;
        $locationLabel = $stockPallet->fullLocationLabel();
        $lot = LotNormalizer::normalize($stockPallet->lot);

        return [
            'variant_key' => $this->variantKey(WmsLineType::PALLET, $item->id, $stockPallet->id),
            'id' => $this->variantKey(WmsLineType::PALLET, $item->id, $stockPallet->id),
            'item_id' => $item->id,
            'client_id' => $item->client_id,
            'client_name' => $item->client?->name,
            'line_type' => WmsLineType::PALLET,
            'line_type_label' => WmsLineType::label(WmsLineType::PALLET),
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => $lot,
            'location_text' => $location,
            'location_label' => $locationLabel,
            'stock_pallet_id' => $stockPallet->id,
            'serial_tracked' => (bool) $stockPallet->serial_tracked,
            'stock_peak_index' => null,
            'units_per_pallet' => $unitsPerPallet,
            'units_per_peak' => null,
            'available_pallets' => $availablePallets,
            'available_units' => $balance['available'],
            'reserved_units' => $balance['reserved'],
            'available_peaks' => $availablePeaks,
            'quantity_min' => 1,
            'quantity_max' => $availablePallets > 0 ? $availablePallets : null,
            'meta' => $this->metaString([
                'Lote '.$lot,
                $unitsPerPallet > 0
                    ? number_format($unitsPerPallet, 0, ',', '.').' uds/pallet reales'
                    : 'Sin uds/pallet reales registradas',
                $availablePallets > 0 ? number_format($availablePallets, 0, ',', '.').' palés físicos' : null,
                $availablePeaks > 0 ? number_format($availablePeaks, 0, ',', '.').' picos' : null,
                number_format($balance['available'], 0, ',', '.').' uds disponibles',
                $locationLabel,
            ]),
            'label' => $item->sku.' · '.$item->description,
            'search_value' => $item->sku,
            'summary' => 'Pallet completo · lote '.$lot,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildPeakVariant(Item $item, StockPallet $stockPallet, int $peakIndex, int $peakUnits, array $balance): ?array
    {
        if ($peakUnits <= 0) {
            return null;
        }

        $availablePallets = max(0, (int) $stockPallet->full_pallets);
        $availablePeaks = $this->countAvailablePeaks($stockPallet);
        $location = filled($stockPallet->location_text) ? trim((string) $stockPallet->location_text) : null;
        $locationLabel = $stockPallet->fullLocationLabel();
        $lot = LotNormalizer::normalize($stockPallet->lot);

        return [
            'variant_key' => $this->variantKey(WmsLineType::PEAK, $item->id, $stockPallet->id, $peakIndex),
            'id' => $this->variantKey(WmsLineType::PEAK, $item->id, $stockPallet->id, $peakIndex),
            'item_id' => $item->id,
            'client_id' => $item->client_id,
            'client_name' => $item->client?->name,
            'line_type' => WmsLineType::PEAK,
            'line_type_label' => WmsLineType::label(WmsLineType::PEAK),
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => $lot,
            'location_text' => $location,
            'location_label' => $locationLabel,
            'stock_pallet_id' => $stockPallet->id,
            'serial_tracked' => (bool) $stockPallet->serial_tracked,
            'stock_peak_index' => $peakIndex,
            'units_per_pallet' => max(0, (int) $stockPallet->units_per_pallet),
            'units_per_peak' => $peakUnits,
            'available_pallets' => $availablePallets,
            'available_units' => $balance['available'],
            'reserved_units' => $balance['reserved'],
            'available_peaks' => $availablePeaks,
            'quantity_min' => 1,
            'quantity_max' => 1,
            'meta' => $this->metaString([
                'Lote '.$lot,
                'Pico '.$peakIndex.' · '.number_format($peakUnits, 0, ',', '.').' uds',
                $availablePallets > 0 ? number_format($availablePallets, 0, ',', '.').' palés físicos' : null,
                $availablePeaks > 0 ? number_format($availablePeaks, 0, ',', '.').' picos' : null,
                number_format($balance['available'], 0, ',', '.').' uds disponibles',
                $locationLabel,
            ]),
            'label' => $item->sku.' · '.$item->description,
            'search_value' => $item->sku,
            'summary' => 'Pico '.$peakIndex.' · '.number_format($peakUnits, 0, ',', '.').' uds',
        ];
    }

    private function buildUnitVariant(Item $item, ?StockPallet $batch = null, ?array $balance = null, bool $orderDemand = false): array
    {
        $key = implode(':', [WmsLineType::UNIT, $item->id, $batch?->id ?? 'catalog']);
        $available = $balance['available'] ?? null;
        $allowDeficit = $item->client->allowsUnitStockDeficit();
        $lot = $batch?->lot ?? LotNormalizer::NO_LOT;
        $location = $batch?->location_text;
        $locationLabel = $batch?->fullLocationLabel();

        return array_replace($this->buildFallbackVariant($item), [
            'variant_key' => $key,
            'id' => $key,
            'line_type' => WmsLineType::UNIT,
            'order_demand' => $orderDemand,
            'line_type_label' => WmsLineType::label(WmsLineType::UNIT),
            'stock_pallet_id' => $batch?->id,
            'lot' => $orderDemand ? null : $lot,
            'location_text' => $location,
            'location_label' => $locationLabel,
            'serial_tracked' => (bool) $batch?->serial_tracked,
            'units_per_pallet' => 0,
            'available_units' => $available,
            'reserved_units' => $balance['reserved'] ?? null,
            'quantity_max' => $allowDeficit ? null : $available,
            'summary' => $orderDemand ? 'Unidades por referencia' : 'Unidades · lote '.$lot,
            'allows_stock_deficit' => $allowDeficit,
            'meta' => $this->metaString([
                $available === null ? null : number_format($available, 0, ',', '.').' uds disponibles',
                $locationLabel,
                $allowDeficit ? 'Déficit permitido y pendiente de regularización' : null,
            ]),
        ]);
    }

    private function boxVariants(Item $item, StockPallet $batch, array $balance): array
    {
        return collect($item->boxPresentations())
            ->filter(fn (array $box): bool => $box['units_per_box'] <= $balance['available'])
            ->map(fn (array $box): array => $this->buildBoxVariant($item, $batch, $balance, $box))
            ->values()->all();
    }

    /** @param array{name: string, units_per_box: int} $box */
    private function buildBoxVariant(Item $item, StockPallet $batch, array $balance, array $box): array
    {
        $key = 'box:'.$item->id.':'.$batch->id.':'.hash('sha256', $box['name']);

        return array_replace($this->buildUnitVariant($item, $batch, $balance), [
            'variant_key' => $key,
            'id' => $key,
            'line_type' => 'box',
            'line_type_label' => 'Caja',
            'box_name' => $box['name'],
            'box_factor' => $box['units_per_box'],
            'units_per_box' => $box['units_per_box'],
            'quantity_max' => intdiv(max(0, $balance['available']), $box['units_per_box']),
            'allows_stock_deficit' => false,
        ]);
    }

    private function countAvailablePeaks(StockPallet $stockPallet): int
    {
        $count = 0;

        foreach (range(1, StockPallet::MAX_PEAK_COLUMNS) as $peakIndex) {
            if ((int) ($stockPallet->{'peak_'.$peakIndex} ?? 0) > 0) {
                $count++;
            }
        }

        return $count;
    }

    private function variantKey(string $lineType, int $itemId, ?int $stockPalletId = null, ?int $stockPeakIndex = null): string
    {
        return match ($lineType) {
            WmsLineType::PEAK => implode(':', [WmsLineType::PEAK, $itemId, $stockPalletId, $stockPeakIndex]),
            default => $stockPalletId !== null
                ? implode(':', [WmsLineType::PALLET, $itemId, $stockPalletId])
                : implode(':', ['catalog', $itemId]),
        };
    }

    /**
     * @param  array<int, string|null>  $parts
     */
    private function metaString(array $parts): string
    {
        return collect($parts)
            ->filter()
            ->implode(' · ');
    }
}
