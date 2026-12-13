<?php

namespace App\Services\Search;

use App\Models\Client;

final class ClientSearch
{
    public function results(string $term): array
    {
        $query = Client::query()->select(['id', 'code', 'name']);

        return SearchTerm::rank($query, $term, ['code', 'name'])
            ->orderBy('code')
            ->orderBy('id')
            ->limit(SearchTerm::LIMIT)
            ->get()
            ->map(fn (Client $client): array => [
                'label' => $client->name,
                'subtitle' => $client->code,
                'url' => route('clients.index', ['search' => $client->code ?: $client->name, 'status' => 'all'], absolute: false),
            ])
            ->all();
    }
}
