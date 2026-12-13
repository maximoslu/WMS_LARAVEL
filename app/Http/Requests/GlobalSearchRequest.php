<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GlobalSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $slug = $user?->role?->slug;

        if (! $user?->active || $slug === null || ! Role::slugExists($slug)) {
            return false;
        }

        return $slug === Role::CLIENTE
            ? (int) $user->client_id > 0
            : $user->canAccessRole(Role::ALMACEN);
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return [
            'q' => ['bail', 'nullable', 'string', 'max:100', 'regex:/\A[^\p{Cc}]*\z/u'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (array_diff(array_keys($this->query()), ['q']) !== []) {
                    $validator->errors()->add('q', 'La búsqueda solo admite el parámetro q.');
                }
            },
        ];
    }
}
