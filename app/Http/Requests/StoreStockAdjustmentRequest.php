<?php

namespace App\Http\Requests;

use App\Enums\MerchandiseManagementMode;
use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockPallet;
use App\Services\Locations\LocationIntegrityService;
use App\Support\Stock\LotNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStockAdjustmentRequest extends FormRequest
{
    public const ACTION_ADD = 'add';

    public const ACTION_REMOVE = 'remove';

    public const MODE_EXISTING = 'existing';

    public const MODE_NEW = 'new';

    public function authorize(): bool
    {
        return $this->user()?->canAccessRole(Role::SUPERADMIN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'action' => $this->normalizeString($this->input('action')),
            'mode' => $this->normalizeString($this->input('mode')) ?: self::MODE_EXISTING,
            'client_id' => $this->normalizeInteger($this->input('client_id')),
            'item_id' => $this->normalizeInteger($this->input('item_id')),
            'stock_pallet_id' => $this->normalizeInteger($this->input('stock_pallet_id')),
            'location_id' => $this->normalizeInteger($this->input('location_id')),
            'quantity_units' => $this->normalizeInteger($this->input('quantity_units')),
            'full_pallets' => $this->normalizeInteger($this->input('full_pallets')),
            'units_per_pallet' => $this->normalizeInteger($this->input('units_per_pallet')),
            'peak_units' => $this->normalizeInteger($this->input('peak_units')) ?? 0,
            'peaks' => $this->normalizePeaks($this->input('peaks')),
            'lot' => $this->normalizeString($this->input('lot')),
            'status' => $this->normalizeString($this->input('status')) ?: StockPallet::STATUS_AVAILABLE,
            'stock_category' => $this->normalizeString($this->input('stock_category')) ?: StockPallet::CATEGORY_IN_USE,
            'note' => $this->normalizeString($this->input('note')),
        ]);
    }

    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'action' => ['required', Rule::in([self::ACTION_ADD, self::ACTION_REMOVE])],
            'mode' => ['required', Rule::in([self::MODE_EXISTING, self::MODE_NEW])],
            'stock_pallet_id' => ['nullable', 'integer', 'exists:stock_pallets,id'],
            'lot' => ['nullable', 'string', 'max:100'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'status' => ['required', Rule::in(StockPallet::statuses())],
            'stock_category' => ['required', Rule::in(StockPallet::stockCategories())],
            'quantity_units' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'full_pallets' => ['required_without:quantity_units', 'nullable', 'integer', 'min:0', 'max:999999'],
            'units_per_pallet' => ['required_without:quantity_units', 'nullable', 'integer', 'min:1', 'max:999999999'],
            'peak_units' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'peaks' => ['nullable', 'array', 'max:'.StockPallet::MAX_PEAK_COLUMNS],
            'peaks.*' => ['required', 'integer', 'min:1', 'max:999999999'],
            'note' => ['required', 'string', 'max:1000'],
            'confirmed' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirmed.accepted' => 'Debes confirmar la regularizacion manual.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $item = Item::query()->whereKey($this->itemId())->first();

            if (! $item instanceof Item || (int) $item->client_id !== $this->clientId()) {
                $validator->errors()->add('item_id', 'La referencia seleccionada no pertenece al cliente indicado.');
            }

            if ($this->quantityDelta() <= 0) {
                $validator->errors()->add('full_pallets', 'El ajuste debe ser mayor que cero.');
            }

            if ($this->action() === self::ACTION_REMOVE && $this->mode() !== self::MODE_EXISTING) {
                $validator->errors()->add('mode', 'Para quitar stock debes seleccionar una partida existente.');
            }

            if ($this->requiresExistingStock() && $this->stockPalletId() === null) {
                $validator->errors()->add('stock_pallet_id', 'Selecciona la partida concreta que quieres regularizar.');
            }

            $stockPallet = $this->stockPalletId() !== null
                ? StockPallet::query()->whereKey($this->stockPalletId())->first()
                : null;

            if ($this->integer('quantity_units') > 0) {
                if ($item?->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Pallets
                    || $this->fullPallets() > 0 || $this->unitsPerPallet() > 0 || $this->peaks() !== []
                    || ($stockPallet && ! $stockPallet->canSplitLooseUnits())) {
                    $validator->errors()->add('quantity_units', 'El ajuste por unidades requiere una partida de unidades sueltas.');
                }
            }

            if ($stockPallet instanceof StockPallet) {
                if ((int) $stockPallet->client_id !== $this->clientId() || (int) $stockPallet->item_id !== $this->itemId()) {
                    $validator->errors()->add('stock_pallet_id', 'La partida seleccionada no pertenece al cliente y referencia indicados.');
                }

                if (
                    (int) $stockPallet->quantity_units > 0
                    && (int) $stockPallet->units_per_pallet > 0
                    && (int) $stockPallet->units_per_pallet !== $this->unitsPerPallet()
                ) {
                    $validator->errors()->add('units_per_pallet', 'Las unidades por pallet deben coincidir con la partida existente.');
                }

                if ($this->action() === self::ACTION_REMOVE && $this->quantityDelta() > (int) $stockPallet->quantity_units) {
                    $validator->errors()->add('full_pallets', 'No puedes quitar mas stock del disponible en la partida seleccionada.');
                }

                if ($this->action() === self::ACTION_REMOVE) {
                    if ($this->fullPallets() > (int) $stockPallet->full_pallets) {
                        $validator->errors()->add('full_pallets', 'No puedes quitar más palets completos de los disponibles en la partida seleccionada.');
                    }

                    $availablePeaks = $this->peakValuesFor($stockPallet);

                    foreach ($this->peaks() as $peak) {
                        $index = array_search($peak, $availablePeaks, true);

                        if ($index === false) {
                            $validator->errors()->add('peaks', 'Cada pico a quitar debe coincidir con un pico existente en la partida seleccionada.');

                            break;
                        }

                        unset($availablePeaks[$index]);
                    }
                } elseif (count($this->peaks()) + count($this->peakValuesFor($stockPallet)) > StockPallet::MAX_PEAK_COLUMNS) {
                    $validator->errors()->add('peaks', 'La partida no puede tener más de '.StockPallet::MAX_PEAK_COLUMNS.' picos.');
                }
            }

            if ($this->locationId() !== null) {
                $location = Location::query()
                    ->with('warehouse')
                    ->whereKey($this->locationId())
                    ->first();

                if (! $location instanceof Location || ! app(LocationIntegrityService::class)->isLocationCompatibleWithClient($location, $this->clientId())) {
                    $validator->errors()->add('location_id', 'La ubicación debe ser canónica, estar activa y pertenecer a un almacén compatible con el cliente.');

                    return;
                }
            }
        });
    }

    public function action(): string
    {
        return (string) $this->input('action');
    }

    public function mode(): string
    {
        return (string) $this->input('mode');
    }

    public function clientId(): int
    {
        return $this->integer('client_id');
    }

    public function itemId(): int
    {
        return $this->integer('item_id');
    }

    public function stockPalletId(): ?int
    {
        $value = $this->integer('stock_pallet_id');

        return $value > 0 ? $value : null;
    }

    public function locationId(): ?int
    {
        $value = $this->integer('location_id');

        return $value > 0 ? $value : null;
    }

    public function fullPallets(): int
    {
        return $this->integer('full_pallets');
    }

    public function unitsPerPallet(): int
    {
        return $this->integer('units_per_pallet');
    }

    public function peakUnits(): int
    {
        return array_sum($this->peaks());
    }

    /** @return list<int> */
    public function peaks(): array
    {
        return collect($this->input('peaks', []))
            ->map(fn (mixed $peak): int => (int) $peak)
            ->filter(fn (int $peak): bool => $peak > 0)
            ->values()
            ->all();
    }

    public function lot(): string
    {
        return LotNormalizer::normalize($this->input('lot'));
    }

    public function stockStatus(): string
    {
        return (string) $this->input('status');
    }

    public function stockCategory(): string
    {
        return (string) $this->input('stock_category');
    }

    public function note(): ?string
    {
        return $this->normalizeString($this->input('note'));
    }

    public function quantityDelta(): int
    {
        return $this->integer('quantity_units') ?: ($this->fullPallets() * $this->unitsPerPallet()) + $this->peakUnits();
    }

    public function signedQuantityDelta(): int
    {
        return $this->action() === self::ACTION_REMOVE
            ? -1 * $this->quantityDelta()
            : $this->quantityDelta();
    }

    public function requiresExistingStock(): bool
    {
        return $this->action() === self::ACTION_REMOVE || $this->mode() === self::MODE_EXISTING;
    }

    private function normalizeInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function normalizeString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** @return array<int, int|null> */
    private function normalizePeaks(mixed $peaks): array
    {
        $normalized = collect(is_array($peaks) ? $peaks : [])
            ->filter(fn (mixed $peak): bool => $peak !== null && $peak !== '')
            ->map(fn (mixed $peak): ?int => is_numeric($peak) ? (int) $peak : null)
            ->values()
            ->all();

        if ($normalized === [] && $this->integer('peak_units') > 0) {
            return [$this->integer('peak_units')];
        }

        return $normalized;
    }

    /** @return list<int> */
    private function peakValuesFor(StockPallet $stockPallet): array
    {
        return collect(range(1, StockPallet::MAX_PEAK_COLUMNS))
            ->map(fn (int $index): int => (int) ($stockPallet->{'peak_'.$index} ?? 0))
            ->filter(fn (int $peak): bool => $peak > 0)
            ->values()
            ->all();
    }
}
