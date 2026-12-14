<?php

namespace App\Support\Stock;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class ShelfLife
{
    public const DATES = [
        'expiry' => 'Caducidad',
        'best_before' => 'Consumo preferente',
    ];

    public const MODES = [
        'off' => 'Sin control',
        'optional' => 'Opcional',
        'required' => 'Declaración obligatoria',
    ];

    public const UNKNOWN = 'unknown';

    public static function fromInput(array $line): ?array
    {
        $dates = [];
        foreach (self::DATES as $key => $label) {
            $date = $line[$key.'_date'] ?? null;
            $unknown = ! empty($line[$key.'_unknown']);
            if ($date !== null && $unknown) {
                throw ValidationException::withMessages([
                    'goods_receipt' => "$label: indica una fecha o márcala como desconocida.",
                ]);
            }
            if ($date !== null || $unknown) {
                $dates[$key] = $date ?? self::UNKNOWN;
            }
        }

        return $dates ?: null;
    }

    public static function validate(array $policy, ?array $dates, string $receivedOn): void
    {
        foreach (self::DATES as $key => $label) {
            $date = $dates[$key] ?? null;
            $mode = $policy[$key] ?? 'off';
            $days = (int) ($policy[$key.'_min_days'] ?? 0);

            if ($mode === 'required' && $date === null) {
                throw ValidationException::withMessages([
                    'goods_receipt' => "$label: indica una fecha o márcala como desconocida.",
                ]);
            }

            if ($mode === 'off' && $date !== null) {
                throw ValidationException::withMessages([
                    'goods_receipt' => "$label: el artículo no tiene habilitado este control.",
                ]);
            }

            if ($mode !== 'off' && $days > 0
                && ($date === null || $date === self::UNKNOWN || $date < CarbonImmutable::parse($receivedOn)->addDays($days)->toDateString())) {
                throw ValidationException::withMessages([
                    'goods_receipt' => "$label: se exige una fecha con al menos $days días de vida útil desde la entrada.",
                ]);
            }
        }
    }

    public static function key(?array $dates): ?string
    {
        if (empty($dates)) {
            return null;
        }
        ksort($dates);

        return hash('sha256', json_encode($dates, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, string> */
    public static function labels(?array $dates): array
    {
        $labels = [];
        foreach (self::DATES as $key => $label) {
            if (isset($dates[$key])) {
                $labels[$label] = $dates[$key] === self::UNKNOWN
                    ? 'Desconocida'
                    : CarbonImmutable::parse($dates[$key])->format('d/m/Y');
            }
        }

        return $labels;
    }
}
