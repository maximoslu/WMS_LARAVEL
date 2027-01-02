<?php

namespace App\Support\Stock;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Stock\StockAvailability;
use App\Support\Locations\LocationCode;
use App\Support\OperatorAccess;
use App\Support\Warehouses\WarehouseCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockOverviewBuilder
{
    public const CLIENT_AVAILABILITY_FILTERS = [
        'available' => 'Con unidades disponibles',
        'unavailable' => 'Sin unidades disponibles',
        'reserved' => 'Con unidades reservadas',
        'prepared' => 'Con unidades preparadas',
    ];

    private const LOCATION_STATES = ['all', 'with_location', 'without_location', 'unlocated'];

    public function __construct(
        private readonly LocationIntegrityService $locationIntegrity,
        private readonly StockAvailability $availability,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{filters: array<string, mixed>, filterQuery: array<string, mixed>, rows: Collection<int, array<string, mixed>>, paginator: LengthAwarePaginator, summary: array<string, int|float>}
     */
    public function build(User $user, array $filters = []): array
    {
        $normalizedFilters = $this->normalizeFilters($user, $filters);
        $paginator = $this->paginateOperationalRows($normalizedFilters);
        $rows = collect($paginator->items());
        $summaryQuery = $this->stockQuery($normalizedFilters);
        $referencesWithStock = (clone $summaryQuery)->distinct('item_id')->count('item_id');
        $totalUnits = (int) (clone $summaryQuery)->sum('quantity_units');
        $totalFullPallets = (int) (clone $summaryQuery)->sum('full_pallets');
        $warehousePallets = DB::raw('COALESCE(warehouse_pallets, full_pallets + peaks_count)');
        $totalWarehousePallets = (float) (clone $summaryQuery)->sum($warehousePallets);
        $totalPhysicalPallets = $normalizedFilters['is_client']
            ? (float) $this->clientPhysicalStockQuery($normalizedFilters)->sum($warehousePallets)
            : $totalWarehousePallets;

        return [
            'filters' => $normalizedFilters,
            'filterQuery' => $this->paginationQuery($normalizedFilters),
            'rows' => $rows->values(),
            'paginator' => $paginator,
            'summary' => [
                'references_with_stock' => $referencesWithStock,
                'total_units' => $totalUnits,
                'total_pallets' => $totalFullPallets,
                'total_full_pallets' => $totalFullPallets,
                'total_peaks' => (int) (clone $summaryQuery)->sum('peaks_count'),
                'total_logistic_units' => (int) ((clone $summaryQuery)->sum(DB::raw('full_pallets + peaks_count'))),
                'total_warehouse_pallets' => $totalWarehousePallets,
                'total_physical_pallets' => $totalPhysicalPallets,
                'occupied_storage_locations' => $this->countOccupiedStorageLocations(clone $summaryQuery),
                'batches_with_peaks' => (clone $summaryQuery)->where('peaks_count', '>', 0)->count(),
                'location_filter_references' => $referencesWithStock,
                'location_filter_batches' => (clone $summaryQuery)->count('id'),
                'location_filter_units' => $totalUnits,
                'location_filter_pallets' => $totalWarehousePallets,
            ],
        ];
    }

    /**
     * Aggregated rows for official exports (Excel/CSV/PDF): one row per SKU + lot
     * combination, summing quantity across locations/pallets. Official stock is
     * ACTIVO + BLOQUEADO and defensively excludes OBSOLETO, VARIOS and SKU "_".
     *
     * @return Collection<int, array{sku: string, description: string, lot: string, quantity: int, total_pallets: int}>
     */
    public function exportRows(int $clientId): Collection
    {
        return StockPallet::query()
            ->with(['item'])
            ->where('client_id', $clientId)
            ->whereHas('item')
            ->withStockOrDeficit()
            ->whereIn('stock_category', [StockPallet::CATEGORY_IN_USE, StockPallet::CATEGORY_BLOCKED])
            ->whereHas('item', fn (Builder $query) => $query->whereRaw("SUBSTR(sku, 1, 1) <> '_'"))
            ->orderBy('received_at')
            ->orderBy('lot')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (StockPallet $pallet): string => $pallet->item_id.'|'.($pallet->lot ?? ''))
            ->map(function (Collection $group): array {
                $first = $group->first();
                $item = $first->item;
                $totalPallets = (float) $group->sum(
                    fn (StockPallet $pallet): float => (float) ($pallet->warehouse_pallets ?? ((int) $pallet->full_pallets + (int) $pallet->peaks_count))
                );

                return [
                    'sku' => $item?->sku ?? 'Sin SKU',
                    'description' => $item?->description ?? 'Sin descripcion',
                    'lot' => LotNormalizer::normalize($first->lot),
                    'quantity' => (int) $group->sum('quantity_units'),
                    'total_pallets' => abs($totalPallets - round($totalPallets)) < 0.00001 ? (int) round($totalPallets) : $totalPallets,
                ];
            })
            ->sortBy([['sku', 'asc'], ['lot', 'asc']])
            ->values();
    }

    public function clientPhysicalPalletTotal(User $user): float
    {
        if (! $user->hasRole('cliente') || ! $user->client?->show_stock_total_to_client) {
            return 0;
        }

        return (float) $this->clientPhysicalStockQuery($this->normalizeFilters($user, []))
            ->sum(DB::raw('COALESCE(warehouse_pallets, full_pallets + peaks_count)'));
    }

    public function resolveExportClientId(User $user, mixed $requestedClientId): ?int
    {
        return $this->resolveClientId($user, $requestedClientId);
    }

    /**
     * Physical-inventory rows reuse the same current-stock query and row mapping
     * as the Stock screen. Zero-stock references reuse its item-master query.
     *
     * @param  array<string, mixed>  $filters
     * @return array{filters: array<string, mixed>, rows: Collection<int, array<string, mixed>>, summary: array<string, int|float>, options: array<string, mixed>}
     */
    public function inventory(User $user, array $filters = []): array
    {
        $normalized = $this->normalizeInventoryFilters($user, $filters);
        if ($normalized['location_state'] === 'unlocated') {
            $normalized = array_replace($normalized, ['location_id' => null, 'location_ids' => [], 'location_from' => '', 'location_to' => '']);
        }
        $options = $this->inventoryOptions(
            $normalized['client_id'],
            $normalized['warehouse_id'],
            $normalized['can_see_locations'],
        );

        if ($normalized['client_id'] === null || $options['client'] === null) {
            return [
                'filters' => $normalized,
                'rows' => collect(),
                'summary' => $this->emptyInventorySummary(),
                'options' => $options,
            ];
        }

        if ($normalized['warehouse_id'] !== null && ! $options['warehouses']->contains('id', $normalized['warehouse_id'])) {
            $normalized['warehouse_id'] = -1;
        }

        if ($normalized['location_id'] !== null && ! $options['locations']->contains('id', $normalized['location_id'])) {
            $normalized['location_id'] = -1;
        }

        $hasLocationSubset = $normalized['location_ids'] !== []
            || $normalized['location_from'] !== ''
            || $normalized['location_to'] !== '';
        $scopeLocationIds = $options['locations']
            ->when($normalized['location_ids'] !== [], fn (Collection $locations) => $locations->whereIn('id', $normalized['location_ids']))
            ->when($normalized['location_from'] !== '', fn (Collection $locations) => $locations->filter(
                fn (Location $location): bool => LocationCode::compareNaturally($location->code, $normalized['location_from']) >= 0
            ))
            ->when($normalized['location_to'] !== '', fn (Collection $locations) => $locations->filter(
                fn (Location $location): bool => LocationCode::compareNaturally($location->code, $normalized['location_to']) <= 0
            ))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values();

        $baseFilters = [
            'client_id' => $normalized['client_id'],
            'item_id' => null,
            'search' => '',
            'lot' => '',
            'location' => '',
            'location_id' => $normalized['location_id'],
            'location_state' => $normalized['location_state'],
            'per_page' => 100,
            'only_peaks' => false,
            'batch_status' => $normalized['batch_status'],
            'stock_category' => $normalized['stock_category'],
            'stock_state' => 'with_stock',
            'is_client' => $normalized['is_client'],
        ];

        $batches = $this->stockQuery($baseFilters, includeDeficits: false)
            ->when($normalized['warehouse_id'] !== null, fn (Builder $query) => $query->inWarehouse($normalized['warehouse_id']))
            ->when($hasLocationSubset, fn (Builder $query) => $query->whereIn('location_id', $scopeLocationIds->isEmpty() ? [-1] : $scopeLocationIds))
            ->when($normalized['item_state'] !== 'all', function (Builder $query) use ($normalized): void {
                $query->whereHas(
                    'item',
                    fn (Builder $itemQuery) => $itemQuery->where('active', $normalized['item_state'] === 'active')
                );
            })
            ->get();
        $stockRows = $this->buildStockRows($batches);

        $zeroRows = collect();

        if ($normalized['stock_state'] === 'include_zero' && $normalized['batch_status'] === 'all' && $normalized['location_state'] !== 'unlocated') {
            $zeroRows = $this->withoutStockQuery($baseFilters, includeDeficits: false)
                ->when($normalized['warehouse_id'] !== null, function (Builder $query) use ($normalized): void {
                    $query->whereHas(
                        'defaultLocation',
                        fn (Builder $locationQuery) => $locationQuery->where('warehouse_id', $normalized['warehouse_id'])
                    );
                })
                ->when($hasLocationSubset, fn (Builder $query) => $query->whereIn('default_location_id', $scopeLocationIds->isEmpty() ? [-1] : $scopeLocationIds))
                ->when($normalized['location_id'] !== null, fn (Builder $query) => $query->where('default_location_id', $normalized['location_id']))
                ->when($normalized['location_state'] === 'with_location', fn (Builder $query) => $query->whereNotNull('default_location_id'))
                ->when($normalized['location_state'] === 'without_location', fn (Builder $query) => $query->whereNull('default_location_id'))
                ->when($normalized['item_state'] !== 'all', fn (Builder $query) => $query->where('active', $normalized['item_state'] === 'active'))
                ->get()
                ->map(fn (Item $item): array => $this->buildWithoutStockRow($item));
        }

        $rows = $this->sortInventoryRows($stockRows->concat($zeroRows));

        if (! $normalized['can_see_locations']) {
            $rows = $rows->map(fn (array $row): array => array_replace($row, [
                'warehouse_id' => null,
                'warehouse_code' => '',
                'warehouse_name' => '',
                'location_id' => null,
                'location_label' => 'No visible',
            ]));
        }

        $locationCount = $rows
            ->map(fn (array $row): ?string => $row['location_id'] !== null
                ? 'id:'.$row['location_id']
                : null)
            ->filter()
            ->unique()
            ->count();

        return [
            'filters' => $normalized,
            'rows' => $rows,
            'summary' => [
                'references' => $rows->pluck('item_id')->filter()->unique()->count(),
                'lines' => $rows->count(),
                'full_pallets' => (int) $rows->sum('full_pallets'),
                'peaks' => (int) $rows->sum('peaks_count'),
                'peak_units' => (int) $rows->sum('peak_units'),
                'total_units' => (int) $rows->sum('quantity_units'),
                'locations' => $locationCount,
            ],
            'options' => $options,
        ];
    }

    /**
     * @return array{client: ?Client, warehouses: Collection<int, Warehouse>, locations: Collection<int, Location>, categories: array<string, string>, batch_statuses: array<string, string>}
     */
    private function inventoryOptions(?int $clientId, ?int $warehouseId, bool $canSeeLocations): array
    {
        $client = $clientId !== null ? Client::query()->find($clientId) : null;

        if (! $client instanceof Client) {
            return [
                'client' => null,
                'warehouses' => collect(),
                'locations' => collect(),
                'categories' => [],
                'batch_statuses' => [],
            ];
        }

        $compatibleLocations = $canSeeLocations
            ? $this->locationIntegrity->compatibleLocationOptionsForClient($client)
            : collect();
        $warehouses = $compatibleLocations
            ->pluck('warehouse')
            ->filter()
            ->concat($canSeeLocations
                ? Warehouse::query()->where(fn (Builder $query) => $query
                    ->where(fn (Builder $owned) => $owned->where('client_id', $client->id)->where('active', true))
                    ->orWhereHas('unlocatedStockPallets', fn (Builder $stock) => $stock->where('client_id', $client->id)))
                    ->get()
                : collect())
            ->unique('id')
            ->sortBy(fn (Warehouse $warehouse): array => [
                ...WarehouseCode::naturalSortKey($warehouse->code),
                mb_strtoupper($warehouse->name),
                $warehouse->id,
            ])
            ->values();
        $locations = $compatibleLocations
            ->when($warehouseId !== null, fn (Collection $collection) => $collection->where('warehouse_id', $warehouseId))
            ->values();
        $categoryValues = StockPallet::query()
            ->where('client_id', $client->id)
            ->pluck('stock_category')
            ->concat(Item::query()->where('client_id', $client->id)->pluck('stock_category'))
            ->filter(fn (mixed $value): bool => in_array((string) $value, StockPallet::stockCategories(), true))
            ->unique()
            ->values();
        $statusValues = StockPallet::query()
            ->where('client_id', $client->id)
            ->withPhysicalStock()
            ->pluck('status')
            ->filter(fn (mixed $value): bool => in_array((string) $value, StockPallet::statuses(), true))
            ->unique()
            ->values();

        return [
            'client' => $client,
            'warehouses' => $warehouses,
            'locations' => $locations,
            'categories' => collect(StockPallet::stockCategoryOptions())->only($categoryValues->all())->all(),
            'batch_statuses' => collect(StockPallet::statusOptions())->only($statusValues->all())->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function stockQuery(array $filters, bool $includeDeficits = true): Builder
    {
        return StockPallet::query()
            ->with([
                'client',
                'item.client',
                'item.defaultLocation' => fn ($location) => $location
                    ->when($filters['operator'] ?? null, fn ($query, User $operator) => $query
                        ->whereIn('warehouse_id', OperatorAccess::warehouses($operator)))
                    ->with('warehouse'),
                'location.warehouse',
                'unlocatedWarehouse',
            ])
            ->when($filters['operator'] ?? null, fn (Builder $stock, User $operator) => OperatorAccess::stock($stock, $operator))
            ->when($includeDeficits,
                fn (Builder $query) => $query->withStockOrDeficit(),
                fn (Builder $query) => $query->withPhysicalStock())
            ->whereHas('item')
            ->when($filters['client_id'] !== null, fn (Builder $query) => $query->where('client_id', $filters['client_id']))
            ->when($filters['item_id'] !== null, fn (Builder $query) => $query->where('item_id', $filters['item_id']))
            ->when($filters['warehouse_id'] ?? null, fn (Builder $query, int $warehouseId) => $query->inWarehouse($warehouseId))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->whereHas('item', function (Builder $query) use ($filters): void {
                    $query->where(function (Builder $query) use ($filters): void {
                        $query
                            ->where('sku', 'like', '%'.$filters['search'].'%')
                            ->orWhere('description', 'like', '%'.$filters['search'].'%');
                    });
                });
            })
            ->when($filters['lot'] !== '', function (Builder $query) use ($filters): void {
                $lot = $filters['lot'];
                $query->where('lot', 'like', '%'.$lot.'%');
            })
            ->when($filters['location_id'] !== null, fn (Builder $query) => $query->where('location_id', $filters['location_id']))
            ->when($filters['location_state'] === 'with_location', fn (Builder $query) => $query->withLocation())
            ->when($filters['location_state'] === 'without_location', fn (Builder $query) => $query->withoutLocation())
            ->when($filters['location_state'] === 'unlocated', fn (Builder $query) => $query->pendingPlacement())
            ->when($filters['location'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query
                        ->where('location_text', 'like', '%'.$filters['location'].'%')
                        ->orWhereHas('location', fn (Builder $query) => $query->where('code', 'like', '%'.$filters['location'].'%')
                            ->orWhere(fn (Builder $aliases) => $aliases->catalog()->whereCodeAlias(LocationCode::normalize($filters['location']))));
                });
            })
            ->when($filters['batch_status'] !== 'all', fn (Builder $query) => $query->where('status', $filters['batch_status']))
            ->when(($filters['stock_category'] ?? 'all') !== 'all', fn (Builder $query) => $query->where('stock_category', $filters['stock_category']))
            ->when($filters['only_peaks'], fn (Builder $query) => $query->where('peaks_count', '>', 0))
            ->orderBy('received_at')
            ->orderBy('lot')
            ->orderBy('id');
    }

    /**
     * Total fisico global del cliente: no usa filtros visuales ni oculta stock interno,
     * porque el KPI cliente debe representar todos los pales almacenados para su cliente.
     *
     * @param  array<string, mixed>  $filters
     */
    private function clientPhysicalStockQuery(array $filters): Builder
    {
        return StockPallet::query()
            ->withPhysicalStock()
            ->whereHas('item')
            ->when(
                $filters['client_id'] !== null,
                fn (Builder $query) => $query->where('client_id', $filters['client_id']),
                fn (Builder $query) => $query->whereRaw('1 = 0')
            );
    }

    private function countOccupiedStorageLocations(Builder $query): int
    {
        return $query
            ->get(['location_id', 'location_text'])
            ->map(function (StockPallet $pallet): ?string {
                if ($pallet->location_id !== null) {
                    return 'id:'.$pallet->location_id;
                }

                $locationText = trim((string) $pallet->location_text);

                return $locationText !== '' ? 'text:'.mb_strtoupper($locationText) : null;
            })
            ->filter()
            ->unique()
            ->count();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function withoutStockQuery(array $filters, bool $includeDeficits = true): Builder
    {
        return Item::query()
            ->when($filters['operator'] ?? null, fn (Builder $items) => $items->whereRaw('1 = 0'))
            ->with(['client', 'defaultLocation.warehouse'])
            ->when($filters['client_id'] !== null, fn (Builder $query) => $query->where('client_id', $filters['client_id']))
            ->when(($filters['location_state'] ?? null) === 'unlocated', fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($filters['warehouse_id'] ?? null, fn (Builder $query, int $warehouseId) => $query->whereHas(
                'defaultLocation', fn (Builder $location) => $location->where('warehouse_id', $warehouseId)
            ))
            ->when(($filters['stock_category'] ?? 'all') !== 'all', fn (Builder $query) => $query->where('stock_category', $filters['stock_category']))
            ->when(in_array($filters['availability_state'] ?? '', ['available', 'reserved', 'prepared'], true),
                fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query
                        ->where('sku', 'like', '%'.$filters['search'].'%')
                        ->orWhere('description', 'like', '%'.$filters['search'].'%');
                });
            })
            ->whereDoesntHave('stockPallets', function (Builder $query) use ($includeDeficits): void {
                $query
                    ->where('active', true)
                    ->where(function (Builder $query) use ($includeDeficits): void {
                        $query
                            ->where('quantity_units', $includeDeficits ? '<>' : '>', 0)
                            ->orWhere('full_pallets', '>', 0)
                            ->orWhere('peaks_count', '>', 0)
                            ->orWhere('warehouse_pallets', '>', 0);
                    });
            })
            ->orderBy('client_id')
            ->orderBy('sku');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function normalizeFilters(User $user, array $filters): array
    {
        $stockState = (string) ($filters['stock_state'] ?? 'with_stock');
        $isClient = $user->hasRole('cliente');
        $availabilityState = $filters['availability_state'] ?? '';
        $locationState = $filters['location_state'] ?? 'all';
        $showVirtualLocation = ! $isClient || (bool) $user->client?->show_storage_occupancy_to_client;
        $locationState = in_array($locationState, self::LOCATION_STATES, true) && ($showVirtualLocation || $locationState !== 'unlocated')
            ? $locationState : 'all';

        return [
            'operator' => $user->isWarehouseOperator() ? $user : null,
            'client_id' => $this->resolveClientId($user, $filters['client_id'] ?? null),
            'item_id' => $isClient ? null : (isset($filters['item_id']) && (int) $filters['item_id'] > 0
                ? (int) $filters['item_id']
                : null),
            'search' => trim((string) ($filters['search'] ?? '')),
            'lot' => $this->normalizeLotFilter($filters['lot'] ?? ''),
            'location' => $isClient || $locationState === 'unlocated' ? '' : trim((string) ($filters['location'] ?? '')),
            'location_id' => $isClient || $locationState === 'unlocated'
                ? null
                : (isset($filters['location_id']) && (int) $filters['location_id'] > 0
                    ? (int) $filters['location_id']
                    : null),
            'warehouse_id' => ! $isClient && (int) ($filters['warehouse_id'] ?? 0) > 0 ? (int) $filters['warehouse_id'] : null,
            'location_state' => $locationState,
            'per_page' => in_array((int) ($filters['per_page'] ?? 25), [25, 50, 100], true)
                ? (int) ($filters['per_page'] ?? 25)
                : 25,
            'only_peaks' => filter_var($filters['only_peaks'] ?? false, FILTER_VALIDATE_BOOL),
            'batch_status' => in_array((string) ($filters['batch_status'] ?? 'all'), ['all', ...StockPallet::statuses()], true)
                ? (string) ($filters['batch_status'] ?? 'all')
                : 'all',
            'stock_category' => in_array((string) ($filters['stock_category'] ?? 'all'), ['all', ...StockPallet::stockCategories()], true)
                ? (string) ($filters['stock_category'] ?? 'all')
                : 'all',
            'stock_state' => in_array($stockState, ['with_stock', 'without_stock', 'all'], true)
                ? $stockState
                : 'with_stock',
            'availability_state' => $isClient && is_string($availabilityState) && isset(self::CLIENT_AVAILABILITY_FILTERS[$availabilityState])
                ? $availabilityState
                : '',
            'is_client' => $isClient,
            'sort' => in_array($filters['sort'] ?? '', ['lot-asc', 'lot-desc'], true) ? $filters['sort'] : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function paginationQuery(array $filters): array
    {
        $query = [
            'search' => $filters['search'],
            'lot' => $filters['lot'],
            'only_peaks' => $filters['only_peaks'] ? 1 : 0,
            'per_page' => $filters['per_page'],
            'sort' => $filters['sort'],
            'stock_state' => $filters['stock_state'],
            'batch_status' => $filters['batch_status'],
            'stock_category' => $filters['stock_category'],
            'availability_state' => $filters['availability_state'],
        ];

        if (! $filters['is_client']) {
            $query['client_id'] = $filters['client_id'];
            $query['item_id'] = $filters['item_id'];
            $query['location'] = $filters['location'];
            $query['location_id'] = $filters['location_id'];
            $query['warehouse_id'] = $filters['warehouse_id'];
        }

        $query['location_state'] = $filters['location_state'];

        return array_filter(
            $query,
            fn (mixed $value): bool => ! in_array($value, [null, ''], true)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStockRows(Collection $batches): Collection
    {
        $balances = $this->availability->forBatches($batches);

        return $batches->map(fn (StockPallet $pallet): array => $this->buildStockRow($pallet, $balances[$pallet->id]));
    }

    private function buildStockRow(StockPallet $pallet, array $balance): array
    {
        $item = $pallet->item;
        $defaultLocation = $item?->defaultLocation;
        $fullLocationLabel = $pallet->fullLocationLabel() ?? 'Sin ubicacion';
        $warehouse = $pallet->location?->warehouse ?? $pallet->unlocatedWarehouse;
        $peakUnits = array_sum(array_filter($pallet->peakPositions(), fn (int $units): bool => $units > 0));

        return [
            'id' => $pallet->id,
            'row_type' => 'stock',
            'client_id' => $pallet->client_id,
            'client_name' => $pallet->client?->name ?? $item?->client?->name ?? 'Cliente',
            'client_code' => $pallet->client?->code ?? $item?->client?->code ?? '',
            'item_id' => $item?->id,
            'sku' => $item?->sku ?? 'Sin SKU',
            'description' => $item?->description ?? 'Sin descripcion',
            'lot' => LotNormalizer::normalize($pallet->lot),
            'lot_label' => LotNormalizer::normalize($pallet->lot),
            'received_at' => $pallet->received_at?->format('d/m/Y'),
            'received_at_raw' => $pallet->received_at?->format('Y-m-d'),
            'item_status' => $item?->status ?? Item::STATUS_ACTIVE,
            'item_status_label' => $item?->statusLabel() ?? Item::statusLabelFor(Item::STATUS_ACTIVE),
            'batch_status' => $pallet->status,
            'batch_status_label' => $pallet->statusLabel(),
            'stock_category' => $pallet->stock_category ?? StockPallet::CATEGORY_IN_USE,
            'stock_category_label' => $pallet->stockCategoryLabel(),
            'blocked_reason' => $pallet->blocked_reason,
            'warehouse_id' => $warehouse?->id,
            'warehouse_code' => $warehouse?->code ?? '',
            'warehouse_name' => $warehouse?->name ?? '',
            'location_id' => $pallet->location_id,
            'pending_placement' => $pallet->isPendingPlacement(),
            'location_code' => $pallet->location?->code,
            'location_label' => $this->locationLabel($pallet) ?: 'Sin ubicacion',
            'full_location_label' => $fullLocationLabel,
            'default_location_label' => $defaultLocation?->fullDisplayLabel() ?: 'Sin ubicacion por defecto',
            'quantity_units' => (int) $pallet->quantity_units,
            'reserved_units' => $balance['reserved'],
            'available_units' => $balance['available'],
            'prepared_units' => $balance['prepared'],
            'has_deficit' => (int) $pallet->quantity_units < 0,
            'units_per_pallet' => $pallet->units_per_pallet !== null
                ? (int) $pallet->units_per_pallet
                : (int) ($item?->units_per_pallet ?? 0),
            'units_per_pallet_label' => $this->unitsPerPalletLabel(
                $pallet->units_per_pallet !== null
                    ? (int) $pallet->units_per_pallet
                    : (int) ($item?->units_per_pallet ?? 0),
            ),
            'full_pallets' => (int) $pallet->full_pallets,
            'peaks_count' => (int) $pallet->peaks_count,
            'peak_units' => $peakUnits,
            'shelf_life' => $pallet->shelf_life,
            'serial_numbers' => $pallet->serialNumbers(),
            'total_pallets' => (int) $pallet->full_pallets + (int) $pallet->peaks_count,
            'warehouse_pallets' => (float) ($pallet->warehouse_pallets ?? ((int) $pallet->full_pallets + (int) $pallet->peaks_count)),
            'evidenced_pallets' => $pallet->evidencedPallets(),
            'pallet_code' => $pallet->pallet_code,
            'logistic_codes' => $pallet->relationLoaded('logisticUnits') ? $pallet->logisticUnits->pluck('code')->all() : [],
            'peak_details' => collect($pallet->peakPositions())
                ->map(fn (int $units, int $number): array => [
                    'label' => 'Pico '.$number,
                    'units' => $units,
                    'location' => $fullLocationLabel,
                ])
                ->where('units', '>', 0)
                ->values()
                ->all(),
            'notes' => filled($pallet->notes) ? [(string) $pallet->notes] : [],
            'batches' => [],
            'row_visual_state' => $this->rowVisualState($item?->status, $pallet->status, $pallet->stock_category),
            'client_status' => $this->clientStatus($item?->status, $pallet->status, $pallet->stock_category),
            'client_status_label' => $this->clientStatusLabel($item?->status, $pallet->status, $pallet->stock_category),
            'has_stock' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildWithoutStockRow(Item $item): array
    {
        $warehouse = $item->defaultLocation?->warehouse;

        return [
            'id' => null,
            'row_type' => 'master_without_stock',
            'client_id' => $item->client_id,
            'client_name' => $item->client->name,
            'client_code' => $item->client->code,
            'item_id' => $item->id,
            'sku' => $item->sku,
            'description' => $item->description,
            'lot' => null,
            'lot_label' => 'Sin stock',
            'received_at' => null,
            'received_at_raw' => null,
            'item_status' => $item->status,
            'item_status_label' => $item->statusLabel(),
            'batch_status' => null,
            'batch_status_label' => 'Sin stock',
            'stock_category' => $item->stock_category ?? Item::CATEGORY_IN_USE,
            'stock_category_label' => $item->stockCategoryLabel(),
            'blocked_reason' => null,
            'warehouse_id' => $warehouse?->id,
            'warehouse_code' => $warehouse?->code ?? '',
            'warehouse_name' => $warehouse?->name ?? '',
            'location_id' => $item->default_location_id,
            'location_code' => $item->defaultLocation?->code,
            'location_label' => $item->defaultLocation?->code ?? 'Sin ubicacion',
            'full_location_label' => $item->defaultLocation?->fullDisplayLabel() ?: 'Sin ubicacion',
            'default_location_label' => $item->defaultLocation?->fullDisplayLabel() ?: 'Sin ubicacion por defecto',
            'quantity_units' => 0,
            'has_deficit' => false,
            'units_per_pallet' => (int) $item->units_per_pallet,
            'units_per_pallet_label' => $this->unitsPerPalletLabel((int) $item->units_per_pallet),
            'full_pallets' => 0,
            'peaks_count' => 0,
            'peak_units' => 0,
            'total_pallets' => 0,
            'warehouse_pallets' => 0.0,
            'peak_details' => [],
            'notes' => [],
            'batches' => [],
            'row_visual_state' => $this->rowVisualState($item->status, null, $item->stock_category),
            'client_status' => $this->clientStatus($item->status, null, $item->stock_category),
            'client_status_label' => $this->clientStatusLabel($item->status, null, $item->stock_category),
            'has_stock' => false,
        ];
    }

    private function locationLabel(StockPallet $pallet): string
    {
        $locationCode = $pallet->location?->code;

        if (filled($locationCode)) {
            return trim((string) $locationCode);
        }

        return $pallet->unlocatedWarehouseLabel() ?? trim((string) ($pallet->location_text ?? ''));
    }

    private function unitsPerPalletLabel(int $unitsPerPallet): string
    {
        return $unitsPerPallet > 0
            ? number_format($unitsPerPallet, 0, ',', '.')
            : 'Sin dato';
    }

    private function normalizeLotFilter(mixed $value): string
    {
        $normalized = trim((string) $value);

        return $normalized !== '' && LotNormalizer::isNoLotAlias($normalized)
            ? LotNormalizer::NO_LOT
            : $normalized;
    }

    private function rowVisualState(?string $itemStatus, ?string $batchStatus, ?string $stockCategory): string
    {
        if ($stockCategory === StockPallet::CATEGORY_MISC) {
            return 'misc';
        }

        if ($stockCategory === StockPallet::CATEGORY_BLOCKED) {
            return 'blocked';
        }

        if ($stockCategory === StockPallet::CATEGORY_OBSOLETE) {
            return 'obsolete';
        }

        return match ($batchStatus) {
            StockPallet::STATUS_BLOCKED => 'blocked',
            StockPallet::STATUS_OBSOLETE => 'obsolete',
            default => 'normal',
        };
    }

    private function clientStatus(?string $itemStatus, ?string $batchStatus, ?string $stockCategory): string
    {
        if ($stockCategory === StockPallet::CATEGORY_MISC) {
            return 'misc';
        }

        if ($stockCategory === StockPallet::CATEGORY_OBSOLETE) {
            return 'obsolete';
        }

        if ($stockCategory === StockPallet::CATEGORY_BLOCKED) {
            return 'blocked';
        }

        return match ($batchStatus) {
            StockPallet::STATUS_BLOCKED => 'blocked',
            StockPallet::STATUS_OBSOLETE => 'obsolete',
            default => 'in-use',
        };
    }

    private function clientStatusLabel(?string $itemStatus, ?string $batchStatus, ?string $stockCategory): string
    {
        return match ($this->clientStatus($itemStatus, $batchStatus, $stockCategory)) {
            'obsolete' => 'OBSOLETO',
            'blocked' => 'BLOQUEADO',
            'misc' => 'VARIOS',
            default => 'ACTIVO',
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function paginateOperationalRows(array $filters, ?int $page = null): LengthAwarePaginator
    {
        return match ($filters['stock_state']) {
            'with_stock' => $this->paginateStockRows($filters, $page),
            'without_stock' => $this->paginateWithoutStockRows($filters, $page),
            default => $this->paginateAllRows($filters, $page),
        };
    }

    public function operationalCounts(User $user, array $filters): array
    {
        $filters = $this->normalizeFilters($user, $filters);
        if ($filters['is_client']) {
            $with = $this->clientRows($filters, includeWithoutStock: false)->count();
        } else {
            $with = $this->stockQuery($filters)->reorder()->count();
        }
        $without = $this->withoutStockQuery($filters)->reorder()->count();

        return ['all' => $with + $without, 'with_stock' => $with, 'without_stock' => $without];
    }

    public function operationalExport(User $user, array $filters): iterable
    {
        $filters = $this->normalizeFilters($user, $filters);
        if ($filters['is_client'] && $filters['stock_state'] !== 'without_stock') {
            yield from $this->clientRows($filters, $filters['stock_state'] === 'all');

            return;
        }

        $filters['per_page'] = 250;
        for ($page = 1; ; $page++) {
            $rows = $this->paginateOperationalRows($filters, $page);
            yield from $rows->items();
            if (! $rows->hasMorePages()) {
                return;
            }
        }
    }

    private function paginateStockRows(array $filters, ?int $page = null): LengthAwarePaginator
    {
        if ($filters['is_client']) {
            return $this->paginateClientRows($filters, includeWithoutStock: false, page: $page);
        }

        $stock = $this->stockQuery($filters)->with([
            'logisticUnits' => fn ($units) => $units->inStock()->select(['id', 'stock_pallet_id', 'code'])->orderBy('id'),
        ]);
        if ($filters['sort'] !== '') {
            $stock->reorder('lot', $filters['sort'] === 'lot-desc' ? 'desc' : 'asc')->orderBy('id');
        }
        $paginator = $stock->paginate(
            perPage: $filters['per_page'],
            columns: ['*'],
            pageName: 'page',
            page: $page,
        );

        $paginator->setCollection($this->buildStockRows($paginator->getCollection()));

        return $paginator->appends($this->paginationQuery($filters));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function paginateWithoutStockRows(array $filters, ?int $page = null): LengthAwarePaginator
    {
        $paginator = $this->withoutStockQuery($filters)
            ->paginate(
                perPage: $filters['per_page'],
                columns: ['*'],
                pageName: 'page',
                page: $page,
            );

        return $paginator
            ->appends($this->paginationQuery($filters))
            ->through(fn (Item $item): array => $this->buildWithoutStockRow($item));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function paginateAllRows(array $filters, ?int $page = null): LengthAwarePaginator
    {
        if ($filters['is_client']) {
            return $this->paginateClientRows($filters, includeWithoutStock: true, page: $page);
        }

        $stockIndexQuery = $this->stockIndexQuery($filters);
        $withoutStockIndexQuery = $this->withoutStockIndexQuery($filters);
        $page ??= LengthAwarePaginator::resolveCurrentPage('page');
        $perPage = $filters['per_page'];
        $unionQuery = $stockIndexQuery->unionAll($withoutStockIndexQuery);
        $rowsPage = DB::query()
            ->fromSub($unionQuery, 'stock_index')
            ->when($filters['sort'] !== '', fn ($query) => $query->orderBy('lot_sort', $filters['sort'] === 'lot-desc' ? 'desc' : 'asc'))
            ->orderBy('sort_group')
            ->orderBy('received_at_sort')
            ->orderBy('sku_sort')
            ->orderBy('lot_sort')
            ->orderBy('row_id')
            ->forPage($page, $perPage)
            ->get();
        $total = DB::query()
            ->fromSub($unionQuery, 'stock_index')
            ->count();
        $stockIds = $rowsPage
            ->where('row_type', 'stock')
            ->pluck('row_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $withoutStockIds = $rowsPage
            ->where('row_type', 'master_without_stock')
            ->pluck('row_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $batches = $this->stockQuery($filters)
            ->when(! $filters['is_client'], fn (Builder $query) => $query->with([
                'logisticUnits' => fn ($units) => $units->inStock()->select(['id', 'stock_pallet_id', 'code'])->orderBy('id'),
            ]))
            ->whereIn('id', $stockIds)
            ->get();
        $stockRows = $this->buildStockRows($batches)->keyBy('id');
        $withoutStockRows = Item::query()
            ->with(['client', 'defaultLocation.warehouse'])
            ->whereIn('id', $withoutStockIds)
            ->get()
            ->keyBy('id');
        $items = $rowsPage->map(function (object $row) use ($stockRows, $withoutStockRows): ?array {
            if ($row->row_type === 'stock') {
                return $stockRows->get((int) $row->row_id);
            }

            $item = $withoutStockRows->get((int) $row->row_id);

            return $item ? $this->buildWithoutStockRow($item) : null;
        })->filter()->values();

        return new LengthAwarePaginator(
            items: $items,
            total: $total,
            perPage: $perPage,
            currentPage: $page,
            options: [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
                'query' => $this->paginationQuery($filters),
            ],
        );
    }

    /**
     * La vista cliente resume una linea por referencia y lote, pero conserva
     * cada partida en el detalle desplegable para no perder trazabilidad.
     *
     * @param  array<string, mixed>  $filters
     */
    private function clientRows(array $filters, bool $includeWithoutStock): Collection
    {
        $stockRows = $this->buildStockRows($this->stockQuery($filters)->get())
            ->groupBy(fn (array $row): string => $row['item_id'].'|'.($row['lot'] ?? '').'|'.$row['stock_category'])
            ->map(fn (Collection $group): array => $this->aggregateClientRows($group));

        if ($filters['availability_state'] !== '') {
            $stockRows = $stockRows->filter(fn (array $row): bool => match ($filters['availability_state']) {
                'available' => $row['available_units'] > 0,
                'unavailable' => $row['available_units'] === 0,
                'reserved' => $row['reserved_units'] > 0,
                'prepared' => $row['prepared_units'] > 0,
            });
        }

        $rows = $includeWithoutStock
            ? $stockRows->concat(
                $this->withoutStockQuery($filters)
                    ->get()
                    ->map(fn (Item $item): array => $this->buildWithoutStockRow($item))
            )
            : $stockRows;
        $order = $filters['sort'] === ''
            ? [['sku', 'asc'], ['lot_label', 'asc']]
            : [['lot_label', $filters['sort'] === 'lot-desc' ? 'desc' : 'asc'], ['sku', 'asc']];

        return $rows->sortBy($order)->values();
    }

    private function paginateClientRows(array $filters, bool $includeWithoutStock, ?int $page = null): LengthAwarePaginator
    {
        $rows = $this->clientRows($filters, $includeWithoutStock);
        $page ??= LengthAwarePaginator::resolveCurrentPage('page');
        $perPage = $filters['per_page'];

        return new LengthAwarePaginator(
            items: $rows->forPage($page, $perPage)->values(),
            total: $rows->count(),
            perPage: $perPage,
            currentPage: $page,
            options: [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
                'query' => $this->paginationQuery($filters),
            ],
        );
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function aggregateClientRows(Collection $rows): array
    {
        $first = $rows->first();
        $statusRow = $rows
            ->sortByDesc(fn (array $row): int => match ($row['client_status']) {
                'obsolete' => 3,
                'blocked' => 2,
                'misc' => 1,
                default => 1,
            })
            ->first();
        $unitsPerPallet = $rows->pluck('units_per_pallet')->filter()->unique();
        $locations = $rows->pluck('location_label')->filter()->unique()->values();
        $notes = $rows->flatMap(fn (array $row): array => $row['notes'])->filter()->unique()->values();
        $blockedReasons = $rows->pluck('blocked_reason')->filter()->unique()->values();

        return array_replace($first, [
            'id' => 'client-'.$first['item_id'].'-'.substr(sha1(($first['lot'] ?? '').'|'.$first['stock_category']), 0, 10),
            'quantity_units' => (int) $rows->sum('quantity_units'),
            'reserved_units' => (int) $rows->sum('reserved_units'),
            'available_units' => (int) $rows->sum('available_units'),
            'prepared_units' => (int) $rows->sum('prepared_units'),
            'has_deficit' => $rows->contains(fn (array $row): bool => $row['has_deficit']),
            'full_pallets' => (int) $rows->sum('full_pallets'),
            'peaks_count' => (int) $rows->sum('peaks_count'),
            'total_pallets' => (int) $rows->sum('total_pallets'),
            'warehouse_pallets' => (float) $rows->sum('warehouse_pallets'),
            'units_per_pallet' => $unitsPerPallet->count() === 1 ? (int) $unitsPerPallet->first() : 0,
            'units_per_pallet_label' => $unitsPerPallet->count() === 1
                ? $this->unitsPerPalletLabel((int) $unitsPerPallet->first())
                : 'Varios',
            'location_label' => $locations->join(', '),
            'full_location_label' => $rows->pluck('full_location_label')->filter()->unique()->implode(', '),
            'blocked_reason' => $blockedReasons->join(' / '),
            'notes' => $notes->all(),
            'peak_details' => $rows->flatMap(fn (array $row): array => $row['peak_details'])->values()->all(),
            'batches' => $rows->values()->all(),
            'item_status' => $statusRow['item_status'],
            'item_status_label' => $statusRow['item_status_label'],
            'batch_status' => $statusRow['batch_status'],
            'batch_status_label' => $statusRow['batch_status_label'],
            'stock_category' => $statusRow['stock_category'],
            'stock_category_label' => $statusRow['stock_category_label'],
            'row_visual_state' => $statusRow['client_status'] === 'in-use' ? 'normal' : $statusRow['client_status'],
            'client_status' => $statusRow['client_status'],
            'client_status_label' => $statusRow['client_status_label'],
        ]);
    }

    private function resolveClientId(User $user, mixed $requestedClientId): ?int
    {
        if ($user->hasRole('cliente')) {
            return $user->client_id !== null ? (int) $user->client_id : null;
        }

        return isset($requestedClientId) && (int) $requestedClientId > 0
            ? (int) $requestedClientId
            : null;
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function normalizeInventoryFilters(User $user, array $filters): array
    {
        $isClient = $user->hasRole('cliente');
        $user->loadMissing('client');
        $canSeeLocations = ! $isClient || (bool) ($user->client?->show_storage_occupancy_to_client ?? false);

        return [
            'client_id' => $this->resolveClientId($user, $filters['client_id'] ?? null),
            'warehouse_id' => $canSeeLocations && isset($filters['warehouse_id']) && (int) $filters['warehouse_id'] > 0
                ? (int) $filters['warehouse_id']
                : null,
            'stock_category' => in_array((string) ($filters['stock_category'] ?? 'all'), ['all', ...StockPallet::stockCategories()], true)
                ? (string) ($filters['stock_category'] ?? 'all')
                : 'all',
            'item_state' => in_array((string) ($filters['item_state'] ?? 'all'), ['all', 'active', 'inactive'], true)
                ? (string) ($filters['item_state'] ?? 'all')
                : 'all',
            'batch_status' => in_array((string) ($filters['batch_status'] ?? 'all'), ['all', ...StockPallet::statuses()], true)
                ? (string) ($filters['batch_status'] ?? 'all')
                : 'all',
            'location_state' => $canSeeLocations && in_array((string) ($filters['location_state'] ?? 'all'), self::LOCATION_STATES, true)
                ? (string) ($filters['location_state'] ?? 'all')
                : 'all',
            'location_id' => $canSeeLocations && isset($filters['location_id']) && (int) $filters['location_id'] > 0
                ? (int) $filters['location_id']
                : null,
            'location_ids' => $canSeeLocations
                ? collect((array) ($filters['location_ids'] ?? []))
                    ->map(fn (mixed $id): int => (int) $id)
                    ->filter(fn (int $id): bool => $id > 0)
                    ->unique()
                    ->values()
                    ->all()
                : [],
            'location_from' => $canSeeLocations ? LocationCode::normalize($filters['location_from'] ?? '') : '',
            'location_to' => $canSeeLocations ? LocationCode::normalize($filters['location_to'] ?? '') : '',
            'stock_state' => (string) ($filters['stock_state'] ?? 'with_stock') === 'include_zero'
                ? 'include_zero'
                : 'with_stock',
            'per_page' => in_array((int) ($filters['per_page'] ?? 50), [25, 50, 100], true)
                ? (int) ($filters['per_page'] ?? 50)
                : 50,
            'is_client' => $isClient,
            'can_see_locations' => $canSeeLocations,
        ];
    }

    /** @param Collection<int, array<string, mixed>> $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function sortInventoryRows(Collection $rows): Collection
    {
        return $rows
            ->sort(function (array $left, array $right): int {
                $comparison = ($left['warehouse_id'] === null) <=> ($right['warehouse_id'] === null);

                if ($comparison !== 0) {
                    return $comparison;
                }

                $leftWarehouse = $left['warehouse_code'] !== '' ? $left['warehouse_code'] : $left['warehouse_name'];
                $rightWarehouse = $right['warehouse_code'] !== '' ? $right['warehouse_code'] : $right['warehouse_name'];
                $comparison = strnatcasecmp(WarehouseCode::normalize($leftWarehouse), WarehouseCode::normalize($rightWarehouse));

                if ($comparison !== 0) {
                    return $comparison;
                }

                $comparison = ($left['location_id'] === null) <=> ($right['location_id'] === null);

                if ($comparison !== 0) {
                    return $comparison;
                }

                foreach ([
                    LocationCode::compareNaturally($left['location_label'], $right['location_label']),
                    strnatcasecmp((string) $left['sku'], (string) $right['sku']),
                    strnatcasecmp((string) $left['lot_label'], (string) $right['lot_label']),
                    ((int) ($left['id'] ?? PHP_INT_MAX)) <=> ((int) ($right['id'] ?? PHP_INT_MAX)),
                ] as $comparison) {
                    if ($comparison !== 0) {
                        return $comparison;
                    }
                }

                return 0;
            })
            ->values();
    }

    /** @return array{references: int, lines: int, full_pallets: int, peaks: int, peak_units: int, total_units: int, locations: int} */
    private function emptyInventorySummary(): array
    {
        return [
            'references' => 0,
            'lines' => 0,
            'full_pallets' => 0,
            'peaks' => 0,
            'peak_units' => 0,
            'total_units' => 0,
            'locations' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function stockIndexQuery(array $filters): \Illuminate\Database\Query\Builder
    {
        return $this->stockQuery($filters)
            ->getQuery()
            ->reorder()
            ->joinSub(Item::query()->select(['id', 'sku']), 'items', 'stock_pallets.item_id', '=', 'items.id')
            ->selectRaw("'stock' as row_type")
            ->selectRaw('stock_pallets.id as row_id')
            ->selectRaw('0 as sort_group')
            ->selectRaw("COALESCE(DATE(stock_pallets.received_at), '9999-12-31') as received_at_sort")
            ->selectRaw('items.sku as sku_sort')
            ->selectRaw("COALESCE(stock_pallets.lot, '') as lot_sort");
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function withoutStockIndexQuery(array $filters): \Illuminate\Database\Query\Builder
    {
        return $this->withoutStockQuery($filters)
            ->getQuery()
            ->reorder()
            ->selectRaw("'master_without_stock' as row_type")
            ->selectRaw('items.id as row_id')
            ->selectRaw('1 as sort_group')
            ->selectRaw("'9999-12-31' as received_at_sort")
            ->selectRaw('items.sku as sku_sort')
            ->selectRaw("'' as lot_sort");
    }
}
