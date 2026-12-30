<?php

namespace App\Services\Search;

use App\Models\Location;
use App\Models\User;
use App\Services\Locations\LocationIntegrityService;
use App\Support\Locations\LocationCode;

final class LocationSearch
{
    public function __construct(private readonly LocationIntegrityService $integrity) {}

    public function results(string $term, User $actor): array
    {
        $normalized = LocationCode::normalize($term);
        if (ctype_digit($normalized) || preg_match('/\A(?:[A-F])\z/', $normalized) === 1) {
            $term = $normalized;
        }

        $query = $this->integrity->activeLocationQuery()
            ->select(['id', 'warehouse_id', 'code', 'name'])
            ->with('warehouse:id,code,name');

        $aliases = (clone $query)->catalog()->whereCodeAlias($normalized)->orderBy('id')->limit(SearchTerm::LIMIT)->get();
        $matches = SearchTerm::rank($query, $term, ['code', 'name'])
            ->orderBy('code')
            ->orderBy('id')
            ->limit(SearchTerm::LIMIT)
            ->get();

        return $aliases->merge($matches)->take(SearchTerm::LIMIT)
            ->map(fn (Location $location): array => [
                'label' => $location->displayLabel(),
                'subtitle' => $location->code,
                'url' => $actor->canManageWarehouseStructures()
                    ? route('locations.index', [
                        'warehouse_id' => $location->warehouse_id, 'search' => $location->code, 'status' => 'active',
                    ], absolute: false)
                    : route('stock.index', ['location_id' => $location->id], absolute: false),
            ])
            ->all();
    }
}
