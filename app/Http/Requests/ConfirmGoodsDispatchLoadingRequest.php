<?php

namespace App\Http\Requests;

use App\Enums\MerchandiseManagementMode;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockPallet;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockSerials;
use App\Support\Stock\LotNormalizer;
use App\Support\WmsLineType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConfirmGoodsDispatchLoadingRequest extends FormRequest
{
    /**
     * @var array<int, array{
     *     line_id:int|null,
     *     item_id:int|null,
     *     sku?:string,
     *     description?:string,
     *     stock_pallet_id:int|null,
     *     line_type:string,
     *     stock_peak_index:int|null,
     *     lot:string|null,
     *     location_text?:string|null,
     *     units_per_pallet:int|null,
     *     units_per_peak:int|null,
     *     loaded_pallets:int,
     *     loaded_peaks:int,
     *     loaded_partial_units:int,
     *     allocations:array<int, array{
     *         stock_pallet_id:int|null,
     *         units_per_pallet:int,
     *         loaded_pallets:int,
     *         loaded_partial_units:int,
     *         selected_peaks:array<int, array{index:int, units:int}>,
     *         lot:string|null,
     *         location_text:string|null
     *     }>,
     *     loading_notes:string|null,
     *     remove:bool
     * }> | null
     */
    private ?array $resolvedLines = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $resolvedErrors = null;

    public function authorize(): bool
    {
        if ($this->dispatch()?->status === GoodsDispatch::STATUS_SENT) {
            return $this->user()?->isSuperAdmin() ?? false;
        }

        return $this->user()?->canAccessRole(Role::ALMACEN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $submittedLines = collect($this->input('lines', []))
            ->map(function ($payload) {
                if (! is_array($payload)) {
                    return [];
                }

                return [
                    'line_id' => $payload['line_id'] ?? null,
                    'item_id' => $payload['item_id'] ?? null,
                    'line_type' => $payload['line_type'] ?? null,
                    'stock_pallet_id' => $payload['stock_pallet_id'] ?? null,
                    'stock_peak_index' => $payload['stock_peak_index'] ?? null,
                    'loaded_quantity' => $payload['loaded_quantity'] ?? $payload['loaded_pallets'] ?? null,
                    'loaded_boxes' => $payload['loaded_boxes'] ?? null,
                    'loaded_pallets' => $payload['loaded_pallets'] ?? null,
                    'automatic_units' => $payload['automatic_units'] ?? null,
                    'loaded_partial_units' => $payload['loaded_partial_units'] ?? $payload['loaded_units_partial'] ?? null,
                    'serial_numbers' => $payload['serial_numbers'] ?? null,
                    'logistic_unit_codes' => $payload['logistic_unit_codes'] ?? null,
                    'allocations' => $payload['allocations'] ?? null,
                    'loading_notes' => $payload['loading_notes'] ?? null,
                    'remove' => $payload['remove'] ?? null,
                ];
            })
            ->all();

        $this->merge([
            'lines' => $submittedLines,
        ]);
    }

    public function rules(): array
    {
        return [
            'return_to_request' => ['nullable', 'boolean'],
            'stock_rotation_reason' => ['nullable', 'string', 'max:1000'],
            'transport' => ['sometimes', 'array'],
            'vehicle_type' => ['nullable', 'in:rigid,trailer'],
            'transport_mode' => [$this->has('transport_mode') ? 'required' : 'nullable', 'in:monge,subcontracted,client,agency'],
            'finalize_dispatch' => ['nullable', 'boolean'],
            'completion_mode' => ['nullable', 'string', 'in:leave_pending,close_remainder'],
            'remainder_close_reason' => ['nullable', 'string', 'max:2000'],
            'camion_propio' => ['nullable', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['nullable', 'integer'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.line_type' => ['nullable', 'string'],
            'lines.*.stock_pallet_id' => ['nullable', 'integer'],
            'lines.*.stock_peak_index' => ['nullable', 'integer', 'min:1'],
            'lines.*.loaded_quantity' => ['nullable', 'integer', 'min:0'],
            'lines.*.loaded_boxes' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'lines.*.loaded_pallets' => ['nullable', 'integer', 'min:0'],
            'lines.*.automatic_units' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'lines.*.loaded_partial_units' => ['nullable', 'integer', 'min:0'],
            'lines.*.serial_numbers' => ['nullable', 'string', 'max:120000'],
            'lines.*.logistic_unit_codes' => ['nullable', 'string', 'max:6000'],
            'lines.*.allocations' => ['nullable', 'array'],
            'lines.*.allocations.*.stock_pallet_id' => ['nullable', 'integer'],
            'lines.*.allocations.*.loaded_pallets' => ['nullable', 'integer', 'min:0'],
            'lines.*.allocations.*.loaded_partial_units' => ['nullable', 'integer', 'min:0'],
            'lines.*.allocations.*.serial_numbers' => ['nullable', 'string', 'max:120000'],
            'lines.*.allocations.*.logistic_unit_codes' => ['nullable', 'string', 'max:6000'],
            'lines.*.allocations.*.selected_peak_indices' => ['nullable', 'array'],
            'lines.*.allocations.*.selected_peak_indices.*' => ['integer', 'min:1'],
            'lines.*.loading_notes' => ['nullable', 'string', 'max:1000'],
            'lines.*.remove' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $dispatch = $this->dispatch();

            if ($validator->errors()->isNotEmpty() || ! $dispatch instanceof GoodsDispatch) {
                return;
            }

            $lines = $this->validatedLines();
            $hasPositiveLoadedLine = collect($lines)->contains(
                fn (array $line): bool => ! $line['remove']
                    && (((int) $line['loaded_pallets'] + (int) $line['loaded_partial_units']) > 0)
            );

            if (! $hasPositiveLoadedLine && $this->resolvedErrors() === [] && $validator->errors()->isEmpty()) {
                $validator->errors()->add('lines', 'Debes confirmar al menos una linea con carga real mayor que cero.');
            }

            foreach ($this->resolvedErrors() as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        });
    }

    /**
     * @return array<int, array{
     *     line_id:int|null,
     *     item_id:int|null,
     *     sku?:string,
     *     description?:string,
     *     stock_pallet_id:int|null,
     *     line_type:string,
     *     stock_peak_index:int|null,
     *     lot:string|null,
     *     location_text?:string|null,
     *     units_per_pallet:int|null,
     *     units_per_peak:int|null,
     *     loaded_pallets:int,
     *     loaded_peaks:int,
     *     loaded_partial_units:int,
     *     allocations:array<int, array{
     *         stock_pallet_id:int|null,
     *         units_per_pallet:int,
     *         loaded_pallets:int,
     *         loaded_partial_units:int,
     *         selected_peaks:array<int, array{index:int, units:int}>,
     *         lot:string|null,
     *         location_text:string|null
     *     }>,
     *     loading_notes:string|null,
     *     remove:bool
     * }>
     */
    public function validatedLines(): array
    {
        if ($this->resolvedLines !== null) {
            return $this->resolvedLines;
        }

        $dispatch = $this->dispatch();

        if (! $dispatch instanceof GoodsDispatch) {
            return [];
        }

        $dispatch->loadMissing('lines');
        $existingLines = $dispatch->lines->keyBy('id');
        $submittedLines = collect($this->input('lines', []));
        $resolvedLines = [];
        $errors = [];

        $extraRows = $submittedLines
            ->filter(function ($payload): bool {
                return ! is_numeric((string) (is_array($payload) ? ($payload['line_id'] ?? null) : null));
            })
            ->map(fn ($payload) => is_array($payload) ? $payload : []);

        $extraItemIds = $extraRows
            ->pluck('item_id')
            ->filter(fn ($itemId) => is_numeric((string) $itemId) && (int) $itemId > 0)
            ->map(fn ($itemId) => (int) $itemId)
            ->unique()
            ->values()
            ->all();

        $extraStockPalletIds = $extraRows
            ->pluck('stock_pallet_id')
            ->filter(fn ($stockPalletId) => is_numeric((string) $stockPalletId) && (int) $stockPalletId > 0)
            ->map(fn ($stockPalletId) => (int) $stockPalletId)
            ->unique()
            ->values()
            ->all();

        $items = Item::query()
            ->where('client_id', $dispatch->client_id)
            ->where('active', true)
            ->whereIn('id', $extraItemIds)
            ->get()
            ->keyBy('id');

        $stockPallets = StockPallet::query()
            ->where('client_id', $dispatch->client_id)
            ->where('active', true)
            ->where('status', StockPallet::STATUS_AVAILABLE)
            ->whereIn('id', $extraStockPalletIds)
            ->get()
            ->keyBy('id');

        $seenLineIds = [];

        foreach ($submittedLines as $rowKey => $payload) {
            $rowKey = (string) $rowKey;
            $payload = is_array($payload) ? $payload : [];
            $remove = filter_var($payload['remove'] ?? false, FILTER_VALIDATE_BOOL);
            $loadedQuantity = is_numeric((string) ($payload['loaded_quantity'] ?? null))
                ? (int) $payload['loaded_quantity']
                : 0;
            $submittedLoadedPallets = is_numeric((string) ($payload['loaded_pallets'] ?? null))
                ? (int) $payload['loaded_pallets']
                : null;
            $loadedPartialUnits = is_numeric((string) ($payload['loaded_partial_units'] ?? null))
                ? (int) $payload['loaded_partial_units']
                : 0;
            $lineId = is_numeric((string) ($payload['line_id'] ?? null))
                ? (int) $payload['line_id']
                : (preg_match('/^\d+$/', $rowKey) === 1 ? (int) $rowKey : null);
            $loadingNotes = filled($payload['loading_notes'] ?? null)
                ? trim((string) $payload['loading_notes'])
                : null;

            if ($lineId !== null) {
                $line = $existingLines->get($lineId);

                if (! $line instanceof GoodsDispatchLine) {
                    $errors["lines.$rowKey.line_id"] = 'Hay lineas de carga no validas para esta salida.';

                    continue;
                }

                if (isset($payload['automatic_units'])) {
                    $group = $existingLines->filter(fn (GoodsDispatchLine $candidate) => $candidate->lineType() === WmsLineType::UNIT
                        && $candidate->box_package === null
                        && $candidate->item_id === $line->item_id && $candidate->is_extra_line === $line->is_extra_line);
                    $ids = $group->modelKeys();

                    if ($line->lineType() !== WmsLineType::UNIT || $line->box_package !== null || $remove || $this->isSentCorrection()
                        || array_intersect($ids, $seenLineIds) !== []) {
                        $errors["lines.$rowKey.automatic_units"] = 'Selecciona una línea unitaria válida de esta carga.';

                        continue;
                    }

                    $seenLineIds = [...$seenLineIds, ...$ids];
                    $resolvedLines = [...$resolvedLines, ...$this->automaticUnitLines($group, (int) $payload['automatic_units'])];

                    continue;
                }

                if (in_array($lineId, $seenLineIds, true)) {
                    $errors["lines.$rowKey.line_id"] = 'La línea de carga ya está incluida.';

                    continue;
                }
                $seenLineIds[] = $lineId;
                if ($line->box_package !== null && isset($payload['loaded_boxes'])) {
                    $factor = $line->box_package['units_per_box'];
                    $boxes = (int) $payload['loaded_boxes'];
                    if ($boxes > intdiv($line->requestedUnitsTotal(), $factor)) {
                        $errors["lines.$rowKey.loaded_boxes"] = 'La carga supera las cajas solicitadas.';

                        continue;
                    }

                    $payload['loaded_partial_units'] = $loadedPartialUnits = $boxes * $factor;
                }

                $lineAllocations = $this->resolveAllocationsForLine(
                    $payload,
                    $line,
                    $dispatch,
                    $rowKey,
                    $errors,
                    $submittedLoadedPallets,
                    $loadedQuantity,
                    $loadedPartialUnits,
                );

                if ($lineAllocations === null) {
                    continue;
                }

                $loadedPallets = (int) collect($lineAllocations)->sum('loaded_pallets');
                $loadedPartialUnits = (int) collect($lineAllocations)->sum('loaded_partial_units');
                $loadedPeaks = (int) collect($lineAllocations)->sum(fn (array $allocation): int => count($allocation['selected_peaks']));
                $stockPalletId = $lineAllocations !== [] ? $lineAllocations[0]['stock_pallet_id'] : $line->stock_pallet_id;
                $stockPeakIndex = $lineAllocations[0]['selected_peaks'][0]['index'] ?? $line->stock_peak_index;

                $resolvedLines[] = [
                    'line_id' => $lineId,
                    'item_id' => $line->item_id,
                    'stock_pallet_id' => $stockPalletId,
                    'line_type' => $line->lineType(),
                    'stock_peak_index' => $stockPeakIndex,
                    'lot' => $lineAllocations[0]['lot'] ?? $line->lot,
                    'units_per_pallet' => $line->units_per_pallet,
                    'units_per_peak' => $line->units_per_peak,
                    'loaded_pallets' => $loadedPallets,
                    'loaded_peaks' => $loadedPeaks,
                    'loaded_partial_units' => $loadedPartialUnits,
                    'allocations' => $lineAllocations,
                    'loading_notes' => $loadingNotes,
                    'remove' => $remove,
                ];

                continue;
            }

            if (isset($payload['automatic_units'])) {
                $errors["lines.$rowKey.automatic_units"] = 'Selecciona una línea unitaria válida de esta carga.';

                continue;
            }

            if ($remove) {
                continue;
            }

            $itemId = is_numeric((string) ($payload['item_id'] ?? null))
                ? (int) $payload['item_id']
                : 0;
            $lineType = in_array($payload['line_type'] ?? null, WmsLineType::values(), true)
                ? (string) $payload['line_type']
                : WmsLineType::PALLET;
            $stockPalletId = is_numeric((string) ($payload['stock_pallet_id'] ?? null))
                ? (int) $payload['stock_pallet_id']
                : null;
            $stockPeakIndex = is_numeric((string) ($payload['stock_peak_index'] ?? null))
                ? (int) $payload['stock_peak_index']
                : null;

            $item = $items->get($itemId);

            if (! $item instanceof Item) {
                $errors["lines.$rowKey.item_id"] = 'Selecciona una referencia valida para este cliente.';

                continue;
            }

            $stockPallet = $stockPalletId !== null ? $stockPallets->get($stockPalletId) : null;

            if ($stockPalletId === null && filled($payload['logistic_unit_codes'] ?? null)) {
                $errors["lines.$rowKey.stock_pallet_id"] = 'Selecciona la partida de las matrículas de esta asignación.';

                continue;
            }

            if ($stockPalletId !== null && (! $stockPallet instanceof StockPallet || (int) $stockPallet->item_id !== $item->id)) {
                $errors["lines.$rowKey.stock_pallet_id"] = 'La partida seleccionada no coincide con la referencia elegida.';

                continue;
            }

            if ($lineType === WmsLineType::PEAK) {
                if (! $stockPallet instanceof StockPallet) {
                    $errors["lines.$rowKey.stock_pallet_id"] = 'Selecciona un pico existente para esta referencia.';

                    continue;
                }

                if ($stockPeakIndex === null || $stockPeakIndex < 1 || $stockPeakIndex > StockPallet::MAX_PEAK_COLUMNS) {
                    $errors["lines.$rowKey.stock_peak_index"] = 'El pico seleccionado no es valido.';

                    continue;
                }

                $unitsPerPeak = max(0, (int) ($stockPallet->{'peak_'.$stockPeakIndex} ?? 0));

                if ($unitsPerPeak <= 0) {
                    $errors["lines.$rowKey.stock_peak_index"] = 'El pico seleccionado ya no esta disponible.';

                    continue;
                }

                if ($loadedQuantity > 1) {
                    $errors["lines.$rowKey.loaded_quantity"] = 'Cada linea de pico representa un pico concreto.';

                    continue;
                }

                if ($loadedPartialUnits === 0 && $loadedQuantity > 0) {
                    $loadedPartialUnits = $unitsPerPeak;
                }

                if ($loadedPartialUnits > $unitsPerPeak) {
                    $errors["lines.$rowKey.loaded_partial_units"] = 'La carga parcial supera las unidades disponibles en el pico seleccionado.';

                    continue;
                }

                $resolvedLines[] = [
                    'line_id' => null,
                    'item_id' => $item->id,
                    'sku' => $item->sku,
                    'description' => $item->description,
                    'stock_pallet_id' => $stockPallet->id,
                    'line_type' => WmsLineType::PEAK,
                    'stock_peak_index' => $stockPeakIndex,
                    'lot' => filled($stockPallet->lot) ? trim((string) $stockPallet->lot) : null,
                    'location_text' => filled($stockPallet->location_text) ? trim((string) $stockPallet->location_text) : null,
                    'units_per_pallet' => max(0, (int) $stockPallet->units_per_pallet),
                    'units_per_peak' => $unitsPerPeak,
                    'loaded_pallets' => 0,
                    'loaded_peaks' => $loadedPartialUnits > 0 ? 1 : 0,
                    'loaded_partial_units' => $loadedPartialUnits,
                    'allocations' => [[
                        'stock_pallet_id' => $stockPallet->id,
                        'units_per_pallet' => max(0, (int) $stockPallet->units_per_pallet),
                        'loaded_pallets' => 0,
                        'loaded_partial_units' => $loadedPartialUnits,
                        'selected_peaks' => $loadedPartialUnits > 0 ? [[
                            'index' => $stockPeakIndex,
                            'units' => $unitsPerPeak,
                        ]] : [],
                        'serial_numbers' => StockSerials::parse($payload['serial_numbers'] ?? null, "lines.$rowKey.serial_numbers"),
                        'logistic_unit_codes' => LogisticUnits::codes($payload['logistic_unit_codes'] ?? null),
                        'lot' => filled($stockPallet->lot) ? trim((string) $stockPallet->lot) : null,
                        'location_text' => filled($stockPallet->location_text) ? trim((string) $stockPallet->location_text) : null,
                    ]],
                    'loading_notes' => $loadingNotes,
                    'remove' => false,
                ];

                continue;
            }

            $unitLine = $lineType === WmsLineType::UNIT;
            if ($unitLine && $item->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Pallets) {
                $errors["lines.$rowKey.line_type"] = 'La referencia se gestiona por palés.';

                continue;
            }

            $loadedPallets = $unitLine ? 0 : max(0, $submittedLoadedPallets ?? $loadedQuantity);
            if ($unitLine && $loadedPartialUnits === 0) {
                $loadedPartialUnits = $loadedQuantity;
            }

            $allowDeficit = $unitLine && $dispatch->client->allowsUnitStockDeficit();
            if ($loadedPartialUnits > 0 && ! $allowDeficit) {
                if (! $stockPallet instanceof StockPallet) {
                    $errors["lines.$rowKey.stock_pallet_id"] = 'Selecciona una partida concreta para cargar unidades parciales.';

                    continue;
                }

                if (! $this->loadingFitsStock($stockPallet, $loadedPallets, $loadedPartialUnits, null, $unitLine)) {
                    $errors["lines.$rowKey.stock_pallet_id"] = 'La carga real supera el stock disponible en la partida seleccionada.';

                    continue;
                }
            }

            $resolvedLines[] = [
                'line_id' => null,
                'item_id' => $item->id,
                'sku' => $item->sku,
                'description' => $item->description,
                'stock_pallet_id' => $stockPallet?->id,
                'line_type' => $lineType,
                'stock_peak_index' => null,
                'lot' => filled($stockPallet?->lot) ? trim((string) $stockPallet->lot) : null,
                'location_text' => filled($stockPallet?->location_text) ? trim((string) $stockPallet?->location_text) : null,
                'units_per_pallet' => $stockPallet instanceof StockPallet
                    ? max(0, (int) $stockPallet->units_per_pallet)
                    : max(0, (int) $item->units_per_pallet),
                'units_per_peak' => null,
                'loaded_pallets' => $loadedPallets,
                'loaded_peaks' => 0,
                'loaded_partial_units' => $loadedPartialUnits,
                'allocations' => $stockPallet instanceof StockPallet ? [[
                    'stock_pallet_id' => $stockPallet->id,
                    'units_per_pallet' => max(0, (int) $stockPallet->units_per_pallet),
                    'loaded_pallets' => $loadedPallets,
                    'loaded_partial_units' => $loadedPartialUnits,
                    'selected_peaks' => [],
                    'serial_numbers' => StockSerials::parse($payload['serial_numbers'] ?? null, "lines.$rowKey.serial_numbers"),
                    'logistic_unit_codes' => LogisticUnits::codes($payload['logistic_unit_codes'] ?? null),
                    'lot' => filled($stockPallet->lot) ? trim((string) $stockPallet->lot) : null,
                    'location_text' => filled($stockPallet->location_text) ? trim((string) $stockPallet->location_text) : null,
                ]] : [],
                'loading_notes' => $loadingNotes,
                'remove' => false,
            ];
        }

        $this->resolvedLines = $resolvedLines;
        $this->resolvedErrors = $errors;

        return $this->resolvedLines;
    }

    /**
     * @return array<string, string>
     */
    private function automaticUnitLines(Collection $group, int $quantity): array
    {
        $group = $group->sortBy('id');
        $remaining = $quantity;
        $amounts = [];

        foreach ($group as $line) {
            $loaded = min($remaining, $line->loadedUnitsTotal());
            $amounts[$line->id] = $loaded;
            $remaining -= $loaded;
        }

        foreach ($group as $line) {
            $additional = min($remaining, max(0, $line->requestedUnitsTotal() - $amounts[$line->id]));
            $amounts[$line->id] += $additional;
            $remaining -= $additional;
        }
        $amounts[$group->last()->id] += $remaining;

        return $group->map(fn (GoodsDispatchLine $line): array => [
            'line_id' => $line->id,
            'item_id' => $line->item_id,
            'line_type' => WmsLineType::UNIT,
            'loaded_pallets' => 0,
            'loaded_partial_units' => $amounts[$line->id],
            'automatic_unit_allocation' => true,
            'loading_notes' => $line->loading_notes,
            'remove' => false,
        ])->values()->all();
    }

    private function resolvedErrors(): array
    {
        if ($this->resolvedErrors !== null) {
            return $this->resolvedErrors;
        }

        $this->validatedLines();

        return $this->resolvedErrors ?? [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $errors
     * @return array<int, array{
     *     stock_pallet_id:int|null,
     *     units_per_pallet:int,
     *     loaded_pallets:int,
     *     loaded_partial_units:int,
     *     selected_peaks:array<int, array{index:int, units:int}>,
     *     lot:string|null,
     *     location_text:string|null
     * }> | null
     */
    private function resolveAllocationsForLine(
        array $payload,
        GoodsDispatchLine $line,
        GoodsDispatch $dispatch,
        string $rowKey,
        array &$errors,
        ?int $submittedLoadedPallets,
        int $loadedQuantity,
        int $loadedPartialUnits,
    ): ?array {
        $rawAllocations = collect(is_array($payload['allocations'] ?? null) ? $payload['allocations'] : [])
            ->filter(fn ($allocation): bool => is_array($allocation))
            ->values();

        if ($rawAllocations->isEmpty()) {
            $rawAllocations = collect([[
                'stock_pallet_id' => $payload['stock_pallet_id'] ?? $line->stock_pallet_id,
                'loaded_pallets' => $line->isPalletLine() ? ($submittedLoadedPallets ?? $loadedQuantity) : 0,
                'loaded_partial_units' => $line->lineType() === WmsLineType::UNIT && ($payload['loaded_partial_units'] ?? null) === null
                    ? $loadedQuantity
                    : $loadedPartialUnits,
                'serial_numbers' => $payload['serial_numbers'] ?? null,
                'logistic_unit_codes' => $payload['logistic_unit_codes'] ?? null,
                'selected_peak_indices' => $line->isPeakLine() && ($payload['stock_peak_index'] ?? $line->stock_peak_index)
                    ? [$payload['stock_peak_index'] ?? $line->stock_peak_index]
                    : [],
            ]]);
        }

        $stockPalletIds = $rawAllocations
            ->pluck('stock_pallet_id')
            ->filter(fn ($stockPalletId): bool => is_numeric((string) $stockPalletId) && (int) $stockPalletId > 0)
            ->map(fn ($stockPalletId): int => (int) $stockPalletId)
            ->unique()
            ->values()
            ->all();

        $stockPallets = StockPallet::query()
            ->where('client_id', $dispatch->client_id)
            ->where('item_id', $line->item_id)
            ->where('active', true)
            ->where('status', StockPallet::STATUS_AVAILABLE)
            ->whereIn('id', $stockPalletIds)
            ->get()
            ->keyBy('id');

        $resolved = [];
        $usedPalletsByStock = [];
        $usedPartialUnitsByStock = [];
        $usedPeakKeys = [];
        $allowDeficit = $line->box_package === null && $line->lineType() === WmsLineType::UNIT && $dispatch->client->allowsUnitStockDeficit();

        foreach ($rawAllocations as $allocationIndex => $allocationPayload) {
            $allocationPayload = is_array($allocationPayload) ? $allocationPayload : [];
            $stockPalletId = is_numeric((string) ($allocationPayload['stock_pallet_id'] ?? null))
                ? (int) $allocationPayload['stock_pallet_id']
                : null;
            $loadedPallets = $line->isPalletLine() && is_numeric((string) ($allocationPayload['loaded_pallets'] ?? null))
                ? max(0, (int) $allocationPayload['loaded_pallets'])
                : 0;
            $manualPartialUnits = is_numeric((string) ($allocationPayload['loaded_partial_units'] ?? null))
                ? max(0, (int) $allocationPayload['loaded_partial_units'])
                : 0;

            $selectedPeakIndices = $this->selectedPeakIndices($allocationPayload);

            if ($selectedPeakIndices !== [] && count($selectedPeakIndices) !== count(array_unique($selectedPeakIndices))) {
                $errors["lines.$rowKey.allocations.$allocationIndex.selected_peak_indices"] = 'No puedes usar el mismo pico dos veces en la misma preparacion.';

                return null;
            }

            if ($stockPalletId === null && $manualPartialUnits > 0 && $allowDeficit
                && $rawAllocations->count() === 1 && $selectedPeakIndices === []
                && blank($allocationPayload['logistic_unit_codes'] ?? null) && blank($allocationPayload['serial_numbers'] ?? null)) {
                return [['stock_pallet_id' => null, 'loaded_pallets' => 0, 'loaded_partial_units' => $manualPartialUnits, 'selected_peaks' => [], 'lot' => $line->lot]];
            }

            if ($stockPalletId === null && ($manualPartialUnits > 0 || $selectedPeakIndices !== [] || filled($allocationPayload['logistic_unit_codes'] ?? null))) {
                $errors["lines.$rowKey.allocations.$allocationIndex.stock_pallet_id"] = 'Selecciona una partida concreta para esta asignacion.';

                return null;
            }

            $stockPallet = $stockPalletId !== null ? $stockPallets->get($stockPalletId) : null;

            if ($stockPalletId !== null && ! $stockPallet instanceof StockPallet) {
                $errors["lines.$rowKey.allocations.$allocationIndex.stock_pallet_id"] = 'La partida seleccionada no coincide con la referencia elegida.';

                return null;
            }

            $expectedLot = LotNormalizer::normalize($line->sourceRequestLine ? $line->sourceRequestLine->lot : $line->lot);
            if ($stockPallet && $line->lineType() === WmsLineType::UNIT
                && $expectedLot !== LotNormalizer::NO_LOT && $stockPallet->lot !== $expectedLot) {
                $errors["lines.$rowKey.allocations.$allocationIndex.stock_pallet_id"] = 'La partida no coincide con el lote solicitado.';

                return null;
            }

            $selectedPeaks = [];
            $selectedPeakUnits = 0;

            foreach ($selectedPeakIndices as $peakIndex) {
                if (! $stockPallet instanceof StockPallet) {
                    $errors["lines.$rowKey.allocations.$allocationIndex.selected_peak_indices"] = 'Selecciona una partida antes de elegir picos.';

                    return null;
                }

                if ($peakIndex < 1 || $peakIndex > StockPallet::MAX_PEAK_COLUMNS) {
                    $errors["lines.$rowKey.allocations.$allocationIndex.selected_peak_indices"] = 'El pico seleccionado no es valido.';

                    return null;
                }

                $peakKey = $stockPallet->id.':'.$peakIndex;

                if (isset($usedPeakKeys[$peakKey])) {
                    $errors["lines.$rowKey.allocations.$allocationIndex.selected_peak_indices"] = 'No puedes usar el mismo pico dos veces en la misma preparacion.';

                    return null;
                }

                $peakUnits = max(0, (int) ($stockPallet->{'peak_'.$peakIndex} ?? 0));

                if ($peakUnits <= 0) {
                    $errors["lines.$rowKey.allocations.$allocationIndex.selected_peak_indices"] = 'El pico seleccionado ya no esta disponible.';

                    return null;
                }

                $usedPeakKeys[$peakKey] = true;
                $selectedPeaks[] = [
                    'index' => $peakIndex,
                    'units' => $peakUnits,
                ];
                $selectedPeakUnits += $peakUnits;
            }

            $allocationPartialUnits = $manualPartialUnits + $selectedPeakUnits;

            if ($loadedPallets <= 0 && $allocationPartialUnits <= 0) {
                continue;
            }

            if ($stockPallet instanceof StockPallet) {
                if ($loadedPallets > 0 && (int) $stockPallet->units_per_pallet <= 0) {
                    $errors["lines.$rowKey.allocations.$allocationIndex.stock_pallet_id"] = 'La partida seleccionada no tiene unidades por pallet reales registradas.';

                    return null;
                }

                $stockId = (int) $stockPallet->id;
                $usedPalletsByStock[$stockId] = ($usedPalletsByStock[$stockId] ?? 0) + $loadedPallets;
                $usedPartialUnitsByStock[$stockId] = ($usedPartialUnitsByStock[$stockId] ?? 0) + $allocationPartialUnits;

                if (! $this->isSentCorrection() && ! $allowDeficit
                    && ! $this->loadingFitsStock($stockPallet, $usedPalletsByStock[$stockId], $usedPartialUnitsByStock[$stockId], null, $line->lineType() === WmsLineType::UNIT)) {
                    $errors["lines.$rowKey.allocations.$allocationIndex.stock_pallet_id"] = 'La carga real supera el stock disponible en la partida seleccionada.';

                    return null;
                }
            }

            $resolved[] = [
                'stock_pallet_id' => $stockPallet?->id,
                'units_per_pallet' => max(0, (int) ($stockPallet?->units_per_pallet ?? 0)),
                'loaded_pallets' => $loadedPallets,
                'loaded_partial_units' => $allocationPartialUnits,
                'selected_peaks' => $selectedPeaks,
                'serial_numbers' => StockSerials::parse($allocationPayload['serial_numbers'] ?? null, "lines.$rowKey.allocations.$allocationIndex.serial_numbers"),
                'logistic_unit_codes' => LogisticUnits::codes($allocationPayload['logistic_unit_codes'] ?? null),
                'lot' => filled($stockPallet?->lot) ? trim((string) $stockPallet->lot) : null,
                'location_text' => filled($stockPallet?->location_text) ? trim((string) $stockPallet?->location_text) : null,
            ];
        }

        if ($resolved === [] && $line->isPeakLine() && $loadedQuantity > 0 && $line->stock_peak_index !== null) {
            $fallbackStock = $line->stockPallet;
            $peakUnits = $fallbackStock instanceof StockPallet
                ? max(0, (int) ($fallbackStock->{'peak_'.$line->stock_peak_index} ?? 0))
                : max(0, (int) ($line->units_per_peak ?? 0));

            if ($fallbackStock instanceof StockPallet && $peakUnits > 0) {
                $resolved[] = [
                    'stock_pallet_id' => $fallbackStock->id,
                    'units_per_pallet' => max(0, (int) $fallbackStock->units_per_pallet),
                    'loaded_pallets' => 0,
                    'loaded_partial_units' => $peakUnits,
                    'serial_numbers' => StockSerials::parse($payload['serial_numbers'] ?? null, "lines.$rowKey.serial_numbers"),
                    'logistic_unit_codes' => LogisticUnits::codes($payload['logistic_unit_codes'] ?? null),
                    'selected_peaks' => [[
                        'index' => (int) $line->stock_peak_index,
                        'units' => $peakUnits,
                    ]],
                    'lot' => filled($fallbackStock->lot) ? trim((string) $fallbackStock->lot) : null,
                    'location_text' => filled($fallbackStock->location_text) ? trim((string) $fallbackStock->location_text) : null,
                ];
            }
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $allocationPayload
     * @return list<int>
     */
    private function selectedPeakIndices(array $allocationPayload): array
    {
        $indices = $allocationPayload['selected_peak_indices'] ?? [];

        if (! is_array($indices)) {
            return [];
        }

        return collect($indices)
            ->filter(fn ($peakIndex): bool => is_numeric((string) $peakIndex))
            ->map(fn ($peakIndex): int => (int) $peakIndex)
            ->filter(fn (int $peakIndex): bool => $peakIndex > 0)
            ->values()
            ->all();
    }

    private function loadingFitsStock(?StockPallet $stockPallet, int $loadedPallets, int $loadedPartialUnits, ?int $preferredPeakIndex, bool $unitLine = false): bool
    {
        if ($loadedPallets <= 0 && $loadedPartialUnits <= 0) {
            return true;
        }

        if (! $stockPallet instanceof StockPallet) {
            return $loadedPartialUnits <= 0;
        }

        if ($unitLine) {
            return $loadedPartialUnits <= (int) $stockPallet->quantity_units;
        }

        $availablePallets = max(0, (int) $stockPallet->full_pallets);

        if ($loadedPallets > $availablePallets) {
            return false;
        }

        $remainingFullPallets = $availablePallets - $loadedPallets;
        $availablePeakUnits = $this->availablePeakUnits($stockPallet, $preferredPeakIndex);
        $unitsPerPallet = max(0, (int) $stockPallet->units_per_pallet);
        $availablePartialUnits = $availablePeakUnits + ($remainingFullPallets * $unitsPerPallet);

        return $loadedPartialUnits <= $availablePartialUnits;
    }

    private function availablePeakUnits(StockPallet $stockPallet, ?int $preferredPeakIndex = null): int
    {
        if ($preferredPeakIndex !== null) {
            return max(0, (int) ($stockPallet->{'peak_'.$preferredPeakIndex} ?? 0));
        }

        $total = 0;

        foreach (range(1, StockPallet::MAX_PEAK_COLUMNS) as $peakIndex) {
            $total += max(0, (int) ($stockPallet->{'peak_'.$peakIndex} ?? 0));
        }

        return $total;
    }

    private function dispatch(): ?GoodsDispatch
    {
        $dispatch = $this->route('goodsDispatch');

        return $dispatch instanceof GoodsDispatch ? $dispatch : null;
    }

    private function isSentCorrection(): bool
    {
        return $this->user()?->isSuperAdmin() === true
            && $this->dispatch()?->status === GoodsDispatch::STATUS_SENT;
    }
}
