<?php

namespace App\Services\MerchandiseRequests;

use App\Enums\MerchandiseManagementMode;
use App\Enums\StockRotationPolicy;
use App\Models\Client;
use App\Models\Item;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Services\Search\SearchTerm;
use App\Services\Stock\StockRotationInventory;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockLinePayloadResolver;
use App\Support\Stock\StockVariantCatalog;
use App\Support\WmsLineType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class OrderStockSelection
{
    public function __construct(
        private readonly StockRotationInventory $inventory,
        private readonly StockLinePayloadResolver $resolver,
        private readonly StockVariantCatalog $variants,
    ) {}

    public function search(int $clientId, string $term): array
    {
        $items = SearchTerm::rank($this->items($clientId)->select('items.*'), $term, ['items.sku', 'items.description'], 'codes')
            ->orderBy('sku')->orderBy('id')->limit(15)->get();

        return $items->map(fn (Item $item) => $this->reference($item))->all();
    }

    public function detail(int $clientId, int $itemId, bool $isClient): array
    {
        $item = $this->items($clientId)->findOrFail($itemId);
        $stock = $this->stock($clientId, collect([$item->id]), display: true);
        $batches = collect($stock)->filter(fn (array $candidate): bool => $candidate['units'] > 0)
            ->map(function (array $candidate) use ($item, $isClient): array {
                $batch = $candidate['batch'];
                $receipt = $batch->goodsReceipt;

                return [
                    'id' => $batch->id,
                    'lot' => $batch->lot,
                    'received_on' => $batch->received_at?->format('d/m/Y'),
                    'units' => $candidate['units'],
                    'pallets' => $candidate['pallets'],
                    'peaks' => (object) $candidate['peaks'],
                    'units_per_pallet' => $batch->units_per_pallet,
                    ...(! $isClient || $item->client->show_storage_occupancy_to_client ? [
                        'location_label' => $batch->fullLocationLabel() ?? $batch->unlocatedWarehouseLabel(),
                    ] : []),
                    ...(! $isClient ? [
                        'receipt' => $receipt?->receipt_number ?? ($batch->stock_import_id ? 'Importación #'.$batch->stock_import_id : null),
                        'registered_at' => ($receipt?->stock_applied_at ?? $receipt?->confirmed_at ?? $batch->imported_at)?->format('d/m/Y H:i'),
                    ] : []),
                ];
            })->values();

        return [
            ...$this->reference($item),
            'allows_units' => $item->effectiveMerchandiseManagementMode() !== MerchandiseManagementMode::Pallets,
            'allows_pallets' => $item->effectiveMerchandiseManagementMode() !== MerchandiseManagementMode::Units,
            'allows_deficit' => $item->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Units
                && $item->client->allowsUnitStockDeficit(),
            'rotation' => ($item->client->stock_rotation_policy ?? StockRotationPolicy::Fifo)->label(),
            'boxes' => array_values($item->boxPresentations()),
            'available_units' => $batches->sum('units'),
            'lots' => $batches->groupBy('lot')->map(fn (Collection $rows): array => [
                'lot' => $rows[0]['lot'],
                'units' => $rows->sum('units'),
            ])->values()->all(),
            'batches' => $batches->all(),
        ];
    }

    public function resolve(int $clientId, array $rows, bool $allowRequiredUnits): array
    {
        $rows = collect($rows)->filter(fn (array $row): bool => is_numeric($row['quantity'] ?? null) && (int) $row['quantity'] > 0);
        if ($rows->isEmpty()) {
            return ['lines' => [], 'errors' => []];
        }

        $ids = $rows->pluck('item_id')->filter(fn ($id): bool => is_numeric($id))->unique();
        $items = $this->items($clientId)->whereIn('id', $ids)->get()->keyBy('id');
        $stock = $this->stock($clientId, $items->keys());
        $ordered = collect($stock)->groupBy(fn (array $candidate) => $candidate['batch']->item_id, preserveKeys: true)
            ->map(fn (Collection $batches) => $batches->sortBy(fn (array $entry) => (
                $items[$entry['batch']->item_id]->client->stock_rotation_policy ?? StockRotationPolicy::Fifo
            )->priority($entry['batch']))->keys()->all());
        $parts = [];
        $errors = [];

        // Place explicit requests first so automatic selections cannot take their stock.
        foreach ($rows->sortBy(fn (array $row): array => [blank($row['stock_pallet_id'] ?? null), blank($row['stock_lot'] ?? null)]) as $key => $row) {
            $item = $items->get(is_numeric($row['item_id'] ?? null) ? (int) $row['item_id'] : 0);
            if ($item === null) {
                $errors["lines.$key.item_id"] = 'Selecciona una referencia válida para este cliente.';

                continue;
            }

            $row['required_units'] = $allowRequiredUnits ? ($row['required_units'] ?? null) : null;
            $lot = is_string($row['stock_lot'] ?? null) && $row['stock_lot'] !== ''
                ? LotNormalizer::normalize($row['stock_lot'])
                : null;
            $pinned = filled($row['stock_pallet_id'] ?? null) ? (int) $row['stock_pallet_id'] : null;
            $candidates = $pinned !== null ? [$pinned] : $ordered->get($item->id, []);
            $requested = (int) $row['quantity'];
            $type = $row['line_type'] ?? WmsLineType::PALLET;
            $unitDemand = $type === WmsLineType::UNIT && $lot === null && $pinned === null
                && $item->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Units;
            $box = is_string($row['box_name'] ?? null) ? ($item->boxPresentations()[$row['box_name']] ?? null) : null;
            $boxFactor = $type === 'box' ? ($box['units_per_box'] ?? 0) : 1;
            if ($boxFactor < 1) {
                $errors["lines.$key.box_name"] = 'Selecciona un embalaje de caja definido en la ficha del artículo.';

                continue;
            }

            $remaining = $requested;
            $selection = [];
            foreach ($candidates as $batchId) {
                $available = $stock[$batchId] ?? null;
                if ($available === null || (int) $available['batch']->item_id !== (int) $item->id
                    || ($lot !== null && mb_strtoupper($available['batch']->lot) !== mb_strtoupper($lot))) {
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

            if ($unitDemand) {
                // Unit-demand lines are still planned and confirmed by the warehouse.
                $parts[$key] = [$row];

                continue;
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

        return $resolved;
    }

    public function hydrate(iterable $rows, Client $client, bool $isClient): array
    {
        $selected = $this->variants->hydrateSelections($rows, $client->id, forOrder: true);
        $items = $this->items($client->id)
            ->whereIn('id', collect($rows)->filter('is_array')->pluck('item_id')->filter(fn ($id) => is_numeric($id)))
            ->get()->keyBy('id');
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

        $warehouse = fn (Builder $query) => $query->where('active', true)
            ->where(fn (Builder $owners) => $owners->whereNull('client_id')->orWhere('client_id', $clientId));
        $batches = StockPallet::query()->where('client_id', $clientId)->whereIn('item_id', $itemIds)
            ->where(fn (Builder $query) => $query
                ->whereHas('location', fn (Builder $location) => $location->catalog()->where('active', true)
                    ->whereHas('warehouse', $warehouse))
                ->orWhere(fn (Builder $unlocated) => $unlocated->whereNull('location_id')
                    ->where(fn (Builder $site) => $site->whereNull('unlocated_warehouse_id')
                        ->orWhereHas('unlocatedWarehouse', $warehouse))))
            ->whereNotExists(fn ($pending) => $pending->selectRaw('1')->from('pilot_guided_moves')
                ->whereColumn('pilot_guided_moves.stock_pallet_id', 'stock_pallets.id')
                ->whereNotNull('waiting_location_id')->whereNull('inventory_movement_id'))
            ->where('active', true)->where('status', StockPallet::STATUS_AVAILABLE)
            ->where('stock_category', '!=', StockPallet::CATEGORY_MISC)
            ->where(fn (Builder $query) => $query->whereNull('blocked_reason')
                ->orWhere('blocked_reason', 'not like', ReceiptQuarantineCase::BATCH_MARKER.'%'))
            ->with('item')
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
                $parts[] = ['batch_id' => $batch->id, 'peak' => $index, 'quantity' => 1, 'units' => $units];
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

        return [['batch_id' => $batch->id, 'peak' => null, 'quantity' => $quantity, 'units' => $units]];
    }
}
