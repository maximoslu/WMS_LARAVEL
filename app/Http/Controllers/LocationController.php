<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateLocationMatrixRequest;
use App\Http\Requests\CreateLocationRangeRequest;
use App\Http\Requests\PurgeLocationsRequest;
use App\Http\Requests\StoreLocationRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Services\Locations\LocationCatalogService;
use App\Services\Locations\LocationManagementSelection;
use App\Support\Locations\LocationCode;
use App\Support\OperatorAccess;
use App\Support\WmsNavigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LocationController extends Controller
{
    public function __construct(
        private readonly LocationCatalogService $catalog,
        private readonly LocationManagementSelection $selection,
    ) {}

    public function index(Request $request, PalletCapacity $pallets): View|RedirectResponse
    {
        $filters = $this->selection->filters($request->query());
        if ($request->user()->isWarehouseOperator()) {
            return $this->operatorCatalog($request, $filters);
        }
        abort_unless($request->user()->can('manage-warehouse-structures'), 403);

        $physical = $this->selection->query($filters)
            ->with(['warehouse'])
            ->orderBy('warehouse_id');
        $locations = LocationCode::applyNaturalOrder($physical)->paginate(20)->withQueryString();
        if ($locations->currentPage() > $locations->lastPage()) {
            return to_route('locations.index', [...$filters, 'page' => $locations->lastPage()]);
        }

        $pending = $this->warehousesWithPendingStock($filters['warehouse_id']);
        $pendingIds = $pending->where('unlocated_count', '>', 0)->pluck('id')->flip();
        $warehouses = $this->warehouseOptions()->filter(fn (Warehouse $warehouse) => $warehouse->active
            || $warehouse->id === $filters['warehouse_id'] || $pendingIds->has($warehouse->id));
        $virtual = $this->virtualWarehouses($filters, $pending);
        $scope = $this->selection->query($this->selection->filters(['warehouse_id' => $filters['warehouse_id'], 'status' => 'all']))
            ->get(['id', 'active'])->keyBy('id');
        $visibleIds = $locations->getCollection()->modelKeys();
        $capacity = $pallets->read($scope->keys()->merge($visibleIds)->unique()->values()->all());
        $inScope = $capacity->only($scope->keys());
        $restrictions = LocationCapacitySetting::query()->whereIntegerInRaw('location_id', $scope->keys()->all())
            ->where('facts->use->status', 'accredited')->whereIn('facts->use->value', ['blocked', 'quarantine'])
            ->pluck('location_id')->flip();
        $summary = [
            'physical' => $scope->count(),
            'occupied' => $inScope->where('has_stock', true)->count(),
            'available' => $inScope->filter(fn (array $row, int $id) => $scope[$id]->active
                && ! $restrictions->has($id) && $row['available'] > 0)->count(),
            'full' => $inScope->filter(fn (array $row) => $row['max'] !== null && $row['occupied'] !== null
                && $row['occupied'] >= $row['max'])->count(),
            'unlocated' => $pending->sum('unlocated_count'),
        ];
        $linked = $locations->getCollection()->groupBy('warehouse_id')
            ->map(fn (Collection $entries, int $id) => collect(WarehousePlanRevision::currentPublished($id)?->geometry['features'] ?? [])
                ->filter(fn (array $feature) => isset($feature['location_id']))
                ->keyBy('location_id')->all());

        $dimensions = [];
        foreach (['aisle', 'rack', 'zone'] as $field) {
            $dimensions[$field] = Location::query()->catalog()
                ->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->when($filters['warehouse_id'], fn (Builder $locations, int $id) => $locations->where('warehouse_id', $id))
                ->whereNotNull($field)->where($field, '<>', '')->distinct()->orderBy($field)->pluck($field);
        }

        return view('locations.index', [
            'locations' => $locations,
            'warehouses' => $warehouses,
            'virtualWarehouses' => $virtual,
            'capacity' => $capacity,
            'summary' => $summary,
            'dimensions' => $dimensions,
            'linked' => $linked,
            'filters' => $filters,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    private function operatorCatalog(Request $request, array $filters): View
    {
        $actor = $request->user();
        $warehouses = Warehouse::query()->whereIn('id', OperatorAccess::warehouses($actor))->orderBy('name')->get();
        abort_if($filters['warehouse_id'] > 0 && ! $warehouses->contains('id', $filters['warehouse_id']), 404);
        $filters['occupancy'] = '';
        $filters['status'] = 'active';
        $locations = $this->selection->query($filters)->whereIn('warehouse_id', $warehouses->modelKeys())
            ->with('warehouse')->orderBy('warehouse_id');

        return view('locations.operator-catalog', [
            'locations' => LocationCode::applyNaturalOrder($locations)->paginate(25)->withQueryString(),
            'filters' => $filters,
            'warehouses' => $warehouses,
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function previewSelection(Request $request): JsonResponse
    {
        return $this->selectionResponse($request, false);
    }

    public function applySelection(Request $request): JsonResponse
    {
        return $this->selectionResponse($request, true);
    }

    private function selectionResponse(Request $request, bool $apply): JsonResponse
    {
        $data = $request->validate([
            'action' => 'required|in:activate,deactivate,retire',
            'all' => 'required|boolean',
            'ids' => 'sometimes|array|list|max:5000',
            'ids.*' => 'integer|min:1|distinct',
            'excluded' => 'sometimes|array|list|max:5000',
            'excluded.*' => 'integer|min:1|distinct',
            'filters' => 'sometimes|array:'.implode(',', LocationManagementSelection::FILTER_FIELDS),
            'filters.warehouse_id' => 'nullable|integer|min:0',
            'token' => $apply ? 'required|string|max:1024' : 'prohibited',
            'confirm_stock' => 'sometimes|boolean',
        ]);

        return response()->json($this->selection->run(
            $request->user(),
            $data['action'],
            $this->selection->filters($data['filters'] ?? []),
            ['all' => $request->boolean('all'), 'ids' => $data['ids'] ?? [], 'excluded' => $data['excluded'] ?? []],
            $data['token'] ?? null,
            $request->boolean('confirm_stock'),
        ))->header('Cache-Control', 'private, no-store');
    }

    private function warehousesWithPendingStock(int $warehouseId): Collection
    {
        return Warehouse::query()
            ->when($warehouseId, fn (Builder $sites, int $id) => $sites->whereKey($id))
            ->withCount(['unlocatedStockPallets as unlocated_count' => fn (Builder $stock) => $stock->withPhysicalStock()])
            ->orderBy('name')->orderBy('code')->orderBy('id')->get()
            ->filter(fn (Warehouse $warehouse) => $warehouseId > 0 || $warehouse->active || $warehouse->unlocated_count > 0);
    }

    private function virtualWarehouses(array $filters, Collection $warehouses): Collection
    {
        if ($filters['status'] === 'inactive' || array_filter([$filters['aisle'], $filters['rack'], $filters['zone']], fn (string $value) => $value !== '')
            || ($filters['search'] !== '' && ! str_contains('SIN UBICAR · MERCANCÍA PENDIENTE DE UBICAR', mb_strtoupper($filters['search'])))) {
            return collect();
        }

        return $warehouses->filter(fn (Warehouse $warehouse) => match ($filters['occupancy']) {
            'occupied' => $warehouse->unlocated_count > 0,
            'empty' => $warehouse->unlocated_count === 0,
            default => true,
        });
    }

    public function create(Request $request): View
    {
        return view('locations.create', [
            'location' => new Location([
                'active' => true,
            ]),
            'warehouses' => $this->warehouseOptions(),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
            'locationTypes' => $this->catalog->typeOptions(),
        ]);
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        $payload = $this->payload($request->validated());
        DB::transaction(function () use ($payload): void {
            $this->lockLegacyWarehouse($payload['warehouse_id']);
            Location::query()->create($payload);
        }, 3);

        return redirect()
            ->route('locations.index')
            ->with('status', 'Ubicacion creada correctamente.');
    }

    public function edit(Request $request, Location $location, LocationAccreditation $accreditation): View
    {
        abort_if($location->retired(), 404);

        return view('locations.edit', [
            'canConfigureCapacity' => $accreditation->canConfigure($request->user(), $location->warehouse),
            'location' => $location,
            'warehouses' => $this->warehouseOptions(),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
            'locationTypes' => $this->catalog->typeOptions(),
        ]);
    }

    public function update(UpdateLocationRequest $request, Location $location): RedirectResponse
    {
        DB::transaction(function () use ($request, $location): void {
            Warehouse::query()->lockForUpdate()->findOrFail($location->warehouse_id);
            $current = Location::query()->lockForUpdate()->findOrFail($location->id);
            abort_if($current->warehouse_id !== $location->warehouse_id || $current->retired(), 409);
            $current->fill($this->payload($request->validated()));
            if ($current->isDirty(['warehouse_id', 'code', 'name', 'zone', 'aisle', 'rack', 'level', 'position'])) {
                abort_if($current->isDirty('warehouse_id'), 422, 'Gestiona la retirada y alta en el Diseñador para cambiar de nave.');
                $this->requireUnmanaged($current);
            }
            abort_if($current->isDirty('active'), 422, 'Cambia el estado desde el catálogo con previsualización.');
            $current->save();
        });

        return redirect()
            ->route('locations.index')
            ->with('status', 'Ubicacion actualizada correctamente.');
    }

    public function storeRange(CreateLocationRangeRequest $request): RedirectResponse
    {
        $result = DB::transaction(function () use ($request): array {
            $this->lockLegacyWarehouse($request->warehouseId());

            return $this->catalog->createRange(
                warehouseId: $request->warehouseId(),
                type: $request->type(),
                from: $request->from(),
                to: $request->to(),
                apply: true,
            );
        }, 3);

        return redirect()
            ->route('locations.index', ['warehouse_id' => $request->warehouseId()])
            ->with('status', sprintf(
                'Rango procesado: %d creadas, %d ya existentes, %d errores.',
                $result['created'],
                $result['existing'],
                $result['errors'],
            ));
    }

    public function storeMatrix(CreateLocationMatrixRequest $request): RedirectResponse
    {
        $result = DB::transaction(function () use ($request): array {
            $this->lockLegacyWarehouse($request->warehouseId());

            return $this->catalog->createMatrix(
                warehouseId: $request->warehouseId(),
                prefix: $request->prefix(),
                moduleFrom: $request->moduleFrom(),
                moduleTo: $request->moduleTo(),
                levels: $request->levels(),
            );
        }, 3);

        return redirect()
            ->route('locations.index', ['warehouse_id' => $request->warehouseId()])
            ->with('status', sprintf(
                'Matriz procesada: %d creadas, %d ya existentes.',
                $result['created'],
                $result['existing'],
            ));
    }

    public function purge(PurgeLocationsRequest $request): RedirectResponse
    {
        return to_route('locations.index', ['warehouse_id' => $request->warehouseId(), 'status' => 'all'])
            ->with('status', 'Selecciona los resultados del filtro y revisa el impacto antes de eliminar.');
    }

    public function toggleActive(Location $location): RedirectResponse
    {
        return $this->reviewLocation($location);
    }

    public function destroy(Location $location): RedirectResponse
    {
        return $this->reviewLocation($location);
    }

    private function reviewLocation(Location $location): RedirectResponse
    {
        abort_if($location->retired(), 409, 'La ubicación pertenece al catálogo histórico.');

        return to_route('locations.index', ['warehouse_id' => $location->warehouse_id, 'search' => $location->code, 'status' => 'all'])
            ->with('status', 'Selecciona la ubicación y revisa el impacto antes de confirmar.');
    }

    private function lockLegacyWarehouse(int $warehouseId): void
    {
        Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($warehouseId);
        if (WarehousePlanRevision::query()->where('warehouse_id', $warehouseId)->exists()) {
            throw ValidationException::withMessages(['warehouse_id' => 'Esta nave ya tiene un plano. Crea sus ubicaciones desde el Diseñador.']);
        }
    }

    private function requireUnmanaged(Location $location): void
    {
        abort_if($location->retired(), 409, 'La ubicación pertenece al catálogo histórico.');
        if (WarehousePlanRevision::query()->where('warehouse_id', $location->warehouse_id)->exists()) {
            throw ValidationException::withMessages(['code' => 'Gestiona los datos físicos y la vinculación desde el Diseñador de nave.']);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function payload(array $validated): array
    {
        if (in_array(LocationCode::normalize($validated['code']), ['SIN UBICAR', 'SIN-UBICAR'], true)) {
            throw ValidationException::withMessages(['code' => 'SIN UBICAR es el destino virtual reservado de cada nave.']);
        }

        return $this->catalog->payload(
            warehouseId: (int) $validated['warehouse_id'],
            type: (string) ($validated['type'] ?? 'libre'),
            code: (string) $validated['code'],
            name: $validated['name'] ?? null,
            zone: $validated['zone'] ?? null,
            aisle: $validated['aisle'] ?? null,
            rack: $validated['rack'] ?? null,
            level: $validated['level'] ?? null,
            position: $validated['position'] ?? null,
            active: (bool) ($validated['active'] ?? false),
        );
    }

    /** @return Collection<int, Warehouse> */
    private function warehouseOptions(): Collection
    {
        return Warehouse::query()->with('client')->orderBy('name')->get();
    }
}
