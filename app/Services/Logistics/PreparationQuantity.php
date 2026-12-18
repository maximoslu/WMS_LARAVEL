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

    /** @param list<int> $pallets Cantidades reales de las matrículas de palé completo. */
    public function physicalPallets(array $profile, int $requested, array $pallets, ?int $manual): array
    {
        $rule = $profile['preparation']['rule'] ?? null;
        $rules = $profile['preparation'] ?? [];
        if ($requested < 1 || $pallets === [] || min($pallets) < 1 || $rule === null
            || $profile['merchandise']['mode'] === 'units' || ($manual !== null && $rule !== 'manual')) {
            throw ValidationException::withMessages(['pallet_codes' => 'Indica palés elegibles y una regla comercial explícita.']);
        }

        $authorized = array_sum($pallets);
        $difference = $authorized - $requested;
        $matches = match ($rule) {
            'round_up' => $difference >= 0 && $difference < min($pallets),
            'round_down' => $difference <= 0,
            'manual' => $authorized === ($manual ?? $requested),
            'whole_pallets', 'exact' => $difference === 0,
            default => false,
        };
        if (! $matches || $authorized > 2147483647 || abs($difference) > (int) ($rules['max_difference_units'] ?? 0)) {
            throw ValidationException::withMessages(['pallet_codes' => 'Los palés seleccionados incumplen la regla o la tolerancia autorizada.']);
        }

        return ['requested_units' => $requested, 'authorized_units' => $authorized, 'whole_pallets' => count($pallets),
            'difference_units' => $difference, 'rule' => $rule, 'profile_version' => $profile['version']];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['requested_units' => $message]);
    }
}
