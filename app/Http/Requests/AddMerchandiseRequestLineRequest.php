<?php

namespace App\Http\Requests;

use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Services\MerchandiseRequests\OrderStockSelection;
use App\Support\WmsLineType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AddMerchandiseRequestLineRequest extends FormRequest
{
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
        return $this->user()?->canAccessRole(Role::ALMACEN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $submittedLines = $this->input('lines');

        if (! is_array($submittedLines)) {
            $submittedLines = [];
        }

        $this->merge([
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
                        'stock_lot' => $payload['stock_lot'] ?? null,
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

    public function rules(): array
    {
        return [
            'lines' => ['required', 'array'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.line_type' => ['required', 'string'],
            'lines.*.box_name' => ['nullable', 'string', 'max:80'],
            'lines.*.box_factor' => ['nullable', 'integer', 'min:1'],
            'lines.*.stock_pallet_id' => ['nullable', 'integer'],
            'lines.*.stock_lot' => ['nullable', 'string', 'max:255'],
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
            $lines = $this->validatedLines();

            if ($lines === []) {
                $validator->errors()->add('lines', 'Debes seleccionar al menos una linea valida con pallets o picos.');
            }

            foreach ($this->resolvedErrors() as $field => $message) {
                $validator->errors()->add($field, $message);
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

        $resolved = app(OrderStockSelection::class)->resolve(
            $this->merchandiseRequestClientId(), $this->input('lines', []), $this->allowsRequiredUnits(),
        );
        $this->resolvedLines = $resolved['lines'];
        $this->resolvedErrors = $resolved['errors'];

        return $this->resolvedLines;
    }

    private function merchandiseRequestClientId(): int
    {
        $merchandiseRequest = $this->route('merchandiseRequest');

        return $merchandiseRequest instanceof MerchandiseRequest
            ? (int) $merchandiseRequest->client_id
            : 0;
    }

    public function allowsRequiredUnits(): bool
    {
        $merchandiseRequest = $this->route('merchandiseRequest');

        return $merchandiseRequest instanceof MerchandiseRequest
            && (bool) $merchandiseRequest->client?->allow_order_line_required_units;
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
}
