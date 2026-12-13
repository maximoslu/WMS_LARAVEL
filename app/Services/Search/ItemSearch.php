<?php

namespace App\Services\Search;

use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;

final class ItemSearch
{
    public function results(string $term, ?int $clientId): array
    {
        $query = Item::query()->select(['id', 'client_id', 'sku', 'description', 'lot'])
            ->when($clientId !== null, function (Builder $query) use ($clientId): void {
                $query->where('client_id', $clientId)
                    ->whereHas('stockPallets', fn (Builder $pallets) => $pallets
                        ->withStockOrDeficit()
                        ->whereColumn('stock_pallets.client_id', 'items.client_id'));
            });

        return SearchTerm::rank($query, $term, ['sku', 'description'])
            ->orderBy('sku')
            ->orderBy('id')
            ->limit(SearchTerm::LIMIT)
            ->get()
            ->map(fn (Item $item): array => [
                'label' => $item->sku,
                'subtitle' => implode(' · ', array_filter([$item->description, $item->lot])),
                'url' => $clientId === null
                    ? route('items.index', ['search' => $item->sku, 'client_id' => $item->client_id, 'status' => 'all'], absolute: false)
                    : route('stock.index', ['search' => $item->sku, 'lot' => $item->lot], absolute: false),
            ])
            ->all();
    }
}
