<?php

namespace App\Http\Requests;

use App\Models\Location;
use App\Models\Role;
use App\Services\Locations\LocationCatalogService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessRole(Role::ALMACEN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $catalog = app(LocationCatalogService::class);
        $type = $catalog->normalizeType($this->input('type'));

        $this->merge([
            'type' => $type,
            'code' => $catalog->normalizeCode($type, $this->input('code')),
            'name' => $this->normalizeNullableText($this->input('name')),
            'zone' => $this->normalizeNullableText($this->input('zone')),
            'aisle' => $this->normalizeNullableText($this->input('aisle')),
            'rack' => $this->normalizeNullableText($this->input('rack')),
            'level' => $this->normalizeNullableText($this->input('level')),
            'position' => $this->normalizeNullableText($this->input('position')),
        ]);
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'type' => ['required', 'string'],
            'code' => ['required', 'string', 'max:80'],
            'name' => ['nullable', 'string', 'max:255'],
            'zone' => ['nullable', 'string', 'max:50'],
            'aisle' => ['nullable', 'string', 'max:50'],
            'rack' => ['nullable', 'string', 'max:50'],
            'level' => ['nullable', 'string', 'max:50'],
            'position' => ['nullable', 'string', 'max:50'],
            'active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $location = $this->route('location');

            $exists = Location::query()->catalog()
                ->where('warehouse_id', $this->integer('warehouse_id'))
                ->where('code', (string) $this->string('code'))
                ->when($location instanceof Location, fn ($query) => $query->whereKeyNot($location->getKey()))
                ->exists();

            if ($exists) {
                $validator->errors()->add('code', 'La ubicacion ya existe en este almacen.');
            }
        });
    }

    private function normalizeNullableText(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }
}
