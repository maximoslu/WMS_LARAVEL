<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStockRelocationRequest;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\StockBatchRelocationService;
use App\Services\Stock\StockSerials;
use App\Support\OperatorAccess;
use App\Support\WmsNavigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockRelocationController extends Controller
{
    public function __construct(
        private readonly InventoryMovementService $movements,
        private readonly AuditLogService $audit,
        private readonly LocationIntegrityService $locations,
        private readonly StockBatchRelocationService $relocations,
    ) {}

    public function create(Request $request): View
    {
        $actor = $request->user();
        $operator = $actor->isWarehouseOperator();
        $filters = [
            'client_id' => $request->integer('client_id') > 0 ? $request->integer('client_id') : null,
            'item_id' => $request->integer('item_id') > 0 ? $request->integer('item_id') : null,
            'stock_pallet_id' => $request->integer('stock_pallet_id') > 0 ? $request->integer('stock_pallet_id') : null,
            'destination_location_id' => $request->integer('destination_location_id') > 0 ? $request->integer('destination_location_id') : null,
            'location_state' => $request->query('location_state') === 'unlocated' ? 'unlocated' : '',
            'origin_warehouse_id' => $request->integer('origin_warehouse_id') > 0 ? $request->integer('origin_warehouse_id') : null,
        ];
        if ($operator && $filters['origin_warehouse_id'] !== null) {
            abort_unless(OperatorAccess::warehouses($actor)
                ->where('warehouse_operator.warehouse_id', $filters['origin_warehouse_id'])->exists(), 404);
        }

        return view('stock.relocate', [
            'clients' => $this->clientsWithStock($actor),
            'items' => $filters['client_id'] !== null ? $this->itemsWithStock($filters['client_id'], $actor) : collect(),
            'stockPallets' => $filters['client_id'] !== null && $filters['item_id'] !== null
                ? $this->relocatableStock($filters['client_id'], $filters['item_id'], $actor)
                    ->when($filters['location_state'] === 'unlocated', fn (Builder $stock) => $stock->pendingPlacement())
                    ->when($filters['origin_warehouse_id'], fn (Builder $stock, int $warehouseId) => $stock->inWarehouse($warehouseId))
                    ->get()
                : collect(),
            'originWarehouses' => $filters['client_id'] === null ? collect() : Warehouse::query()
                ->when($operator, fn (Builder $warehouses) => $warehouses
                    ->whereIn('id', OperatorAccess::pairs($actor)
                        ->where('allowed_scope.client_id', $filters['client_id'])->select('allowed_scope.warehouse_id')))
                ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $filters['client_id']))
                ->where(fn (Builder $query) => $query
                    ->whereHas('locations.stockPallets', fn (Builder $stock) => $stock->where('client_id', $filters['client_id']))
                    ->orWhereHas('unlocatedStockPallets', fn (Builder $stock) => $stock->where('client_id', $filters['client_id'])))
                ->orderBy('name')->get(['id', 'name', 'code']),
            'locations' => $filters['client_id'] !== null ? $this->destinationLocations($filters['client_id'], $actor) : collect(),
            'filters' => $filters,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function store(StoreStockRelocationRequest $request): RedirectResponse
    {
        if ($request->isSplit()) {
            return $this->storeSplit($request);
        }

        return $this->storeWhole($request);
    }

    private function storeWhole(StoreStockRelocationRequest $request): RedirectResponse
    {
        $stockPallet = null;
        $destination = null;

        DB::transaction(function () use ($request, &$stockPallet, &$destination): void {
            $destination = Location::query()
                ->with('warehouse')
                ->findOrFail($request->destinationLocationId());
            $stockPallet = $this->relocations->lockForRelocation($request->stockPalletId(), $destination);
            OperatorAccess::authorizeStock($request->user(), $stockPallet, (int) $destination->warehouse_id);
            $correlationId = $this->audit->correlationId();
            $before = $this->movements->snapshot($stockPallet);
            $oldValues = [
                'location_id' => $stockPallet->location_id,
                'location_text' => $stockPallet->location_text,
            ];

            StockPallet::query()
                ->whereKey($stockPallet->id)
                ->update([
                    'location_id' => $destination->id,
                    'location_text' => $destination->code,
                    'unlocated_warehouse_id' => null,
                    'updated_at' => now(),
                ]);

            $fresh = $stockPallet->fresh(['client', 'item', 'location.warehouse']);
            $after = $this->movements->snapshot($fresh);

            $this->movements->record(
                before: $before,
                after: $after,
                movementType: InventoryMovement::TRANSFER,
                idempotencyKey: "stock-relocation:{$fresh->id}:{$correlationId}",
                correlationId: $correlationId,
                source: $fresh,
                user: $request->user(),
                metadata: ['reason' => 'Reubicacion operativa de stock sin cambio de cantidad.'],
            );

            $this->audit->record(
                event: 'stock_batch_relocated',
                module: 'stock',
                description: 'Partida de stock reubicada sin modificar cantidades.',
                auditable: $fresh,
                user: $request->user(),
                clientId: $fresh->client_id,
                oldValues: $oldValues,
                newValues: [
                    'location_id' => $fresh->location_id,
                    'location_text' => $fresh->location_text,
                ],
                metadata: [
                    'item_id' => $fresh->item_id,
                    'sku' => $fresh->item?->sku,
                    'lot' => $fresh->lot,
                ],
                correlationId: $correlationId,
                severity: 'important',
            );
        }, 3);

        return redirect()
            ->route('stock.relocations.create', [
                'client_id' => $request->clientId(),
                'item_id' => $request->itemId(),
                'stock_pallet_id' => $stockPallet?->id,
                'destination_location_id' => $destination?->id,
            ] + $request->safe()->only(['location_state', 'origin_warehouse_id']))
            ->with('status', 'Stock reubicado correctamente. Solo se ha cambiado la ubicacion fisica.');
    }

    private function storeSplit(StoreStockRelocationRequest $request): RedirectResponse
    {
        $result = DB::transaction(function () use ($request): array {
            $requestedAllocations = $request->allocations();
            $locations = Location::query()
                ->with('warehouse')
                ->whereIn('id', collect($requestedAllocations)->pluck('location_id'))
                ->get()
                ->keyBy('id');
            $allocations = collect($requestedAllocations)
                ->map(function (array $allocation, int $index) use ($locations, $request): array {
                    $location = $locations->get($allocation['location_id']);

                    if (! $location instanceof Location) {
                        throw ValidationException::withMessages([
                            "allocations.{$index}.location_id" => 'La ubicacion destino ya no esta disponible.',
                        ]);
                    }

                    if (! $this->locations->isLocationCompatibleWithClient($location, $request->clientId())) {
                        throw ValidationException::withMessages([
                            "allocations.{$index}.location_id" => 'La ubicacion destino ya no es compatible con el cliente.',
                        ]);
                    }

                    return [
                        'location' => $location,
                        'pallets' => $allocation['pallets'],
                        'units' => $allocation['units'],
                        'error_key' => "allocations.{$index}.location_id",
                        'serial_numbers' => StockSerials::parse($allocation['serial_numbers'], "allocations.{$index}.serial_numbers"),
                        'logistic_unit_codes' => LogisticUnits::codes($allocation['logistic_unit_codes']),
                    ];
                })
                ->all();
            $split = $this->relocations->splitFullPallets($request->stockPalletId(), $allocations, $request->user(),
                function (StockPallet $source) use ($request, $allocations): void {
                    if ($request->user()->isWarehouseOperator()) {
                        foreach ($allocations as $allocation) {
                            OperatorAccess::authorizeStock($request->user(), $source, (int) $allocation['location']->warehouse_id);
                        }
                    }
                });
            $correlationId = $this->audit->correlationId();
            $source = $split['source'];

            foreach ($split['transfers'] as $index => $transfer) {
                $before = $this->transferSnapshot(
                    stockPallet: $source,
                    units: $transfer['units'],
                    pallets: $transfer['pallets'],
                    warehouseId: $split['origin_warehouse_id'],
                    locationId: $split['origin_location_id'],
                );
                $after = $this->transferSnapshot(
                    stockPallet: $transfer['stock_pallet'],
                    units: $transfer['units'],
                    pallets: $transfer['pallets'],
                    warehouseId: $transfer['location']->warehouse_id,
                    locationId: $transfer['location']->id,
                );

                $this->movements->record(
                    before: $before,
                    after: $after,
                    movementType: InventoryMovement::TRANSFER,
                    idempotencyKey: "stock-relocation-split:{$source->id}:{$transfer['location']->id}:{$index}:{$correlationId}",
                    correlationId: $correlationId,
                    source: $source,
                    user: $request->user(),
                    metadata: [
                        'reason' => $transfer['pallets'] > 0
                            ? 'Reparto operativo de palés completos entre ubicaciones.'
                            : 'Reparto operativo de unidades entre ubicaciones.',
                        'source_stock_pallet_id' => $source->id,
                        'destination_stock_pallet_id' => $transfer['stock_pallet']->id,
                        'pallets_moved' => $transfer['pallets'],
                        'units_moved' => $transfer['units'],
                        ...($transfer['serials'] ? ['stock_serials' => $transfer['serials']] : []),
                        ...($transfer['logistic_unit_codes'] ? ['logistic_unit_codes' => $transfer['logistic_unit_codes']] : []),
                    ],
                );
            }

            $allocationSummary = collect($split['transfers'])
                ->map(fn (array $transfer): array => [
                    'location_id' => (int) $transfer['location']->id,
                    'location_code' => $transfer['location']->code,
                    'stock_pallet_id' => (int) $transfer['stock_pallet']->id,
                    'pallets' => $transfer['pallets'],
                    'units' => $transfer['units'],
                ])
                ->all();

            $this->audit->record(
                event: 'stock_batch_split_relocated',
                module: 'stock',
                description: 'Partida de stock repartida entre varias ubicaciones.',
                auditable: $source,
                user: $request->user(),
                clientId: $source->client_id,
                oldValues: $split['source_before'],
                newValues: [
                    ...$source->only([
                        'location_id',
                        'location_text',
                        'quantity_units',
                        'full_pallets',
                        'peaks_count',
                        'warehouse_pallets',
                        'active',
                    ]),
                    'allocations' => $allocationSummary,
                ],
                metadata: [
                    'item_id' => $source->item_id,
                    'sku' => $source->item?->sku,
                    'lot' => $source->lot,
                    'pallets_moved' => collect($split['transfers'])->sum('pallets'),
                    'destination_count' => count($split['transfers']),
                ],
                correlationId: $correlationId,
                severity: 'important',
            );

            return $split;
        }, 3);

        $palletsMoved = collect($result['transfers'])->sum('pallets');
        $destinationCount = count($result['transfers']);

        return redirect()
            ->route('stock.relocations.create', [
                'client_id' => $request->clientId(),
                'item_id' => $request->itemId(),
            ] + $request->safe()->only(['location_state', 'origin_warehouse_id']))
            ->with(
                'status',
                $palletsMoved > 0
                    ? sprintf('Reubicacion repartida correctamente: %d palets en %d ubicaciones. El stock total no ha cambiado.', $palletsMoved, $destinationCount)
                    : sprintf('Reubicación repartida correctamente: %d unidades en %d ubicaciones.', collect($result['transfers'])->sum('units'), $destinationCount),
            );
    }

    /** @return array<string, mixed> */
    private function transferSnapshot(
        StockPallet $stockPallet,
        int $units,
        int $pallets,
        ?int $warehouseId,
        ?int $locationId,
    ): array {
        return [
            ...$this->movements->snapshot($stockPallet),
            'warehouse_id' => $warehouseId,
            'location_id' => $locationId,
            'units' => $units,
            'full_pallets' => $pallets,
            'warehouse_pallets' => $pallets,
            'peaks' => array_fill(0, StockPallet::MAX_PEAK_COLUMNS, 0),
            'active' => true,
        ];
    }

    /** @return Collection<int, Client> */
    private function clientsWithStock(User $actor): Collection
    {
        return Client::query()
            ->where('active', true)
            ->whereHas('stockPallets', fn (Builder $query) => $this->relocatableScope($query, $actor))
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, Item> */
    private function itemsWithStock(int $clientId, User $actor): Collection
    {
        return Item::query()
            ->where('client_id', $clientId)
            ->whereHas('stockPallets', fn (Builder $query) => $this->relocatableScope($query, $actor))
            ->orderBy('sku')
            ->get();
    }

    private function relocatableStock(int $clientId, int $itemId, User $actor): Builder
    {
        $query = StockPallet::query()
            ->with(['item', 'client', 'location.warehouse', 'unlocatedWarehouse'])
            ->where('client_id', $clientId)
            ->where('item_id', $itemId);

        $this->relocatableScope($query, $actor);

        return $query
            ->orderBy('lot')
            ->orderBy('location_text')
            ->orderBy('id');
    }

    /** @return Collection<int, Location> */
    private function destinationLocations(int $clientId, User $actor): Collection
    {
        $locations = $this->locations->compatibleLocationOptionsForClient($clientId);
        if ($actor->isWarehouseOperator()) {
            $allowed = OperatorAccess::pairs($actor)->where('allowed_scope.client_id', $clientId)->pluck('allowed_scope.warehouse_id');
            $locations = $locations->whereIn('warehouse_id', $allowed)->values();
        }

        return $locations;
    }

    private function relocatableScope(Builder $query, User $actor): void
    {
        if ($actor->isWarehouseOperator()) {
            OperatorAccess::stock($query, $actor);
        }

        $query
            ->where('active', true)
            ->where(function (Builder $scope): void {
                $scope
                    ->where('quantity_units', '>', 0)
                    ->orWhere('full_pallets', '>', 0)
                    ->orWhere('warehouse_pallets', '>', 0)
                    ->orWhereNotNull('additional_peaks');

                foreach (range(1, StockPallet::MAX_PEAK_COLUMNS) as $peakNumber) {
                    $scope->orWhere('peak_'.$peakNumber, '>', 0);
                }
            });
    }
}
