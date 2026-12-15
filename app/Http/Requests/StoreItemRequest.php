<?php

namespace App\Http\Requests;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\Item;
use App\Models\ItemCode;
use App\Models\Role;
use App\Services\Locations\LocationIntegrityService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->canAccessRole(Role::ALMACEN) ?? false)
            && (! $this->exists('merchandise_management_mode') || $this->user()->canAccessRole(Role::ADMINISTRACION));
    }

    protected function prepareForValidation(): void
    {
        $sku = $this->input('sku');
        $this->merge([
            'sku' => is_string($sku) ? mb_strtoupper(trim($sku)) : $sku,
            'status' => $this->input('status', Item::STATUS_ACTIVE),
            'default_location_id' => $this->input('default_location_id'),
        ]);

        if ($this->boolean('item_catalog_form')) {
            $this->mergeIfMissing(['codes' => [], 'catalog.packages' => []]);
        }
    }

    public function rules(): array
    {
        $count = ['nullable', 'integer', 'min:1', 'max:2147483647'];
        $measurement = ['nullable', 'numeric', 'min:0.001', 'max:999999', 'decimal:0,3'];
        $name = ['nullable', 'string', 'max:80'];

        return [
            'client_id' => ['required', 'exists:clients,id'],
            'sku' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
            'merchandise_management_mode' => ['sometimes', 'nullable', Rule::enum(MerchandiseManagementMode::class)],
            'units_per_pallet' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'status' => ['required', Rule::in(Item::statuses())],
            'default_location_id' => ['nullable', 'exists:locations,id'],
            'catalog' => ['sometimes', 'array:packages,net_weight_kg,gross_weight_kg,length_mm,width_mm,height_mm,family,requirements,shelf_life'],
            'catalog.shelf_life' => ['sometimes', 'array:expiry,expiry_min_days,best_before,best_before_min_days,serial'],
            'catalog.shelf_life.serial' => ['sometimes', 'in:off,optional,required'],
            'catalog.shelf_life.expiry' => ['sometimes', 'in:off,optional,required'],
            'catalog.shelf_life.best_before' => ['sometimes', 'in:off,optional,required'],
            'catalog.shelf_life.expiry_min_days' => ['nullable', 'integer', 'min:0', 'max:36500'],
            'catalog.shelf_life.best_before_min_days' => ['nullable', 'integer', 'min:0', 'max:36500'],
            'catalog.net_weight_kg' => $measurement,
            'catalog.gross_weight_kg' => $measurement,
            'catalog.length_mm' => $measurement,
            'catalog.width_mm' => $measurement,
            'catalog.height_mm' => $measurement,
            'catalog.family' => ['nullable', 'string', 'max:120'],
            'catalog.requirements' => ['nullable', 'string', 'max:2000'],
            'catalog.packages' => ['sometimes', 'array', 'max:30'],
            'catalog.packages.*' => ['array:name,units_per_box,boxes_per_pallet,units_per_pallet'],
            'catalog.packages.*.name' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'catalog.packages.*.units_per_box' => $count,
            'catalog.packages.*.boxes_per_pallet' => $count,
            'catalog.packages.*.units_per_pallet' => $count,
            'codes' => ['sometimes', 'array', 'max:100'],
            'codes.*' => ['array:value,kind,variant,packaging'],
            'codes.*.value' => ['required', 'string', 'max:100', 'distinct:ignore_case', 'not_regex:/\p{C}/u'],
            'codes.*.kind' => ['required', Rule::in(array_keys(ItemCode::KINDS))],
            'codes.*.variant' => $name,
            'codes.*.packaging' => $name,
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $client = Client::query()->findOrFail($this->integer('client_id'));
            $item = $this->route('item');
            $override = $this->exists('merchandise_management_mode')
                ? MerchandiseManagementMode::tryFrom((string) $this->input('merchandise_management_mode'))
                : $item?->merchandise_management_mode;

            $mode = $override ?? $client->merchandiseManagementModeForSku((string) $this->input('sku'));
            if ($mode === MerchandiseManagementMode::Pallets && ! $this->filled('units_per_pallet')) {
                $validator->errors()->add('units_per_pallet', 'Indica las unidades por palé.');
            }

            $locationId = $this->integer('default_location_id');
            if ($locationId > 0 && ! app(LocationIntegrityService::class)->isLocationCompatibleWithClient($locationId, $this->integer('client_id'))) {
                $validator->errors()->add('default_location_id', 'La ubicación por defecto debe pertenecer a un almacén compatible con el cliente.');
            }

            $catalog = $this->input('catalog', []);
            foreach ($catalog['packages'] ?? [] as $index => $package) {
                $unitsPerBox = $package['units_per_box'] ?? null;
                $boxesPerPallet = $package['boxes_per_pallet'] ?? null;
                $unitsPerPallet = $package['units_per_pallet'] ?? null;
                if ($unitsPerBox === null || $boxesPerPallet === null) {
                    continue;
                }

                $product = (int) $unitsPerBox * (int) $boxesPerPallet;
                if ($product > 2147483647 || ($unitsPerPallet !== null && (int) $unitsPerPallet !== $product)) {
                    $validator->errors()->add("catalog.packages.$index.units_per_pallet", 'Las unidades por palé deben coincidir con las unidades por caja multiplicadas por las cajas por palé.');
                }
            }

            foreach ($this->input('codes', []) as $index => $code) {
                if ($code['kind'] === 'ean' && ! ItemCode::validEan($code['value'])) {
                    $validator->errors()->add("codes.$index.value", 'Introduce un EAN-8 o EAN-13 válido, incluido el dígito de control.');
                }
            }
        });
    }

    public function attributes(): array
    {
        return [
            'catalog.packages.*.name' => 'nombre de embalaje',
            'codes.*.value' => 'código',
            'codes.*.kind' => 'tipo de código',
        ];
    }
}
