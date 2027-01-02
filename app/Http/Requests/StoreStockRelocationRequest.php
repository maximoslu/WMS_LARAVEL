<?php

namespace App\Http\Requests;

use App\Models\Location;
use App\Models\Role;
use App\Models\StockPallet;
use App\Services\Locations\LocationIntegrityService;
use App\Support\Locations\LocationCode;
use App\Support\OperatorAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreStockRelocationRequest extends FormRequest
{
    public const MODE_SPLIT = 'split';

    public const MODE_WHOLE = 'whole';

    public const MAX_DESTINATIONS = 50;

    public function authorize(): bool
    {
        return $this->user()?->canAccessRole(Role::ALMACEN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $allocations = collect(is_array($this->input('allocations')) ? $this->input('allocations') : [])
            ->map(fn (mixed $allocation): array => [
                'location_id' => $this->normalizeInteger(is_array($allocation) ? ($allocation['location_id'] ?? null) : null),
                'pallets' => $this->normalizeInteger(is_array($allocation) ? ($allocation['pallets'] ?? null) : null),
                'units' => $this->normalizeInteger(is_array($allocation) ? ($allocation['units'] ?? null) : null),
                'serial_numbers' => is_array($allocation) ? ($allocation['serial_numbers'] ?? null) : null,
                'logistic_unit_codes' => is_array($allocation) ? ($allocation['logistic_unit_codes'] ?? null) : null,
            ])
            ->filter(fn (array $allocation): bool => $allocation['location_id'] !== null || $allocation['pallets'] !== null || $allocation['units'] !== null)
            ->values()
            ->all();
        $mode = $this->input('relocation_mode');

        if ($mode === null || $mode === '') {
            $mode = $allocations !== [] ? self::MODE_SPLIT : self::MODE_WHOLE;
        }

        $this->merge([
            'client_id' => $this->normalizeInteger($this->input('client_id')),
            'item_id' => $this->normalizeInteger($this->input('item_id')),
            'stock_pallet_id' => $this->normalizeInteger($this->input('stock_pallet_id')),
            'destination_location_id' => $this->normalizeInteger($this->input('destination_location_id')),
            'relocation_mode' => $mode,
            'allocations' => $allocations,
        ]);
    }

    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'stock_pallet_id' => ['required', 'integer', 'exists:stock_pallets,id'],
            'location_state' => ['nullable', 'in:unlocated'],
            'origin_warehouse_id' => ['nullable', 'integer', 'min:1'],
            'relocation_mode' => ['required', 'in:'.implode(',', [self::MODE_SPLIT, self::MODE_WHOLE])],
            'destination_location_id' => ['exclude_unless:relocation_mode,'.self::MODE_WHOLE, 'required', 'integer', 'exists:locations,id'],
            'allocations' => ['exclude_unless:relocation_mode,'.self::MODE_SPLIT, 'required', 'array', 'min:1', 'max:'.self::MAX_DESTINATIONS],
            'allocations.*.location_id' => ['required', 'integer', 'distinct', 'exists:locations,id'],
            'allocations.*.pallets' => ['nullable', 'required_without:allocations.*.units', 'integer', 'min:1'],
            'allocations.*.units' => ['nullable', 'required_without:allocations.*.pallets', 'integer', 'min:1'],
            'allocations.*.serial_numbers' => ['nullable', 'string', 'max:120000'],
            'allocations.*.logistic_unit_codes' => ['nullable', 'string', 'max:6000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $clientId = $this->integer('client_id');
            $itemId = $this->integer('item_id');
            $stockPallet = StockPallet::query()
                ->with(['item', 'location.warehouse'])
                ->whereKey($this->integer('stock_pallet_id'))
                ->first();
            if (! $stockPallet instanceof StockPallet) {
                return;
            }
            OperatorAccess::authorizeStock($this->user(), $stockPallet);

            if ((int) $stockPallet->client_id !== $clientId || (int) $stockPallet->item_id !== $itemId) {
                $validator->errors()->add('stock_pallet_id', 'La partida seleccionada no pertenece al cliente y referencia indicados.');
            }

            if (! (bool) $stockPallet->active || ! $this->hasPhysicalStock($stockPallet)) {
                $validator->errors()->add('stock_pallet_id', 'La partida seleccionada no tiene stock fisico activo para reubicar.');
            }

            if ($this->isSplit()) {
                if ($this->user()->isWarehouseOperator()) {
                    foreach (Location::query()->whereIn('id', array_column($this->allocations(), 'location_id'))->get() as $location) {
                        OperatorAccess::authorizeStock($this->user(), $stockPallet, (int) $location->warehouse_id);
                    }
                }
                $this->validateSplit($validator, $stockPallet, $clientId);

                return;
            }

            $destination = Location::query()
                ->with('warehouse')
                ->whereKey($this->integer('destination_location_id'))
                ->first();

            if (! $destination instanceof Location) {
                return;
            }
            OperatorAccess::authorizeStock($this->user(), $stockPallet, (int) $destination->warehouse_id);

            if (! app(LocationIntegrityService::class)->isLocationCompatibleWithClient($destination, $clientId)) {
                $validator->errors()->add('destination_location_id', 'La ubicación destino debe ser canónica, estar activa y pertenecer a un almacén compatible con el cliente.');

                return;
            }

            if ((int) $stockPallet->location_id === (int) $destination->id) {
                $validator->errors()->add('destination_location_id', 'La ubicacion destino debe ser distinta de la ubicacion actual.');
            }

            if (
                $stockPallet->location instanceof Location
                && (int) $stockPallet->location->warehouse_id === (int) $destination->warehouse_id
                && LocationCode::normalize($stockPallet->location->code) === LocationCode::normalize($destination->code)
            ) {
                $validator->errors()->add('destination_location_id', 'La ubicacion destino debe ser distinta de la ubicacion actual.');
            }
        });
    }

    public function clientId(): int
    {
        return $this->integer('client_id');
    }

    public function itemId(): int
    {
        return $this->integer('item_id');
    }

    public function stockPalletId(): int
    {
        return $this->integer('stock_pallet_id');
    }

    public function destinationLocationId(): int
    {
        return $this->integer('destination_location_id');
    }

    public function isSplit(): bool
    {
        return $this->input('relocation_mode') === self::MODE_SPLIT;
    }

    /** @return list<array{location_id: int, pallets: int, units: int, serial_numbers: string|null, logistic_unit_codes: string|null}> */
    public function allocations(): array
    {
        return collect($this->input('allocations', []))
            ->map(fn (array $allocation): array => [
                'location_id' => (int) $allocation['location_id'],
                'pallets' => (int) ($allocation['pallets'] ?? 0),
                'units' => (int) ($allocation['units'] ?? 0),
                'serial_numbers' => $allocation['serial_numbers'] ?? null,
                'logistic_unit_codes' => $allocation['logistic_unit_codes'] ?? null,
            ])
            ->values()
            ->all();
    }

    private function validateSplit(Validator $validator, StockPallet $stockPallet, int $clientId): void
    {
        $loose = $stockPallet->canSplitLooseUnits();
        if (! $loose && ((int) $stockPallet->units_per_pallet <= 0 || (int) $stockPallet->full_pallets <= 0)) {
            $validator->errors()->add('allocations', 'La partida seleccionada no tiene palets completos divisibles para repartir.');

            return;
        }

        $allocations = collect($this->allocations());
        if ($allocations->contains(fn (array $allocation) => $loose ? $allocation['pallets'] > 0 : $allocation['units'] > 0)) {
            $validator->errors()->add('allocations', 'La cantidad debe corresponder al tipo de partida seleccionada.');

            return;
        }

        if ($loose && $allocations->sum('units') > (int) $stockPallet->quantity_units) {
            $validator->errors()->add('allocations', 'Las unidades solicitadas superan el stock de la partida.');
        }

        $requestedPallets = $allocations->sum('pallets');

        if ($requestedPallets > (int) $stockPallet->full_pallets) {
            $validator->errors()->add(
                'allocations',
                'No puedes reubicar mas de '.(int) $stockPallet->full_pallets.' palets completos de esta partida.',
            );
        }

        $locations = Location::query()
            ->with('warehouse')
            ->whereIn('id', collect($this->allocations())->pluck('location_id'))
            ->get()
            ->keyBy('id');

        foreach ($this->allocations() as $index => $allocation) {
            $errorKey = "allocations.{$index}.location_id";
            $destination = $locations->get($allocation['location_id']);

            if (! $destination instanceof Location) {
                continue;
            }

            if (! app(LocationIntegrityService::class)->isLocationCompatibleWithClient($destination, $clientId)) {
                $validator->errors()->add($errorKey, 'La ubicación destino debe ser canónica, estar activa y pertenecer a un almacén compatible con el cliente.');

                continue;
            }

            if ((int) $stockPallet->location_id === (int) $destination->id) {
                $validator->errors()->add($errorKey, 'No añadas la ubicación actual: los palets no repartidos ya permanecen en ella.');

                continue;
            }

            if (
                $stockPallet->location instanceof Location
                && (int) $stockPallet->location->warehouse_id === (int) $destination->warehouse_id
                && LocationCode::normalize($stockPallet->location->code) === LocationCode::normalize($destination->code)
            ) {
                $validator->errors()->add($errorKey, 'No añadas la ubicación actual: los palets no repartidos ya permanecen en ella.');
            }
        }
    }

    private function normalizeInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function hasPhysicalStock(StockPallet $stockPallet): bool
    {
        $peakTotal = array_sum($stockPallet->peakPositions());

        return (int) $stockPallet->quantity_units > 0
            || (int) $stockPallet->full_pallets > 0
            || (float) ($stockPallet->warehouse_pallets ?? 0) > 0.0
            || $peakTotal > 0;
    }
}
