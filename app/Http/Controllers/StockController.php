<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateStockPalletRequest;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Stock\StockBatchRelocationService;
use App\Services\Stock\StockExportService;
use App\Support\OperationalTable;
use App\Support\OperatorAccess;
use App\Support\Stock\StockOverviewBuilder;
use App\Support\WmsNavigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockController extends Controller
{
    public function __construct(
        private readonly StockOverviewBuilder $overviewBuilder,
        private readonly StockExportService $exportService,
        private readonly InventoryMovementService $movements,
        private readonly AuditLogService $audit,
        private readonly LocationIntegrityService $locations,
        private readonly StockBatchRelocationService $relocations,
    ) {}

    public function index(Request $request): View|StreamedResponse
    {
        $user = $request->user();
        $operator = $user->isWarehouseOperator();
        $isClient = $user?->hasRole(Role::CLIENTE) === true;

        abort_if($isClient && $user->client_id === null, 403);
        if ($operator) {
            $warehouseId = $request->integer('warehouse_id');
            $clientId = $request->integer('client_id');
            abort_if($warehouseId > 0 && ! OperatorAccess::warehouses($user)
                ->where('warehouse_operator.warehouse_id', $warehouseId)->exists(), 404);
            abort_if($clientId > 0 && ! OperatorAccess::clients($user)
                ->where('allowed_scope.client_id', $clientId)->exists(), 404);
            abort_if($clientId > 0 && $warehouseId > 0 && ! OperatorAccess::canUse($user, $clientId, $warehouseId), 404);
        }

        $listFilters = $request->only([
            'client_id',
            'item_id',
            'search',
            'lot',
            'only_peaks',
            'per_page',
            'stock_state',
            'batch_status',
            'stock_category',
            'availability_state',
            'location',
            'location_id',
            'location_state',
            'warehouse_id',
            'sort',
        ]);
        if ($request->query('export') === 'csv') {
            abort_if($operator, 403);
            $headers = ['SKU', 'Descripción', 'Lote', 'Estado de partida', 'Unidades', 'Palés', 'Picos'];

            return OperationalTable::streamCsv(
                'stock-listado-filtrado.csv',
                $isClient ? [...$headers, 'Reservadas', 'Preparadas', 'Disponibles'] : $headers,
                $this->overviewBuilder->operationalExport($user, $listFilters),
                fn (array $row): array => [
                    $row['sku'], $row['description'], $row['lot_label'], $row['batch_status_label'],
                    $row['quantity_units'], $row['full_pallets'], $row['peaks_count'],
                    ...($isClient ? [$row['reserved_units'] ?? 0, $row['prepared_units'] ?? 0, $row['available_units'] ?? 0] : []),
                ],
            );
        }
        $overview = $this->overviewBuilder->build($user, $listFilters);
        $user?->loadMissing('client');
        $canFilterClients = $user?->canAccessRole(Role::ALMACEN) === true;
        $canAdjustStock = $user?->canAccessRole(Role::SUPERADMIN) === true;
        $canSeeStorageOccupancy = ! $isClient || (bool) ($user?->client?->show_storage_occupancy_to_client ?? false);
        $canSeeStockTotal = ! $isClient || (bool) ($user?->client?->show_stock_total_to_client ?? false);
        $exportClientId = $overview['filters']['client_id'];

        return view('stock.index', [
            'rows' => $overview['rows'],
            'paginator' => $overview['paginator'],
            'operationalTable' => (object) [
                'status' => $overview['filters']['stock_state'],
                'statuses' => ['with_stock' => 'Con stock', 'without_stock' => 'Sin stock'],
                'sort' => $overview['filters']['sort'],
                'sorts' => ['lot-asc' => ['Lote A–Z'], 'lot-desc' => ['Lote Z–A']],
            ],
            'operationalCounts' => $this->overviewBuilder->operationalCounts($user, $listFilters),
            'operationalFilters' => $overview['filterQuery'],
            'summary' => $overview['summary'],
            'filters' => $overview['filters'],
            'clients' => $canFilterClients
                ? Client::query()->when($operator, fn (Builder $clients) => $clients->whereIn('id', OperatorAccess::clients($user)))
                    ->orderBy('name')->get()
                : collect(),
            'warehouses' => $isClient ? collect() : Warehouse::query()
                ->when($operator, fn (Builder $warehouses) => $warehouses->whereIn('id', OperatorAccess::warehouses($user)))
                ->when($exportClientId, fn (Builder $query, int $clientId) => $query->where(fn (Builder $scope) => $scope
                    ->where('client_id', $clientId)
                    ->orWhere(fn (Builder $shared) => $shared->whereNull('client_id')
                        ->where(fn (Builder $stockScope) => $stockScope
                            ->whereHas('locations.stockPallets', fn (Builder $stock) => $stock->where('client_id', $clientId))
                            ->orWhereHas('unlocatedStockPallets', fn (Builder $stock) => $stock->where('client_id', $clientId))))))
                ->orderByDesc('active')->orderBy('name')->orderBy('id')->get(['id', 'name', 'code', 'active']),
            'isClient' => $isClient,
            'isOperator' => $operator,
            'availabilityFilters' => StockOverviewBuilder::CLIENT_AVAILABILITY_FILTERS,
            'canFilterClients' => $canFilterClients,
            'canAdjustStock' => $canAdjustStock,
            'canSeeStorageOccupancy' => $canSeeStorageOccupancy,
            'canSeeStockTotal' => $canSeeStockTotal,
            'canExportStock' => ! $operator && $exportClientId !== null,
            'exportClientId' => $exportClientId,
            'pageTitle' => $isClient ? 'STOCK' : 'Stock actual',
            'pageSubtitle' => $isClient
                ? 'Consulta tus existencias, lotes, pallets y picos disponibles.'
                : 'Consulta existencias, lotes, pallets y picos operativos.',
            'itemSearchEndpoint' => route('ajax.items'),
            'lotSearchEndpoint' => route('ajax.lots'),
            'locationSearchEndpoint' => route('ajax.locations'),
            'navigationSections' => WmsNavigation::sectionsForUser($user),
        ]);
    }

    public function export(Request $request, string $format): Response
    {
        $user = $request->user();

        abort_if($user?->hasRole(Role::CLIENTE) && $user->client_id === null, 403);
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf'], true), 404);

        $clientId = $this->overviewBuilder->resolveExportClientId($user, $request->query('client_id'));

        if ($clientId === null) {
            return redirect()
                ->route('stock.index', $request->query())
                ->with('status', 'Selecciona un cliente para poder exportar su stock.');
        }

        $client = Client::query()->findOrFail($clientId);
        $rows = $this->exportService->rows($clientId);

        return match ($format) {
            'xlsx' => $this->exportService->toXlsxResponse($client, $rows),
            'csv' => $this->exportService->toCsvResponse($client, $rows),
            default => $this->exportService->toPdfResponse($client, $rows),
        };
    }

    public function edit(Request $request, StockPallet $stockPallet): View
    {
        abort_unless($request->user()?->canAccessRole(Role::ALMACEN), 403);

        $stockPallet->loadMissing(['client', 'item', 'location.warehouse', 'unlocatedWarehouse']);

        return view('stock.edit', [
            'stockPallet' => $stockPallet,
            'locations' => $this->locations->canonicalActiveLocationsForStock($stockPallet)
                ->when($stockPallet->unlocated_warehouse_id, fn ($locations, int $warehouseId) => $locations->where('warehouse_id', $warehouseId)),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function update(UpdateStockPalletRequest $request, StockPallet $stockPallet): RedirectResponse
    {
        abort_unless($request->user()?->canAccessRole(Role::ALMACEN), 403);

        DB::transaction(function () use ($request, $stockPallet): void {
            $correlationId = $this->audit->correlationId();
            $location = $request->locationId() !== null
                ? Location::query()->findOrFail($request->locationId())
                : null;
            $stockPallet = $this->relocations->lockForRelocation((int) $stockPallet->id, $location, 'location_id');
            $before = $this->movements->snapshot($stockPallet);
            $oldValues = $stockPallet->only(['location_id', 'location_text']);

            DB::table('stock_pallets')->where('id', $stockPallet->id)->update([
                'location_id' => $location?->id,
                'location_text' => $location?->code,
                'unlocated_warehouse_id' => $location === null
                    ? ($stockPallet->location?->warehouse_id ?? $stockPallet->unlocated_warehouse_id)
                    : null,
                'updated_at' => now(),
            ]);

            $fresh = $stockPallet->fresh(['client', 'item', 'location.warehouse']);
            $after = $this->movements->snapshot($fresh);

            $this->movements->record(
                before: $before,
                after: $after,
                movementType: InventoryMovement::TRANSFER,
                idempotencyKey: "stock-manual:{$stockPallet->id}:{$correlationId}",
                correlationId: $correlationId,
                source: $fresh,
                user: $request->user(),
                metadata: ['reason' => 'Edicion directa de ubicacion de partida de stock.'],
            );
            $this->audit->record(
                event: 'stock_batch_location_updated',
                module: 'stock',
                description: 'Ubicacion de partida de stock actualizada manualmente.',
                auditable: $fresh,
                user: $request->user(),
                clientId: $fresh->client_id,
                oldValues: $oldValues,
                newValues: $fresh->only(array_keys($oldValues)),
                correlationId: $correlationId,
                severity: 'important',
            );
        }, 3);

        return redirect()
            ->route('stock.index', ['client_id' => $stockPallet->client_id])
            ->with('status', 'Ubicacion de la partida actualizada correctamente.');
    }
}
