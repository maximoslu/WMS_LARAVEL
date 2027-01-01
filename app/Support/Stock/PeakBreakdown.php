<?php

namespace App\Support\Stock;

final class PeakBreakdown
{
    public const LEGACY_COLUMNS = 10;

    /** @param array<int, int> $positions Positive quantities keyed by one-based position. */
    public static function attributes(array $positions, ?int $empty = 0): array
    {
        $attributes = [];
        for ($position = 1; $position <= self::LEGACY_COLUMNS; $position++) {
            $attributes['peak_'.$position] = $positions[$position] ?? $empty;
        }

        $additional = array_filter(
            $positions,
            fn (int $units, int $position): bool => $position > self::LEGACY_COLUMNS && $units > 0,
            ARRAY_FILTER_USE_BOTH,
        );
        $attributes['additional_peaks'] = $additional === [] ? null : $additional;

        return $attributes;
    }

    /** @param list<int> $quantities */
    public static function fromList(array $quantities, ?int $empty = 0): array
    {
        $positions = [];
        foreach ($quantities as $index => $units) {
            $positions[$index + 1] = $units;
        }

        return self::attributes($positions, $empty);
    }

    /** Append without renumbering surviving positions. */
    public static function append(array $positions, array $quantities): array
    {
        $last = max([0, ...array_keys($positions)]);
        foreach ($quantities as $units) {
            $positions[++$last] = $units;
        }

        return $positions;
    }
}
