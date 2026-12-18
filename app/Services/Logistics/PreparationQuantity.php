<?php

namespace App\Services\Logistics;

use Illuminate\Validation\ValidationException;

final class PreparationQuantity
{
    public function plan(array $profile, int $requestedUnits, ?int $manualUnits = null): array
    {
        $rule = $profile['preparation']['rule'] ?? null;
        $factor = (int) ($profile['merchandise']['units_per_pallet'] ?? 0);
        if ($requestedUnits < 1 || ($rule !== 'manual' && $manualUnits !== null)) {
            $this->invalid('Indica una cantidad válida para la regla de preparación.');
        }

        $wholePallets = in_array($rule, ['whole_pallets', 'round_up', 'round_down'], true)
            || ($rule !== null && $profile['preparation']['allow_fractioning'] === false && $profile['merchandise']['mode'] !== 'units');
        if ($wholePallets && ($factor < 1 || $profile['merchandise']['mode'] === 'units')) {
            $this->invalid('La regla requiere una equivalencia vigente de palé y un artículo gestionado por palés.');
        }

        $authorized = match ($rule) {
            'round_up' => intdiv($requestedUnits - 1, $factor) * $factor + $factor,
            'round_down' => intdiv($requestedUnits, $factor) * $factor,
            'manual' => $manualUnits ?? $requestedUnits,
            default => $requestedUnits,
        };

        if ($authorized < 1 || $authorized > 2147483647 || ($wholePallets && $authorized % $factor !== 0)) {
            $this->invalid('La cantidad autorizada no es compatible con la unidad de preparación.');
        }
        if ($authorized !== $requestedUnits && abs($authorized - $requestedUnits) > (int) ($profile['preparation']['max_difference_units'] ?? 0)) {
            $this->invalid('La diferencia supera el límite comercial de este cliente.');
        }

        return [
            'requested_units' => $requestedUnits,
            'authorized_units' => $authorized,
            'whole_pallets' => $wholePallets ? intdiv($authorized, $factor) : null,
            'difference_units' => $authorized - $requestedUnits,
            'rule' => $rule,
            'profile_version' => $profile['version'],
        ];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['requested_units' => $message]);
    }
}
