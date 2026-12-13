<?php

namespace App\Services\Search;

use App\Models\Item;
use App\Models\StockPallet;
use App\Support\Stock\LotNormalizer;
use Illuminate\Database\Eloquent\Builder;

final class LotSearch
{
    // Match persisted values and fold the legacy no-lot aliases into one group.
    private const LOT = "CASE WHEN UPPER(TRIM(COALESCE(stock_pallets.lot, ''))) IN ('', 'NO LOTE', 'SIN LOTE') THEN 'NO LOTE' ELSE TRIM(stock_pallets.lot) END";

    public function results(string $term, ?int $clientId): array
    {
        $query = StockPallet::query()
            ->select(['stock_pallets.client_id', 'stock_pallets.item_id', 'items.sku'])
            ->selectRaw(self::LOT.' AS search_lot')
            ->joinSub(Item::query()->select(['id', 'client_id', 'sku']), 'items', function ($join): void {
                $join->on('items.id', '=', 'stock_pallets.item_id')
                    ->on('items.client_id', '=', 'stock_pallets.client_id');
            })
            ->when($clientId !== null, fn (Builder $query) => $query
                ->withStockOrDeficit()
                ->where('stock_pallets.client_id', $clientId))
            ->groupBy('stock_pallets.client_id', 'stock_pallets.item_id', 'items.sku')
            ->groupByRaw(self::LOT);

        return SearchTerm::rank($query, LotNormalizer::normalize($term), [self::LOT])
            ->orderBy('search_lot')
            ->orderBy('stock_pallets.item_id')
            ->limit(SearchTerm::LIMIT)
            ->get()
            ->map(fn (StockPallet $lot): array => [
                'label' => $lot->search_lot,
                'subtitle' => $lot->sku,
                'url' => $clientId === null
                    ? route('traceability.lots.index', [
                        'client_id' => $lot->client_id, 'item_id' => $lot->item_id, 'lot' => $lot->search_lot,
                    ], absolute: false)
                    : route('stock.index', ['search' => $lot->sku, 'lot' => $lot->search_lot], absolute: false),
            ])
            ->all();
    }
}
