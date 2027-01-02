<?php

namespace App\Services\MerchandiseRequests;

use App\Enums\MerchandiseManagementMode;
use App\Enums\StockRotationPolicy;
use App\Models\Client;
use App\Models\Item;
use App\Models\StockPallet;
use App\Services\Search\SearchTerm;
use App\Services\Stock\StockRotationInventory;
use App\Support\OrderPeakBreakdown;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockLinePayloadResolver;
use App\Support\Stock\StockVariantCatalog;
use App\Support\WmsLineType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OrderStockSelection
{
    public function __construct(
        private readonly StockRotationInventory $inventory,
        private readonly StockLinePayloadResolver $resolver,
        private readonly StockVariantCatalog $variants,
    ) {}

    public function search(int $clientId, string $term): array
    {
        $matches = SearchTerm::rank($this->items($clientId)->select('items.sku'), $term, ['items.sku', 'items.description'], 'codes')
            ->reorder()->toBase();
        $skus = DB::query()->fromSub($matches, 'matches')->selectRaw('sku, MIN(match_rank) AS match_rank')
            ->groupBy('sku')->orderBy('match_rank')->orderBy('sku')->limit(15);
        $ids = $this->items($clientId)->joinSub($skus, 'matching_skus', 'matching_skus.sku', '=', 'items.sku')
            ->selectRaw("COALESCE(MIN(CASE WHEN items.lot_key = '' THEN items.id END), MIN(items.id)) AS catalog_id")
            ->groupBy('matching_skus.sku', 'matching_skus.match_rank')
            ->orderBy('matching_skus.match_rank')->orderBy('matching_skus.sku')->toBase()->pluck('catalog_id');
        $items = $this->items($clientId)->whereIn('id', $ids)->get()->keyBy('id');

        return $ids->filter(fn ($id): bool => $items->has($id))->map(fn ($id) => $this->reference($items[$id]))->values()->all();
    }

    public function detail(int $clientId, int $itemId, bool $isClient): array
    {
        $selected = $this->items($clientId)->findOrFail($itemId);
        $aliases = $this->aliases($clientId, collect([$selected->sku]));
        $item = $aliases->first() ?? abort(404);
        $stock = $this->stock($clientId, $aliases->pluck('id'), display: true);
        $batches = collect($stock)->filter(fn (array $candidate): bool => $candidate['units'] > 0)
            ->map(function (array $candidate) use ($item, $isClient): array {
                $batch = $candidate['batch'];
                $receipt = $batch->goodsReceipt;

                $batchItem = $batch->item;
                $mode = $batchItem->effectiveMerchandiseManagementMode();

                return [
                    'id' => $batch->id,
                    'item_id' => $batchItem->id,
                    'allows_units' => $mode !== MerchandiseManagementMode::Pallets,
                    'allows_pallets' => $mode !== MerchandiseManagementMode::Units,
                    'boxes' => array_values($batchItem->boxPresentations()),
                    'lot' => $batch->lot,
                    'received_on' => $batch->received_at?->format('d/m/Y'),
                    'registered_at' => ($receipt?->stock_applied_at ?? $receipt?->confirmed_at ?? $batch->imported_at)
                        ?->timezone(config('app.business_timezone', 'Europe/Madrid'))->format('d/m/Y H:i'),
                    'units' => $candidate['units'],
                    'pallets' => $candidate['pallets'],
                    'peaks' => (object) $candidate['peaks'],
                    'units_per_pallet' => $batch->units_per_pallet,
                    ...(! $isClient || $item->client->show_storage_occupancy_to_client ? [
                        'location_label' => $batch->fullLocationLabel() ?? $batch->unlocatedWarehouseLabel(),
                    ] : []),
                    ...(! $isClient ? [
                        'receipt' => $receipt?->receipt_number ?? ($batch->stock_import_id ? 'Importación #'.$batch->stock_import_id : null),
                    ] : []),
                ];
            })->values();

        return [
            ...$this->reference($item),
            'allows_units' => $aliases->contains(fn (Item $alias): bool => $alias->effectiveMerchandiseManagementMode() !== MerchandiseManagementMode::Pallets),
            'allows_pallets' => $aliases->contains(fn (Item $alias): bool => $alias->effectiveMerchandiseManagementMode() !== MerchandiseManagementMode::Units),
            'allows_deficit' => $item->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Units
                && $item->client->allowsUnitStockDeficit(),
            'rotation' => ($item->client->stock_rotation_policy ?? StockRotationPolicy::Fifo)->label(),
            'boxes' => $batches->flatMap(fn (array $batch) => $batch['boxes'])
                ->unique(fn (array $box): string => $box['units_per_box'].':'.$box['name'])
                ->values()->all(),
            'available_units' => $batches->sum('units'),
            'lots' => $batches->groupBy('lot')->map(fn (Collection $rows): array => [
                'lot' => $rows[0]['lot'],
                'units' => $rows->sum('units'),
            ])->values()->all(),
            'batches' => $batches->all(),
        ];
    }

    public function resolve(int $clientId, array $rows, bool $allowRequiredUnits, array $excludedPeaks = []): array
    {
        $rows = collect($rows)->filter(fn (array $row): bool => is_numeric($row['quantity'] ?? null) && (int) $row['quantity'] > 0);
        if ($rows->isEmpty()) {
            return ['lines' => [], 'errors' => []];
        }

        $ids = $rows->pluck('item_id')->filter(fn ($id): bool => is_numeric($id))->unique();
        $selected = $this->items($clientId)->whereIn('id', $ids)->get()->keyBy('id');
        $items = $this->aliases($clientId, $selected->pluck('sku')->unique())->keyBy('id');
        $aliasesBySku = $items->groupBy(fn (Item $item): string => $this->skuKey($item), preserveKeys: true);
        $stock = $this->stock($clientId, $items->keys());
        foreach ($excludedPeaks as $batchId => $positions) {
            foreach ($positions as $position) {
                unset($stock[$batchId]['peaks'][$position]);
            }
        }
        $policy = $items->first()?->client->stock_rotation_policy ?? StockRotationPolicy::Fifo;
        $ordered = collect($stock)->groupBy(fn (array $candidate): string => $this->skuKey($candidate['batch']->item), preserveKeys: true)
            ->map(fn (Collection $batches) => $batches->sortBy(fn (array $entry) => $policy->priority($entry['batch']))->keys()->all());
        $parts = [];
        $errors = [];

        // Place explicit requests first so automatic selections cannot take their stock.
        foreach ($rows->sortBy(fn (array $row): array => [
            blank($row['stock_pallet_id'] ?? null),
            blank($row['stock_peak_index'] ?? null),
            blank($row['stock_lot'] ?? null),
        ]) as $key => $row) {
            $item = $selected->get(is_numeric($row['item_id'] ?? null) ? (int) $row['item_id'] : 0);
            $aliases = $item === null ? null : $aliasesBySku->get($this->skuKey($item));
            if ($item === null || $aliases === null) {
                $errors["lines.$key.item_id"] = 'Selecciona una referencia válida para este cliente.';

                continue;
            }

            $row['required_units'] = $allowRequiredUnits ? ($row['required_units'] ?? null) : null;
            $lot = is_string($row['stock_lot'] ?? null) && $row['stock_lot'] !== ''
                ? LotNormalizer::normalize($row['stock_lot'])
                : null;
            $pinned = filled($row['stock_pallet_id'] ?? null) ? (int) $row['stock_pallet_id'] : null;
            $candidates = $pinned !== null ? [$pinned] : $ordered->get($this->skuKey($item), []);
            $requested = (int) $row['quantity'];
            $type = $row['line_type'] ?? WmsLineType::PALLET;
            $unitDemand = $type === WmsLineType::UNIT && $lot === null && $pinned === null
                && $item->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Units;
            $boxName = is_string($row['box_name'] ?? null) ? $row['box_name'] : '';
            $boxFactor = $type === 'box'
                ? (int) ($row['box_factor'] ?? $item->boxPresentations()[$boxName]['units_per_box'] ?? 0)
                : 1;
            $boxItems = $type === 'box' ? $aliases->filter(fn (Item $alias): bool => $boxFactor > 0
                && ($alias->boxPresentations()[$boxName]['units_per_box'] ?? null) === $boxFactor) : $aliases;
            if ($type === 'box' && ($boxItems->isEmpty()
                || ($pinned !== null && isset($stock[$pinned]) && $aliases->has($stock[$pinned]['batch']->item_id)
                    && ! $boxItems->has($stock[$pinned]['batch']->item_id)))) {
                $errors["lines.$key.box_name"] = 'Selecciona un embalaje de caja definido en la ficha del artículo.';

                continue;
            }

            $remaining = $requested;
            $selection = [];
            foreach ($candidates as $batchId) {
                $available = $stock[$batchId] ?? null;
                if ($available === null || ! $boxItems->has($available['batch']->item_id)
                    || ($lot !== null && $available['batch']->lot !== $lot)) {
                    continue;
                }

                $mode = $available['batch']->item->effectiveMerchandiseManagementMode();
                if ((in_array($type, [WmsLineType::UNIT, 'box'], true) && $mode === MerchandiseManagementMode::Pallets)
                    || (! in_array($type, [WmsLineType::UNIT, 'box'], true) && $mode === MerchandiseManagementMode::Units
                        && (int) $available['batch']->item_id !== (int) $item->id)) {
                    continue;
                }

                $part = $this->take($available, $row, $type, $remaining, $boxFactor);
                $selection = array_merge($selection, $part);
                $remaining -= array_sum(array_column($part, 'quantity'));
                $stock[$batchId] = $available;
                if ($remaining === 0) {
                    break;
                }
            }

            if ($remaining > 0 && ! ($unitDemand && $item->client->allowsUnitStockDeficit())) {
                $field = $candidates === [] || ($pinned !== null && $selection === []) ? 'stock_pallet_id' : 'quantity';
                $errors["lines.$key.$field"] = 'La cantidad solicitada supera la disponibilidad del lote o la partida elegida.';

                continue;
            }

            if ($unitDemand && $aliases->count() === 1) {
                // A single catalog item can still be planned and confirmed as generic unit demand.
                $parts[$key] = [$row];

                continue;
            }

            if ($remaining > 0) {
                $selection[] = ['item_id' => $item->id, 'batch_id' => null, 'peak' => null, 'quantity' => $remaining, 'units' => $remaining];
            }

            $needed = (int) $row['required_units'];
            if ($needed > 0 && $needed < count($selection)) {
                $errors["lines.$key.required_units"] = 'Indica la necesidad de cada partida por separado.';

                continue;
            }

            $parts[$key] = [];
            foreach ($selection as $index => $part) {
                $target = $needed > 0
                    ? min($needed - (count($selection) - $index - 1), $part['units'])
                    : null;
                if ($target !== null && $index === count($selection) - 1) {
                    $target = $needed;
                }
                $needed -= $target ?? 0;
                $parts[$key][] = array_replace($row, [
                    'item_id' => $part['item_id'],
                    'stock_pallet_id' => $part['batch_id'],
                    'stock_peak_index' => $part['peak'],
                    'quantity' => $part['quantity'],
                    'required_units' => $target,
                ]);
            }
        }

        if ($errors !== []) {
            return ['lines' => [], 'errors' => $errors];
        }

        $payloads = [];
        $owners = [];
        foreach ($rows->keys() as $key) {
            foreach ($parts[$key] ?? [] as $part) {
                $payloads[] = $part;
                $owners[] = $key;
            }
        }

        $resolved = $this->resolver->resolve($clientId, $payloads, true, true, forOrder: true, includeBoxes: true);
        if ($resolved['errors'] !== []) {
            foreach ($resolved['errors'] as $field => $message) {
                [, $index, $attribute] = explode('.', $field, 3);
                $errors["lines.{$owners[$index]}.$attribute"] = $message;
            }

            return ['lines' => [], 'errors' => $errors];
        }

        foreach ($resolved['lines'] as $index => &$line) {
            $line['destination_location'] = $payloads[$index]['destination_location'] ?? null;
            $line['required_units'] = $payloads[$index]['required_units'] ?? null;
            $line['fill_truck'] = (bool) ($payloads[$index]['fill_truck'] ?? false);
        }
        unset($line);
        $resolved['lines'] = OrderPeakBreakdown::withOrigins($resolved['lines'], $clientId);

        return $resolved;
    }

    public function hydrate(iterable $rows, Client $client, bool $isClient): array
    {
        $rows = collect($rows);
        $pinnedPeaks = $rows->filter(fn ($row): bool => is_array($row)
            && ($row['line_type'] ?? null) === WmsLineType::PEAK && is_numeric($row['stock_pallet_id'] ?? null));
        $selected = $this->variants->hydrateSelections($rows->except($pinnedPeaks->keys()), $client->id, forOrder: true);
        $items = $this->items($client->id)
            ->whereIn('id', $rows->filter(fn ($row): bool => is_array($row))->pluck('item_id')->filter(fn ($id) => is_numeric($id)))
            ->get()->keyBy('id');
        $batches = StockPallet::query()->where('client_id', $client->id)
            ->whereKey($pinnedPeaks->pluck('stock_pallet_id')->unique()->all())->with(['item', 'location.warehouse', 'unlocatedWarehouse'])
            ->get()->keyBy('id');
        foreach ($pinnedPeaks as $row) {
            $item = is_numeric($row['item_id'] ?? null) ? $items->get((int) $row['item_id']) : null;
            $batch = $batches->get($row['stock_pallet_id']);
            if ($item === null || (int) ($row['quantity'] ?? 0) < 1 || ($batch !== null && $this->skuKey($batch->item) !== $this->skuKey($item))) {
                continue;
            }

            $slot = filled($row['stock_peak_index'] ?? null) ? (int) $row['stock_peak_index'] : null;
            $selected[] = [
                ...$this->reference($item),
                'line_type' => WmsLineType::PEAK,
                'stock_lot' => $row['stock_lot'] ?? null,
                'lot' => $row['lot'] ?? $batch?->lot,
                'stock_pallet_id' => (int) $row['stock_pallet_id'],
                'stock_peak_index' => $slot,
                'units_per_peak' => $row['units_per_peak'] ?? ($slot === null ? null : $batch?->peakQuantity($slot)),
                'location_label' => $batch?->fullLocationLabel() ?? $batch?->unlocatedWarehouseLabel(),
                'quantity_max' => $slot === null ? null : 1,
                'selected_quantity' => (int) $row['quantity'],
                'required_units' => $row['required_units'] ?? null,
                'destination_location' => $row['destination_location'] ?? null,
                'fill_truck' => filter_var($row['fill_truck'] ?? false, FILTER_VALIDATE_BOOL),
            ];
        }

        $automatic = [];
        foreach ($rows as $row) {
            if (! is_array($row) || filled($row['stock_pallet_id'] ?? null) || ! is_numeric($row['item_id'] ?? null)
                || ! is_numeric($row['quantity'] ?? null) || (int) $row['quantity'] < 1) {
                continue;
            }
            $item = $items->get((int) $row['item_id']);
            if ($item === null) {
                continue;
            }

            $type = (string) ($row['line_type'] ?? WmsLineType::PALLET);
            $lot = is_string($row['stock_lot'] ?? null) && $row['stock_lot'] !== '' ? $row['stock_lot'] : null;
            $automatic[] = [
                ...$this->reference($item),
                'line_type' => $type,
                'stock_lot' => $lot,
                'lot' => $lot,
                'order_demand' => true,
                'box_name' => is_string($row['box_name'] ?? null) ? $row['box_name'] : null,
                'box_factor' => is_numeric($row['box_factor'] ?? null) ? (int) $row['box_factor'] : null,
                'units_per_box' => is_numeric($row['box_factor'] ?? null) ? (int) $row['box_factor'] : null,
                'selected_quantity' => (int) $row['quantity'],
                'required_units' => is_numeric($row['required_units'] ?? null) ? (int) $row['required_units'] : null,
                'destination_location' => is_string($row['destination_location'] ?? null) ? $row['destination_location'] : null,
                'fill_truck' => filter_var($row['fill_truck'] ?? false, FILTER_VALIDATE_BOOL),
            ];
        }

        $selected = array_filter($selected, fn (array $line) => $line['stock_pallet_id'] !== null
            || ! collect($automatic)->contains('item_id', $line['item_id']));

        return array_map(fn (array $line) => $this->visibleVariant($line, $client, $isClient), [...$selected, ...$automatic]);
    }

    public function visibleVariant(array $line, Client $client, bool $isClient): array
    {
        if ($isClient && ! $client->show_storage_occupancy_to_client) {
            unset($line['location_text'], $line['location_label'], $line['meta']);
        }

        return $line;
    }

    private function items(int $clientId): Builder
    {
        return Item::query()->where('client_id', $clientId)->where('active', true)
            ->whereNotIn('status', [Item::STATUS_BLOCKED, Item::STATUS_OBSOLETE])
            ->whereNotIn('stock_category', [Item::CATEGORY_BLOCKED, Item::CATEGORY_OBSOLETE])
            ->with('client');
    }

    private function aliases(int $clientId, Collection $skus): Collection
    {
        return $this->items($clientId)->whereIn('sku', $skus)
            ->orderByRaw("CASE WHEN lot_key = '' THEN 0 ELSE 1 END")->orderBy('id')->get();
    }

    private function skuKey(Item $item): string
    {
        return mb_strtoupper($item->sku);
    }

    private function reference(Item $item): array
    {
        return [
            'id' => $item->id,
            'item_id' => $item->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'units_per_pallet' => (int) $item->units_per_pallet,
            'label' => $item->sku.' · '.$item->description,
        ];
    }

    private function stock(int $clientId, Collection $itemIds, bool $display = false): array
    {
        if ($itemIds->isEmpty()) {
            return [];
        }

        $batches = StockPallet::query()->eligibleOrderStock($clientId)->whereIn('item_id', $itemIds)
            ->with('item.client')
            ->when($display, fn (Builder $query) => $query->with(['location.warehouse', 'unlocatedWarehouse', 'goodsReceipt']))
            ->orderByRaw('CASE WHEN received_at IS NULL THEN 1 ELSE 0 END')->orderBy('received_at')->orderBy('id')->get();

        $stock = [];
        foreach ($this->inventory->snapshot($batches, null) as $id => $entry) {
            $capacity = $this->inventory->capacity($entry, null);
            if ($entry['batch']->serial_tracked) {
                $capacity['units'] = min($capacity['units'], count($capacity['serials']));
            }
            $size = max(1, (int) $entry['batch']->units_per_pallet);
            $stock[$id] = [
                'batch' => $entry['batch'],
                'units' => $capacity['units'],
                'pallets' => min($capacity['pallets'], intdiv($capacity['units'], $size)),
                'peaks' => array_filter($capacity['peaks'], fn (int $units): bool => $units <= $capacity['units']),
            ];
        }

        return $stock;
    }

    private function take(array &$stock, array $row, string $type, int $remaining, int $boxFactor): array
    {
        $batch = $stock['batch'];
        if ($type === WmsLineType::PEAK) {
            $slot = filled($row['stock_peak_index'] ?? null) ? (int) $row['stock_peak_index'] : null;
            $peaks = $slot === null ? $stock['peaks'] : array_intersect_key($stock['peaks'], [$slot => true]);
            $parts = [];
            foreach ($peaks as $index => $units) {
                if ($units > $stock['units']) {
                    continue;
                }

                $stock['units'] -= $units;
                unset($stock['peaks'][$index]);
                $parts[] = ['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'peak' => $index, 'quantity' => 1, 'units' => $units];
                if (count($parts) === $remaining) {
                    break;
                }
            }

            return $parts;
        }

        $pallet = ! in_array($type, [WmsLineType::UNIT, 'box'], true);
        $factor = $pallet ? max(1, (int) $batch->units_per_pallet) : $boxFactor;
        $maximum = intdiv($stock['units'], $factor);
        $quantity = min($remaining, $pallet ? min($maximum, $stock['pallets']) : $maximum);
        if ($quantity < 1) {
            return [];
        }

        $units = $quantity * $factor;
        $stock['units'] -= $units;
        if ($pallet) {
            $stock['pallets'] -= $quantity;
        }

        return [['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'peak' => null, 'quantity' => $quantity, 'units' => $units]];
    }
}
