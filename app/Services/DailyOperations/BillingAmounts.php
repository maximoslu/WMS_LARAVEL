<?php

namespace App\Services\DailyOperations;

use Illuminate\Validation\ValidationException;

final class BillingAmounts
{
    public const MAX_QUANTITY = 999_999_999;

    public static function parse(string $value, int $scale, string $field): int
    {
        $value = trim($value);
        if (! preg_match('/\A([0-9]{1,6})(?:[.,]([0-9]{1,'.$scale.'}))?\z/', $value, $parts)) {
            throw ValidationException::withMessages([$field => 'Introduce un importe o cantidad decimal válido.']);
        }

        return ((int) $parts[1] * (10 ** $scale)) + (int) str_pad($parts[2] ?? '', $scale, '0');
    }

    public static function format(int $value, int $scale): string
    {
        $digits = str_pad((string) abs($value), $scale + 1, '0', STR_PAD_LEFT);

        return ($value < 0 ? '-' : '').substr($digits, 0, -$scale).','.substr($digits, -$scale);
    }

    public static function charge(int $measured, object $rate): array
    {
        $amount = max($measured, (int) $rate->minimum_milli);
        $step = (int) $rate->step_milli;
        $amount = intdiv($amount + $step - 1, $step) * $step;
        // The divisor converts 4 price decimals, 3 quantity decimals and basis points to cents.
        // Splitting the product at the divisor keeps both integer products in range.
        $base = $amount * (int) $rate->price_ticks;
        $factor = 10_000 + (int) $rate->surcharge_bps;
        $divisor = 1_000_000_000;
        $cents = intdiv($base, $divisor) * $factor + intdiv(($base % $divisor) * $factor + intdiv($divisor, 2), $divisor);

        return ['quantity' => $amount, 'cents' => $cents];
    }
}
