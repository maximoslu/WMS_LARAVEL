<?php

namespace App\Http\Requests;

use App\Models\Client;
use App\Models\Role;
use App\Support\Stock\StockLinePayloadResolver;
use App\Support\WmsLineType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreGoodsDispatchRequest extends FormRequest
{
    /**
     * @var array<int, int|string>
     */
    private array $legacyQuantityKeys = [];

    /**
     * @var array<int, array{
     *     item_id:int,
     *     sku:string,
     *     description:string,
     *     stock_pallet_id:int|null,
     *     line_type:string,
     *     stock_peak_index:int|null,
     *     lot:string|null,
     *     location_text:string|null,
     *     units_per_pallet:int,
     *     units_per_peak:int|null,
     *     requested_pallets:int,
     *     requested_peaks:int,
     *     requested_units:int
     * }> | null
     */
    private ?array $resolvedLines = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $resolvedErrors = null;

    public function authorize(): bool
    {
        return $this->user()?->canAccessRole(Role::ALMACEN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $submittedLines = $this->input('lines');

        if (! is_array($submittedLines)) {
            $submittedLines = collect($this->input('quantities', []))
                ->map(function ($value, $itemId) {
                    $this->legacyQuantityKeys[] = $itemId;

                    return [
                        'item_id' => $itemId,
                        'line_type' => WmsLineType::PALLET,
                        'quantity' => $value,
                    ];
                })
                ->values()
                ->all();
        }

        $this->merge([
            'camion_propio' => $this->has('camion_propio')
                ? $this->boolean('camion_propio')
                : true,
            'delivery_address_override' => $this->boolean('delivery_address_override'),
            'delivery_address_text' => trim((string) $this->input('delivery_address_text')) ?: null,
            'lines' => collect($submittedLines)
                ->map(function ($payload) {
                    if (! is_array($payload)) {
                        return [];
                    }

                    return [
                        'item_id' => $payload['item_id'] ?? null,
                        'line_type' => $payload['line_type'] ?? WmsLineType::PALLET,
                        'box_name' => $payload['box_name'] ?? null,
                        'stock_pallet_id' => $payload['stock_pallet_id'] ?? null,
                        'stock_peak_index' => $payload['stock_peak_index'] ?? null,
                        'quantity' => ($payload['quantity'] ?? '') === '' ? null : ($payload['quantity'] ?? null),
                    ];
                })
                ->all(),
        ]);
    }

    public function rules(): array
    {
        return [
            'client_id' => ['required', 'exists:clients,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'camion_propio' => ['boolean'],
            'transport_mode' => [$this->has('transport_mode') ? 'required' : 'nullable', 'in:monge,subcontracted,client,agency'],
            'transport' => ['sometimes', 'array:tractor_plate,trailer_plate,carrier_name,carrier_tax_id'],
            'delivery_address_override' => ['boolean'],
            'delivery_address_text' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.line_type' => ['required', 'string'],
            'lines.*.box_name' => ['nullable', 'string', 'max:80'],
            'lines.*.stock_pallet_id' => ['nullable', 'integer'],
            'lines.*.stock_peak_index' => ['nullable', 'integer', 'min:1'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->mirrorLegacyValidationErrors($validator);
            $clientId = $this->integer('client_id');
            $clientExists = Client::query()->whereKey($clientId)->exists();

            if (! $clientExists) {
                if ($this->has('quantities') && $this->validatedLegacyLineCount() === 0) {
                    $validator->errors()->add('quantities', 'Debes anadir al menos una linea valida a la salida.');
                }

                return;
            }

            $lines = $this->validatedLines();

            if ($lines === []) {
                $message = 'Debes anadir al menos una linea valida a la salida.';
                $validator->errors()->add('lines', $message);
                $this->addLegacyQuantitiesError($validator, $message);
            }

            foreach ($this->resolvedErrors() as $field => $message) {
                $validator->errors()->add($field, $message);
                $this->addLegacyQuantitiesError($validator, $message, $field);
            }

            if ($this->boolean('delivery_address_override') && blank($this->input('delivery_address_text'))) {
                $validator->errors()->add('delivery_address_text', 'Indica una dirección de entrega alternativa o desmarca la opción.');
            }
        });
    }

    /**
     * @return array<int, array{
     *     item_id:int,
     *     sku:string,
     *     description:string,
     *     stock_pallet_id:int|null,
     *     line_type:string,
     *     stock_peak_index:int|null,
     *     lot:string|null,
     *     location_text:string|null,
     *     units_per_pallet:int,
     *     units_per_peak:int|null,
     *     requested_pallets:int,
     *     requested_peaks:int,
     *     requested_units:int
     * }>
     */
    public function validatedLines(): array
    {
        if ($this->resolvedLines !== null) {
            return $this->resolvedLines;
        }

        /** @var StockLinePayloadResolver $resolver */
        $resolver = app(StockLinePayloadResolver::class);
        $resolved = $resolver->resolve($this->integer('client_id'), $this->input('lines', []), includeBoxes: true);

        $this->resolvedLines = $resolved['lines'];
        $this->resolvedErrors = $resolved['errors'];

        return $this->resolvedLines;
    }

    /**
     * @return array<string, string>
     */
    private function resolvedErrors(): array
    {
        if ($this->resolvedErrors !== null) {
            return $this->resolvedErrors;
        }

        $this->validatedLines();

        return $this->resolvedErrors ?? [];
    }

    private function addLegacyQuantitiesError(Validator $validator, string $message, ?string $field = null): void
    {
        if ($this->legacyQuantityKeys === []) {
            return;
        }

        if ($field === null || $field === 'lines') {
            $validator->errors()->add('quantities', $message);

            return;
        }

        if (preg_match('/^lines\.(\d+)\./', $field, $matches) !== 1) {
            return;
        }

        $legacyKey = $this->legacyQuantityKeys[(int) $matches[1]] ?? null;

        if ($legacyKey === null) {
            $validator->errors()->add('quantities', $message);

            return;
        }

        $validator->errors()->add('quantities.'.$legacyKey, $message);
    }

    private function mirrorLegacyValidationErrors(Validator $validator): void
    {
        if ($this->legacyQuantityKeys === []) {
            return;
        }

        foreach ($validator->errors()->getMessages() as $field => $messages) {
            if (! str_starts_with($field, 'lines.')) {
                continue;
            }

            foreach ($messages as $message) {
                $this->addLegacyQuantitiesError($validator, $message, $field);
            }
        }
    }

    private function validatedLegacyLineCount(): int
    {
        return collect($this->input('lines', []))
            ->filter(fn ($payload) => is_array($payload) && is_numeric((string) ($payload['quantity'] ?? null)) && (int) $payload['quantity'] > 0)
            ->count();
    }
}
