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
        return $this->isJson() ? $this->json()->all() : $this->request->all();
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
                if ($this->query() !== [] || array_diff(array_keys($this->validationData()), ['q']) !== []) {
                    $validator->errors()->add('q', 'La búsqueda solo admite q en el cuerpo de la solicitud.');
                }
            },
        ];
    }
}
