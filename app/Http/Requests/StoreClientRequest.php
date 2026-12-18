<?php

namespace App\Http\Requests;

use App\Enums\MerchandiseManagementMode;
use App\Enums\StockRotationPolicy;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessRole(Role::ADMINISTRACION) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['code' => $this->input('client_code')]);
    }

    public function rules(): array
    {
        return [
            ...ClientPreparationRules::fields(),
            'stock_rotation_policy' => ['sometimes', 'nullable', Rule::enum(StockRotationPolicy::class)],
            'merchandise_management_mode' => ['sometimes', 'required', Rule::enum(MerchandiseManagementMode::class)],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique('clients', 'code')],
            'delivery_address' => ['nullable', 'string', 'max:1000'],
            'delivery_postal_code' => ['nullable', 'string', 'max:20'],
            'delivery_city' => ['nullable', 'string', 'max:120'],
            'delivery_province' => ['nullable', 'string', 'max:120'],
            'delivery_country' => ['nullable', 'string', 'max:120'],
            'active' => ['nullable', 'boolean'],
            'show_storage_occupancy_to_client' => ['nullable', 'boolean'],
            'show_stock_total_to_client' => ['nullable', 'boolean'],
            'send_order_preparation_pdf_to_client' => ['nullable', 'boolean'],
            'allow_order_line_required_units' => ['nullable', 'boolean'],
        ];
    }
}
