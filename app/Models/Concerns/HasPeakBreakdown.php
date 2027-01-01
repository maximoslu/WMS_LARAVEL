<?php

namespace App\Models\Concerns;

use App\Support\Stock\PeakBreakdown;

trait HasPeakBreakdown
{
    /** @return array<int, int> */
    public function peakPositions(): array
    {
        $positions = $this->additional_peaks ?? [];
        for ($position = 1; $position <= PeakBreakdown::LEGACY_COLUMNS; $position++) {
            $units = (int) $this->{'peak_'.$position};
            if ($units !== 0) {
                $positions[$position] = $units;
            }
        }
        ksort($positions, SORT_NUMERIC);

        return $positions;
    }

    public function peakQuantity(int $position): int
    {
        return $position <= PeakBreakdown::LEGACY_COLUMNS
            ? (int) $this->{'peak_'.$position}
            : (int) ($this->additional_peaks[$position] ?? 0);
    }

    public function setPeakQuantity(int $position, int $units): void
    {
        if ($position <= PeakBreakdown::LEGACY_COLUMNS) {
            $this->{'peak_'.$position} = $units;

            return;
        }

        $additional = $this->additional_peaks ?? [];
        if ($units > 0) {
            $additional[$position] = $units;
        } else {
            unset($additional[$position]);
        }
        $this->additional_peaks = $additional === [] ? null : $additional;
    }

    /** @return list<int> Historical ledger format with offsets equal to position minus one. */
    public function peakSnapshot(): array
    {
        $positions = $this->peakPositions();
        $last = max([PeakBreakdown::LEGACY_COLUMNS, ...array_keys($positions)]);
        $snapshot = array_fill(0, $last, 0);
        foreach ($positions as $position => $units) {
            $snapshot[$position - 1] = $units;
        }

        return $snapshot;
    }
}
