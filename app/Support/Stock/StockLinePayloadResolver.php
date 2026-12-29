<?php

namespace App\Support\Stock;

use App\Enums\MerchandiseManagementMode;
use App\Models\Item;
use App\Models\StockPallet;
use App\Services\Stock\StockAvailability;
use App\Support\WmsLineType;

class StockLinePayloadResolver
{
    /**
     * @param  iterable<mixed, mixed>  $submittedLines
     * @return array{
     *     lines: array<int, array{
     *         item_id:int,
     *         sku:string,
     *         description:string,
     *         stock_pallet_id:int|null,
     *         line_type:string,
     *         stock_peak_index:int|null,
     *         lot:string|null,
     *         location_text:string|null,
     *         units_per_pallet:int,
     *         units_per_peak:int|null,
     *         requested_pallets:int,
     *         requested_peaks:int,
     *         requested_units:int
     *     }>,
     *     errors: array<string, string>
     * }
     */
    public function resolve(int $clientId, iterable $submittedLines, bool $activeOnly = true, bool $requireAvailableStock = false, bool $forOrder = false, bool $includeBoxes = false): array
    {
        $rows = collect($submittedLines)
            ->map(fn ($payload, $key) => [
                'key' => (string) $key,
                'payload' => is_array($payload) ? $payload : [],
            ])
            ->values();

        $positiveRows = $rows->filter(function (array $row): bool {
            return $this->normalizeQuantity($row['payload']['quantity'] ?? null) > 0;
        })->values();

        if ($positiveRows->isEmpty()) {
            return [
                'lines' => [],
                'errors' => [],
            ];
        }

        $itemIds = $positiveRows
            ->pluck('payload.item_id')
            ->filter(fn ($itemId) => is_numeric((string) $itemId) && (int) $itemId > 0)
            ->map(fn ($itemId) => (int) $itemId)
            ->unique()
            ->values()
            ->all();

        $stockPalletIds = $positiveRows
            ->pluck('payload.stock_pallet_id')
            ->filter(fn ($stockPalletId) => is_numeric((string) $stockPalletId) && (int) $stockPalletId > 0)
            ->map(fn ($stockPalletId) => (int) $stockPalletId)
            ->unique()
            ->values()
            ->all();

        $items = Item::query()
            ->with('client')
            ->where('client_id', $clientId)
            ->when($activeOnly, fn ($query) => $query->where('active', true))
            ->whereIn('id', $itemIds)
            ->get()
            ->keyBy('id');

        $stockPallets = StockPallet::query()
            ->where('client_id', $clientId)
            ->when($activeOnly, fn ($query) => $query
                ->where('active', true)
                ->where('status', StockPallet::STATUS_AVAILABLE)
                ->whereNotIn('stock_category', [
                    StockPallet::CATEGORY_BLOCKED,
                    StockPallet::CATEGORY_OBSOLETE,
                    StockPallet::CATEGORY_MISC,
                ]))
            ->whereIn('id', $stockPalletIds)
            ->get()
            ->keyBy('id');

        $availablePalletsByItem = StockPallet::query()
            ->where('client_id', $clientId)
            ->when($activeOnly, fn ($query) => $query
                ->where('active', true)
                ->where('status', StockPallet::STATUS_AVAILABLE)
                ->whereNotIn('stock_category', [
                    StockPallet::CATEGORY_BLOCKED,
                    StockPallet::CATEGORY_OBSOLETE,
                    StockPallet::CATEGORY_MISC,
                ]))
            ->whereIn('item_id', $itemIds)
            ->orderByDesc('received_at')
            ->get()
            ->each(fn (StockPallet $batch) => $batch->setRelation('item', $items->get($batch->item_id)))
            ->groupBy('item_id');

        $resolvedLines = [];
        $errors = [];
        $requestedPalletsByStock = [];
        $requestedPeaksByStock = [];
        $requestedUnitsByStock = [];
        $unitBalances = app(StockAvailability::class)->forBatches(
            $forOrder ? $availablePalletsByItem->flatten(1) : $stockPallets->filter(
                fn (StockPallet $batch) => $items->get($batch->item_id)?->effectiveMerchandiseManagementMode() !== MerchandiseManagementMode::Pallets,
            ),
        );
        $requestedByArticle = [];

        foreach ($positiveRows as $row) {
            $payload = $row['payload'];
            $rowKey = $row['key'];
            $quantity = $this->normalizeQuantity($payload['quantity'] ?? null);
            $itemId = is_numeric((string) ($payload['item_id'] ?? null))
                ? (int) $payload['item_id']
                : 0;
            $lineType = in_array($payload['line_type'] ?? null, WmsLineType::values(), true)
                ? (string) $payload['line_type']
                : WmsLineType::PALLET;
            $boxPackage = null;
            $stockPalletId = is_numeric((string) ($payload['stock_pallet_id'] ?? null))
                ? (int) $payload['stock_pallet_id']
                : null;
            $stockPeakIndex = is_numeric((string) ($payload['stock_peak_index'] ?? null))
                ? (int) $payload['stock_peak_index']
                : null;

            $item = $items->get($itemId);

            if (! $item instanceof Item) {
                $errors["lines.$rowKey.item_id"] = 'Selecciona una referencia válida para este cliente.';

                continue;
            }

            if (($payload['line_type'] ?? null) === 'box') {
                $boxName = $payload['box_name'] ?? null;
                $boxPackage = $includeBoxes && is_string($boxName) ? ($item->boxPresentations()[$boxName] ?? null) : null;
                if ($boxPackage === null) {
                    $errors["lines.$rowKey.box_name"] = 'Selecciona un embalaje de caja definido en la ficha del artículo.';

                    continue;
                }

                if (isset($payload['box_factor']) && (int) $payload['box_factor'] !== $boxPackage['units_per_box']) {
                    $errors["lines.$rowKey.box_name"] = 'La conversión cambió en el catálogo. Vuelve a seleccionar la caja y confirma su nueva cantidad.';

                    continue;
                }

                if (filled($payload['required_units'] ?? null) || filter_var($payload['fill_truck'] ?? false, FILTER_VALIDATE_BOOL)) {
                    $errors["lines.$rowKey.quantity"] = 'La salida por cajas necesita una cantidad fija de cajas completas.';

                    continue;
                }

                if ($quantity > intdiv(4294967295, $boxPackage['units_per_box'])) {
                    $errors["lines.$rowKey.quantity"] = 'El número de cajas supera el máximo de unidades por línea.';

                    continue;
                }

                $quantity *= $boxPackage['units_per_box'];
                $lineType = WmsLineType::UNIT;
            }

            $mode = $item->effectiveMerchandiseManagementMode();
            if ($lineType === WmsLineType::UNIT && $mode === MerchandiseManagementMode::Pallets) {
                $errors["lines.$rowKey.line_type"] = 'La referencia se gestiona por palés.';

                continue;
            }

            $allowDeficit = $lineType === WmsLineType::UNIT && $item->client->allowsUnitStockDeficit();
            $stockPallet = $stockPalletId !== null ? $stockPallets->get($stockPalletId) : null;
            $unitDemand = $forOrder && $lineType === WmsLineType::UNIT
                && $mode === MerchandiseManagementMode::Units && $stockPalletId === null;

            if ($requireAvailableStock && $stockPalletId === null && $lineType === WmsLineType::PALLET) {
                $stockPallet = $availablePalletsByItem
                    ->get($item->id, collect())
                    ->first(function (StockPallet $candidate) use ($quantity, $requestedPalletsByStock): bool {
                        return ($requestedPalletsByStock[$candidate->id] ?? 0) + $quantity <= (int) $candidate->full_pallets;
                    });
                $stockPalletId = $stockPallet?->id;
            }

            if (($boxPackage !== null || ($requireAvailableStock && ! $allowDeficit && ! $unitDemand)) && ! $stockPallet instanceof StockPallet) {
                $errors["lines.$rowKey.stock_pallet_id"] = 'La referencia seleccionada no tiene stock disponible para este cliente.';

                continue;
            }

            if ($stockPalletId !== null && ! $stockPallet instanceof StockPallet) {
                $errors["lines.$rowKey.stock_pallet_id"] = 'La partida seleccionada no coincide con la referencia elegida.';

                continue;
            }

            if ($stockPallet instanceof StockPallet && (int) $stockPallet->item_id !== $item->id) {
                $errors["lines.$rowKey.stock_pallet_id"] = 'La partida seleccionada no coincide con la referencia elegida.';

                continue;
            }

            if ($lineType === WmsLineType::UNIT) {
                $totalRequested = ($requestedUnitsByStock[$stockPalletId] ?? 0) + $quantity;
                $available = $unitDemand
                    ? $availablePalletsByItem->get($item->id, collect())->sum(fn (StockPallet $batch) => $unitBalances[$batch->id]['available'])
                    : ($unitBalances->get($stockPalletId)['available'] ?? 0);
                if ($unitDemand && $quantity > 4294967295) {
                    $errors["lines.$rowKey.quantity"] = 'La cantidad supera el máximo de unidades por línea.';

                    continue;
                }
                if ($unitDemand && isset($requestedByArticle[$item->id])) {
                    $errors["lines.$rowKey.quantity"] = 'Agrupa las unidades de la referencia en una sola línea.';

                    continue;
                }
                if (($boxPackage !== null || ($requireAvailableStock && ! $allowDeficit)) && ($unitDemand ? $quantity : $totalRequested) > $available) {
                    $errors["lines.$rowKey.quantity"] = 'Las unidades solicitadas superan la disponibilidad de esta partida.';

                    continue;
                }

                if ($unitDemand) {
                    $requestedByArticle[$item->id] = true;
                } else {
                    $requestedUnitsByStock[$stockPalletId] = $totalRequested;
                }
                $resolvedLines[] = [
                    'item_id' => $item->id,
                    'sku' => $item->sku,
                    'description' => $item->description,
                    'stock_pallet_id' => $stockPallet?->id,
                    'line_type' => WmsLineType::UNIT,
                    'stock_peak_index' => null,
                    'lot' => $stockPallet?->lot,
                    'location_text' => $stockPallet?->location_text,
                    'units_per_pallet' => 0,
                    'units_per_peak' => null,
                    'requested_pallets' => 0,
                    'requested_peaks' => 0,
                    'requested_units' => $quantity,
                    ...($boxPackage !== null ? ['box_package' => $boxPackage] : []),
                ];

                continue;
            }

            $actualUnitsPerPallet = $stockPallet instanceof StockPallet
                ? max(0, (int) $stockPallet->units_per_pallet)
                : max(0, (int) $item->units_per_pallet);

            if ($lineType === WmsLineType::PALLET && $stockPallet instanceof StockPallet && $actualUnitsPerPallet <= 0) {
                $errors["lines.$rowKey.stock_pallet_id"] = 'La partida seleccionada no tiene unidades por pallet reales registradas.';

                continue;
            }

            if ($lineType === WmsLineType::PEAK) {
                if (! $stockPallet instanceof StockPallet) {
                    $errors["lines.$rowKey.stock_pallet_id"] = 'Selecciona un pico existente para esta referencia.';

                    continue;
                }

                if ($stockPeakIndex === null || $stockPeakIndex < 1 || $stockPeakIndex > StockPallet::MAX_PEAK_COLUMNS) {
                    $errors["lines.$rowKey.stock_peak_index"] = 'El pico seleccionado no es válido.';

                    continue;
                }

                $unitsPerPeak = max(0, (int) ($stockPallet->{'peak_'.$stockPeakIndex} ?? 0));

                if ($unitsPerPeak <= 0) {
                    $errors["lines.$rowKey.stock_peak_index"] = 'El pico seleccionado ya no está disponible.';

                    continue;
                }

                if ($quantity !== 1) {
                    $errors["lines.$rowKey.quantity"] = 'Cada línea de pico representa un pico concreto. Añade otro pico en otra línea si hace falta.';

                    continue;
                }

                $peakKey = $stockPallet->id.':'.$stockPeakIndex;

                if (isset($requestedPeaksByStock[$peakKey])) {
                    $errors["lines.$rowKey.stock_peak_index"] = 'El pico seleccionado ya está incluido en este pedido.';

                    continue;
                }

                $requestedPeaksByStock[$peakKey] = true;

                $resolvedLines[] = [
                    'item_id' => $item->id,
                    'sku' => $item->sku,
                    'description' => $item->description,
                    'stock_pallet_id' => $stockPallet->id,
                    'line_type' => WmsLineType::PEAK,
                    'stock_peak_index' => $stockPeakIndex,
                    'lot' => LotNormalizer::normalize($stockPallet->lot),
                    'location_text' => filled($stockPallet->location_text) ? trim((string) $stockPallet->location_text) : null,
                    'units_per_pallet' => $actualUnitsPerPallet,
                    'units_per_peak' => $unitsPerPeak,
                    'requested_pallets' => 0,
                    'requested_peaks' => 1,
                    'requested_units' => $unitsPerPeak,
                ];

                continue;
            }

            if (! $requireAvailableStock) {
                $resolvedLines[] = [
                    'item_id' => $item->id,
                    'sku' => $item->sku,
                    'description' => $item->description,
                    'stock_pallet_id' => $stockPallet?->id,
                    'line_type' => WmsLineType::PALLET,
                    'stock_peak_index' => null,
                    'lot' => LotNormalizer::normalize($stockPallet?->lot),
                    'location_text' => filled($stockPallet?->location_text) ? trim((string) $stockPallet->location_text) : null,
                    'units_per_pallet' => $actualUnitsPerPallet,
                    'units_per_peak' => null,
                    'requested_pallets' => $quantity,
                    'requested_peaks' => 0,
                    'requested_units' => $quantity * $actualUnitsPerPallet,
                ];

                continue;
            }

            $requestedPallets = ($requestedPalletsByStock[$stockPallet->id] ?? 0) + $quantity;

            if ($requestedPallets > (int) $stockPallet->full_pallets) {
                $errors["lines.$rowKey.quantity"] = 'La referencia seleccionada no tiene stock suficiente para este cliente.';

                continue;
            }

            $requestedPalletsByStock[$stockPallet->id] = $requestedPallets;

            $resolvedLines[] = [
                'item_id' => $item->id,
                'sku' => $item->sku,
                'description' => $item->description,
                'stock_pallet_id' => $stockPallet?->id,
                'line_type' => WmsLineType::PALLET,
                'stock_peak_index' => null,
                'lot' => LotNormalizer::normalize($stockPallet?->lot),
                'location_text' => filled($stockPallet?->location_text) ? trim((string) $stockPallet->location_text) : null,
                'units_per_pallet' => $actualUnitsPerPallet,
                'units_per_peak' => null,
                'requested_pallets' => $quantity,
                'requested_peaks' => 0,
                'requested_units' => $quantity * $actualUnitsPerPallet,
            ];
        }

        return [
            'lines' => $resolvedLines,
            'errors' => $errors,
        ];
    }

    private function normalizeQuantity(mixed $value): int
    {
        if ($value === '' || $value === null) {
            return 0;
        }

        $normalized = preg_replace('/[^\d-]/', '', (string) $value) ?? '';

        if ($normalized === '' || $normalized === '-') {
            return 0;
        }

        return (int) $normalized;
    }
}
