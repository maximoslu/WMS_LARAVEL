<?php

namespace App\Services\Mobile;

use App\Models\Location;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\WarehouseVisual\VisualAccess;
use App\Support\Locations\LocationCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MobileLocationCapacity
{
    private const AXES = [
        'productUnits' => 'product_units',
        'logisticUnits' => 'logistic_units',
        'weightGrams' => 'weight_g',
        'volumeCm3' => 'volume_cm3',
    ];

    public function __construct(private readonly VisualAccess $access, private readonly OperationalCapacity $capacity) {}

    public function scopes(User $actor): array
    {
        return $this->warehouses($actor)->join('clients', 'clients.id', '=', 'warehouses.client_id')
            ->orderBy('warehouses.client_id')->orderBy('warehouses.id')->limit(100)
            ->get(['warehouses.id', 'warehouses.client_id', 'warehouses.name', 'clients.name as client_name'])
            ->map(fn (Warehouse $warehouse): array => [
                'clientId' => (string) $warehouse->client_id, 'clientName' => $warehouse->client_name,
                'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name,
            ])->all();
    }

    public function page(User $actor, int $clientId, int $warehouseId, ?string $query, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $clientId, $warehouseId, $query, $page, $limit): array {
            $warehouse = $this->warehouses($actor)->where('warehouses.client_id', $clientId)->findOrFail($warehouseId);
            abort_unless($this->access->canReadCapacity($actor, $warehouse) && ! $this->access->hasForeignCapacityFacts($warehouse), 403);
            $locations = $warehouse->locations()->catalog()
                ->when($query !== null, fn (Builder $locations) => $locations->whereRaw("code LIKE ? ESCAPE '!'", [
                    str_replace(['!', '%', '_'], ['!!', '!%', '!_'], LocationCode::normalize($query)).'%',
                ]))->orderBy('code')->orderBy('id')->simplePaginate($limit, ['id', 'active'], page: $page);
            $rows = $locations->getCollection();
            $capacity = $rows->isEmpty() ? [] : $this->capacity->snapshotLocations($warehouse, $rows->modelKeys());

            return [
                'clientId' => (string) $clientId, 'warehouseId' => (string) $warehouseId,
                'observedAt' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
                'items' => $rows->filter(fn (Location $location): bool => isset($capacity[$location->id]))
                    ->map(fn (Location $location): array => $this->location($capacity[$location->id], $location->active))->values()->all(),
                'page' => $page, 'nextPage' => $locations->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    private function warehouses(User $actor): Builder
    {
        return $this->access->warehouses($actor)->whereNotNull('warehouses.client_id')
            ->whereHas('client', fn (Builder $client) => $client->where('active', true));
    }

    private function location(array $row, bool $active): array
    {
        $measures = [];
        foreach (self::AXES as $name => $axis) {
            $metric = $row['metrics'][$axis];
            $measures[$name] = [
                'applicable' => $metric['applicable'], 'total' => $this->decimal($metric['total']),
                'occupied' => $this->decimal($metric['occupied']), 'available' => $this->decimal($metric['available']),
                'committed' => $this->decimal($metric['committed'] ?? null),
            ];
        }
        $dimensions = $row['dimensions'];

        return [
            'id' => (string) $row['id'], 'code' => $row['code'], 'zone' => $row['zone'], 'aisle' => $row['aisle'], 'active' => $active,
            'status' => $row['status'], 'occupiedPercent' => $this->decimal($row['percent']), 'revision' => $row['revision'],
            'dimensions' => $dimensions === null ? null : [
                'lengthMm' => $this->decimal($dimensions['length_mm'] ?? null), 'widthMm' => $this->decimal($dimensions['width_mm'] ?? null),
                'heightMm' => $this->decimal($dimensions['height_mm'] ?? null),
                'orientation' => in_array($dimensions['orientation'] ?? null, ['upright', 'flat'], true) ? $dimensions['orientation'] : null,
            ],
            'metrics' => $measures,
        ];
    }

    private function decimal(int|string|null $quantity): ?string
    {
        return $quantity === null ? null : (string) $quantity;
    }
}
