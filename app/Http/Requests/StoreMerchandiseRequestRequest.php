<?php

namespace App\Http\Requests;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\Client;
use App\Models\Role;
use App\Support\Stock\StockLinePayloadResolver;
use App\Support\WmsLineType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMerchandiseRequestRequest extends FormRequest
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
     *     destination_location:string|null,
     *     location_text:string|null,
     *     units_per_pallet:int,
     *     units_per_peak:int|null,
     *     requested_pallets:int,
     *     requested_peaks:int,
     *     requested_units:int,
     *     required_units:int|null,
     *     fill_truck:bool
     * }> | null
     */
    private ?array $resolvedLines = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $resolvedErrors = null;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if ($user->hasRole(Role::CLIENTE)) {
            return $user->client_id !== null;
        }

        return $user->canAccessRole(Role::ALMACEN);
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();
        $clientId = $user?->hasRole(Role::CLIENTE) ? $user->client_id : $this->input('client_id');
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
            'camion_propio' => $this->boolean('camion_propio'),
            'delivery_address_override' => $this->boolean('delivery_address_override'),
            'delivery_address_text' => trim((string) $this->input('delivery_address_text')) ?: null,
            'service_level' => trim((string) $this->input('service_level')) ?: null,
            'client_id' => $clientId === '' ? null : $clientId,
            'submit_action' => $this->input('submit_action') === 'draft' ? 'draft' : 'submit',
            'lines' => collect($submittedLines)
                ->map(function ($payload) {
                    if (! is_array($payload)) {
                        return [];
                    }

                    return [
                        'item_id' => $payload['item_id'] ?? null,
                        'line_type' => $payload['line_type'] ?? WmsLineType::PALLET,
                        'box_name' => $payload['box_name'] ?? null,
                        'box_factor' => $payload['box_factor'] ?? null,
                        'stock_pallet_id' => $payload['stock_pallet_id'] ?? null,
                        'stock_peak_index' => $payload['stock_peak_index'] ?? null,
                        'quantity' => ($payload['quantity'] ?? '') === '' ? null : ($payload['quantity'] ?? null),
                        'destination_location' => trim((string) ($payload['destination_location'] ?? '')) !== ''
                            ? trim((string) $payload['destination_location'])
                            : null,
                        'required_units' => ($payload['required_units'] ?? '') === '' ? null : ($payload['required_units'] ?? null),
                        'fill_truck' => filter_var($payload['fill_truck'] ?? false, FILTER_VALIDATE_BOOL),
                    ];
                })
                ->all(),
        ]);
    }

    public function draftAttributes(): array
    {
        return [
            'service_level' => $this->input('service_level'),
            'camion_propio' => $this->boolean('camion_propio'),
            'delivery_address_override' => $this->boolean('delivery_address_override'),
            'delivery_address_text' => $this->input('delivery_address_text'),
            'notes' => $this->input('notes'),
        ];
    }

    public function rules(): array
    {
        return [
            'client_id' => [
                Rule::requiredIf(fn (): bool => (bool) $this->user()?->canAccessRole(Role::ALMACEN) && ! $this->user()?->hasRole(Role::CLIENTE)),
                'nullable',
                'integer',
                Rule::exists('clients', 'id')->where('active', true),
            ],
            'submit_action' => ['required', 'string', 'in:draft,submit'],
            'service_level' => [
                Rule::requiredIf(fn (): bool => ! $this->isDraftSubmission()),
                'nullable',
                Rule::enum(MerchandiseRequestServiceLevel::class),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => [Rule::requiredIf(fn (): bool => ! $this->isDraftSubmission()), 'array'],
            'camion_propio' => ['boolean'],
            'delivery_address_override' => ['boolean'],
            'delivery_address_text' => ['nullable', 'string', 'max:2000'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.line_type' => ['required', 'string'],
            'lines.*.box_name' => ['nullable', 'string', 'max:80'],
            'lines.*.box_factor' => ['nullable', 'integer', 'min:1'],
            'lines.*.stock_pallet_id' => ['nullable', 'integer'],
            'lines.*.stock_peak_index' => ['nullable', 'integer', 'min:1'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0'],
            'lines.*.destination_location' => ['nullable', 'string', 'max:255'],
            'lines.*.fill_truck' => ['boolean'],
            'lines.*.required_units' => $this->allowsRequiredUnits()
                ? ['nullable', 'integer', 'min:1', 'max:9223372036854775807']
                : ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->mirrorLegacyValidationErrors($validator);
            $lines = $this->validatedLines();

            foreach ($this->resolvedErrors() as $field => $message) {
                $validator->errors()->add($field, $message);
                $this->addLegacyQuantitiesError($validator, $message, $field);
            }

            if ($lines === [] && ! $this->isDraftSubmission()) {
                $message = 'Debes seleccionar al menos una linea valida con pallets o picos.';
                $validator->errors()->add('lines', $message);
                $this->addLegacyQuantitiesError($validator, $message);

                return;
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
     *     destination_location:string|null,
     *     location_text:string|null,
     *     units_per_pallet:int,
     *     units_per_peak:int|null,
     *     requested_pallets:int,
     *     requested_peaks:int,
     *     requested_units:int,
     *     required_units:int|null,
     *     fill_truck:bool
     * }>
     */
    public function validatedLines(): array
    {
        if ($this->resolvedLines !== null) {
            return $this->resolvedLines;
        }

        /** @var StockLinePayloadResolver $resolver */
        $resolver = app(StockLinePayloadResolver::class);
        $resolved = $resolver->resolve($this->effectiveClientId(), $this->input('lines', []), true, true, forOrder: true, includeBoxes: true);

        $submittedLines = collect($this->input('lines', []))->values();
        $this->resolvedLines = collect($resolved['lines'])
            ->map(function (array $line, int $index) use ($submittedLines): array {
                $line['destination_location'] = $submittedLines->get($index)['destination_location'] ?? null;
                $line['required_units'] = $this->allowsRequiredUnits()
                    ? ($submittedLines->get($index)['required_units'] ?? null)
                    : null;
                $line['fill_truck'] = filter_var($submittedLines->get($index)['fill_truck'] ?? false, FILTER_VALIDATE_BOOL);

                return $line;
            })
            ->all();
        $this->resolvedErrors = $resolved['errors'];

        return $this->resolvedLines;
    }

    public function effectiveClientId(): int
    {
        $user = $this->user();

        return $user?->hasRole(Role::CLIENTE) ? (int) $user->client_id : (int) $this->input('client_id');
    }

    public function allowsRequiredUnits(): bool
    {
        $clientId = $this->effectiveClientId();

        if ($clientId <= 0) {
            return false;
        }

        return (bool) Client::query()
            ->whereKey($clientId)
            ->value('allow_order_line_required_units');
    }

    public function isDraftSubmission(): bool
    {
        return $this->input('submit_action') === 'draft';
    }

    public function messages(): array
    {
        return [
            'service_level.required' => 'Selecciona si necesitas el pedido para hoy o por el cauce normal.',
            'service_level.enum' => 'Selecciona un plazo de servicio válido.',
        ];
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
}
