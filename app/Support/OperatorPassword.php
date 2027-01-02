<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rules\Password;

final class OperatorPassword
{
    public static function rules(): array
    {
        return [
            'bail', 'required', 'string', 'confirmed', Password::min(12),
            function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72) {
                    $fail('La contraseña no puede superar 72 bytes.');
                }
            },
        ];
    }
}
