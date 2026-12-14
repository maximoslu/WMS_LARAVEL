<?php

namespace App\Services\Search;

use App\Models\Item;
use App\Models\ItemCode;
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

        $prefix = SearchTerm::escapeLike($term).'%';
        $pattern = mb_strlen($term) >= 3 ? '%'.$prefix : $prefix;
        $query->withExists(['codes as exact_code_match' => fn (Builder $codes) => $codes
            ->whereColumn('item_codes.client_id', 'items.client_id')
            ->where('value_key', ItemCode::key($term))])
            ->orderByDesc('exact_code_match')
            ->with(['codes' => fn ($codes) => $codes->whereRaw("item_codes.value LIKE ? ESCAPE '!'", [$pattern])]);

        return SearchTerm::rank($query, $term, ['sku', 'description'], 'codes')
            ->orderBy('sku')
            ->orderBy('id')
            ->limit(SearchTerm::LIMIT)
            ->get()
            ->map(fn (Item $item): array => [
                'label' => $item->sku,
                'subtitle' => implode(' · ', array_filter([$item->description, $item->lot, $this->codeSubtitle($item, $term)])),
                'url' => $clientId === null
                    ? route('items.index', ['search' => $item->sku, 'client_id' => $item->client_id, 'status' => 'all'], absolute: false)
                    : route('stock.index', ['search' => $item->sku, 'lot' => $item->lot], absolute: false),
            ])
            ->all();
    }

    private function codeSubtitle(Item $item, string $term): ?string
    {
        $codes = $item->codes->where('client_id', $item->client_id);
        $match = $codes->first(fn ($code) => mb_strtoupper($code->value) === mb_strtoupper($term)) ?? $codes->first();

        return $match === null
            ? null
            : implode(' · ', array_filter([$match->value, $match->variant, $match->packaging], fn ($value) => $value !== null));
    }
}
