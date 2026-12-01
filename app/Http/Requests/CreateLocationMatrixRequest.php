<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CreateLocationMatrixRequest extends FormRequest
{
    public const MAX_LOCATIONS = 1000;

    public function authorize(): bool
    {
        return $this->user()?->canAccessRole(Role::ALMACEN) === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'warehouse_id' => $this->normalizeNullableInteger($this->input('warehouse_id')),
            'prefix' => mb_strtoupper(trim((string) $this->input('prefix'))),
            'module_from' => $this->normalizeNullableInteger($this->input('module_from')),
            'module_to' => $this->normalizeNullableInteger($this->input('module_to')),
            'levels' => $this->normalizeLevels($this->input('levels')),
        ]);
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'prefix' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/'],
            'module_from' => ['required', 'integer', 'min:1', 'max:99999'],
            'module_to' => ['required', 'integer', 'min:1', 'max:99999'],
            'levels' => ['required', 'array', 'min:1', 'max:50'],
            'levels.*' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/', 'distinct'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->moduleFrom() > $this->moduleTo()) {
                $validator->errors()->add('module_to', 'El modulo final debe ser mayor o igual que el inicial.');

                return;
            }

            if ($this->locationCount() > self::MAX_LOCATIONS) {
                $validator->errors()->add('levels', 'La matriz no puede superar '.self::MAX_LOCATIONS.' ubicaciones.');

                return;
            }

            foreach ($this->levels() as $level) {
                $code = $this->prefix().'-'.$this->moduleTo().'-'.$level;

                if (mb_strlen($code) > 80) {
                    $validator->errors()->add('prefix', 'Los codigos generados no pueden superar 80 caracteres.');

                    return;
                }
            }
        });
    }

    public function warehouseId(): int
    {
        return $this->integer('warehouse_id');
    }

    public function prefix(): string
    {
        return (string) $this->input('prefix');
    }

    public function moduleFrom(): int
    {
        return $this->integer('module_from');
    }

    public function moduleTo(): int
    {
        return $this->integer('module_to');
    }

    /** @return list<string> */
    public function levels(): array
    {
        return array_values($this->input('levels', []));
    }

    public function locationCount(): int
    {
        return (($this->moduleTo() - $this->moduleFrom()) + 1) * count($this->levels());
    }

    /** @return list<string> */
    private function normalizeLevels(mixed $value): array
    {
        $values = is_array($value)
            ? $value
            : preg_split('/[\s,;]+/u', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY);

        return collect($values ?: [])
            ->map(static fn (mixed $level): string => mb_strtoupper(trim((string) $level)))
            ->filter(static fn (string $level): bool => $level !== '')
            ->values()
            ->all();
    }

    private function normalizeNullableInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
