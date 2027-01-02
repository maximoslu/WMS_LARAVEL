<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Support\OperatorPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OperatorProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRoleLevel(Role::ADMINISTRACION)
            && ($this->route('operator') === null || $this->route('operator')->isWarehouseOperator());
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => strtolower(trim($this->input('username')))]);
        }
    }

    public function rules(): array
    {
        $operator = $this->route('operator');
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:64', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/', Rule::unique('users', 'username')->ignore($operator)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($operator)],
            'warehouse_ids' => ['required', 'array', 'min:1'],
            'warehouse_ids.*' => ['required', 'integer', 'distinct', Rule::exists('warehouses', 'id')->where('active', true)],
            'warehouse_clients' => ['nullable', 'array'],
            'warehouse_clients.*' => ['array'],
            'warehouse_clients.*.*' => ['integer', Rule::exists('clients', 'id')->where('active', true)],
        ];

        if ($operator === null) {
            $rules += [
                'password' => OperatorPassword::rules(),
                'active' => ['required', 'boolean'],
                'must_change_password' => ['required', 'boolean'],
            ];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'name' => 'nombre y apellidos',
            'username' => 'nombre de usuario',
            'email' => 'correo electrónico',
            'warehouse_ids' => 'naves',
            'warehouse_ids.*' => 'nave',
            'warehouse_clients.*.*' => 'cliente',
            'password' => 'contraseña',
        ];
    }
}
