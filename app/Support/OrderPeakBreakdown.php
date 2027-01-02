<?php

namespace App\Support;

use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\StockPallet;
use App\Support\Stock\LotNormalizer;

final class OrderPeakBreakdown
{
    public const CHANGED = 'El desglose de picos ha cambiado. Revisa las cantidades y partidas antes de continuar.';

    public static function selectionSignature(array $lines): string
    {
        return json_encode(collect($lines)->where('requested_peaks', '>', 0)
            ->map(fn (array $line): array => [$line['stock_pallet_id'], $line['stock_peak_index'], $line['units_per_peak']])
            ->values()->all(), JSON_THROW_ON_ERROR);
    }

    public static function forOrder(MerchandiseRequest $order, bool $showLocation): array
    {
        return $order->lines->filter(fn (MerchandiseRequestLine $line): bool => $line->requestedPeaksCount() > 0)
            ->map(fn (MerchandiseRequestLine $line): array => self::row(
                $line->item?->sku ?? 'Artículo eliminado',
                $line->item?->description,
                $line->stock_peak_index,
                $line->units_per_peak,
                $line->requestedPeaksCount(),
                $line->lot,
                $line->peak_origin['batch_id'] ?? $line->stock_pallet_id,
                $line->peak_origin,
                $showLocation,
            ))->values()->all();
    }

    public static function forSelection(array $lines, bool $showLocation): array
    {
        return collect($lines)->where('requested_peaks', '>', 0)->map(fn (array $line): array => self::row(
            $line['sku'],
            $line['description'],
            $line['stock_peak_index'],
            $line['units_per_peak'],
            $line['requested_peaks'],
            $line['lot'],
            $line['stock_pallet_id'],
            $line['peak_origin'] ?? null,
            $showLocation,
        ))->values()->all();
    }

    public static function withOrigins(array $lines, int $clientId): array
    {
        $ids = collect($lines)->where('requested_peaks', '>', 0)->pluck('stock_pallet_id')->filter()->unique()->all();
        if ($ids === []) {
            return $lines;
        }

        $batches = StockPallet::query()->where('client_id', $clientId)->whereKey($ids)
            ->with(['location.warehouse', 'unlocatedWarehouse'])->get()->keyBy('id');
        foreach ($lines as &$line) {
            $batch = $line['requested_peaks'] > 0 ? $batches->get($line['stock_pallet_id']) : null;
            if ($batch !== null) {
                $line['peak_origin'] = [
                    'batch_id' => $batch->id,
                    'received_on' => $batch->received_at?->format('d/m/Y'),
                    'location' => $batch->fullLocationLabel() ?? $batch->unlocatedWarehouseLabel(),
                ];
            }
        }
        unset($line);

        return $lines;
    }

    private static function row(
        string $sku,
        ?string $description,
        ?int $position,
        ?int $units,
        int $count,
        ?string $lot,
        ?int $batchId,
        ?array $origin,
        bool $showLocation,
    ): array {
        $number = fn (int $value): string => number_format($value, 0, ',', '.');
        $parts = [
            $count > 1 ? $number($count).' picos' : ('Pico'.($position ? ' '.$number($position) : '')),
            $units > 0 ? $number($units).' unidades'.($count > 1 ? ' por pico' : '') : null,
            filled($lot) && $lot !== LotNormalizer::NO_LOT ? 'Lote '.$lot : 'Sin lote',
            $batchId === null ? null : 'Partida #'.$batchId,
            filled($origin['received_on'] ?? null) ? 'Entrada '.$origin['received_on'] : null,
            $showLocation ? ($origin['location'] ?? 'Ubicación de origen sin registro') : null,
        ];

        return ['sku' => $sku, 'description' => $description, 'detail' => implode(' · ', array_filter($parts)), 'count' => $count];
    }
}
