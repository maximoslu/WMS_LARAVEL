<?php

namespace App\Support\Stock;

use App\Models\StockPallet;
use Generator;
use InvalidArgumentException;

/**
 * Read-only composition of one recorded batch. A position describes an observed
 * composition and carries no evidence of an individually labelled object.
 */
final readonly class StockPhysicalComposition
{
    /** @param array<int, int> $peaksBySlot */
    private function __construct(
        public StockBatchIdentity $batchIdentity,
        public int $batchId,
        public string $reference,
        public int $sourceUnits,
        public ?string $warehousePallets,
        public int $fullPallets,
        public array $peaksBySlot,
        public int $unassignedUnits,
        public string $state,
    ) {}

    public static function fromStockPallet(StockPallet $batch): self
    {
        if (! $batch->exists || $batch->getKey() === null) {
            throw new InvalidArgumentException('La composición necesita una partida registrada.');
        }

        $identity = StockBatchIdentity::fromStockPallet($batch);
        $units = (int) $batch->quantity_units;
        $fullPallets = (int) $batch->full_pallets;
        $peaks = [];
        for ($slot = 1; $slot <= StockPallet::MAX_PEAK_COLUMNS; $slot++) {
            $quantity = (int) $batch->{'peak_'.$slot};
            if ($quantity !== 0) {
                $peaks[$slot] = $quantity;
            }
        }

        $reference = hash('sha256', json_encode([
            'version' => 1,
            'batch_id' => $batch->id,
            'batch_identity' => $identity->hash(),
            'active' => (bool) $batch->active,
            'source_units' => $units,
            'full_pallets' => $fullPallets,
            'peaks_count' => (int) $batch->peaks_count,
            'peaks' => $peaks,
        ], JSON_THROW_ON_ERROR));

        $capacity = $identity->unitsPerPallet;
        $remainingAfterPeaks = $units - array_sum($peaks);
        $validFullPallets = $fullPallets === 0 || ($capacity > 0 && $fullPallets <= intdiv($remainingAfterPeaks, $capacity));
        $state = match (true) {
            ! $batch->active => 'historical',
            $units < 0 => 'deficit',
            $remainingAfterPeaks < 0, $fullPallets < 0, ! $validFullPallets,
            $peaks !== array_filter($peaks, fn (int $quantity): bool => $quantity > 0),
            count($peaks) !== (int) $batch->peaks_count => 'unreconciled',
            $remainingAfterPeaks > $fullPallets * $capacity => 'partial',
            default => 'reconciled',
        };

        // Avoid allocating any quantity from a contradictory or historical breakdown.
        if (in_array($state, ['historical', 'deficit', 'unreconciled'], true)) {
            $fullPallets = 0;
            $peaks = [];
        }

        return new self(
            batchIdentity: $identity,
            batchId: (int) $batch->id,
            reference: $reference,
            sourceUnits: $units,
            warehousePallets: $batch->warehouse_pallets,
            fullPallets: $fullPallets,
            peaksBySlot: $peaks,
            unassignedUnits: $units - $fullPallets * $capacity - array_sum($peaks),
            state: $state,
        );
    }

    /** @return Generator<int, array{reference:string, kind:string, position:int, units:int}> */
    public function positions(): Generator
    {
        for ($position = 1; $position <= $this->fullPallets; $position++) {
            yield [
                'reference' => $this->reference.':pallet:'.$position,
                'kind' => 'pallet',
                'position' => $position,
                'units' => $this->batchIdentity->unitsPerPallet,
            ];
        }

        foreach ($this->peaksBySlot as $slot => $units) {
            yield [
                'reference' => $this->reference.':peak:'.$slot,
                'kind' => 'peak',
                'position' => $slot,
                'units' => $units,
            ];
        }
    }
}
