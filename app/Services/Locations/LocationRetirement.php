<?php

namespace App\Services\Locations;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LocationRetirement
{
    public const DESTINATION = 'SIN UBICAR';

    public const CONFIRMATION = 'Estas ubicaciones contienen mercancía. ¿Deseas trasladarla a SIN UBICAR y eliminar las ubicaciones seleccionadas?';

    public function __construct(
        private readonly InventoryMovementService $movements,
        private readonly RetirementTasks $tasks,
    ) {}

    /** The caller locks the warehouses and catalogue rows in the surrounding transaction. */
    public function impact(Collection $locations): array
    {
        return $this->inspect($locations)['impact'];
    }

    /** The catalogue identities and stock batch identities survive the operation. */
    public function retire(User $actor, Collection $locations, bool $confirmStock): array
    {
        abort_unless($actor->canManageWarehouseStructures(), 403);
        $locations = $locations->reject(fn (Location $location): bool => $location->retired());
        $plan = $this->inspect($locations);
        $warehouseId = $plan['warehouse_id'];
        $impact = $plan['impact'];
        abort_if($impact['blockers'] !== [], 422, 'Resuelve los conflictos operativos indicados y repite la revisión.');
        abort_if($impact['occupied'] > 0 && ! $confirmStock, 422, self::CONFIRMATION);

        $this->tasks->apply($actor, $plan['tasks']);
        $operation = (string) Str::uuid();
        foreach ($plan['stock'] as $batch) {
            $before = $this->movements->snapshot($batch);
            abort_unless($warehouseId !== null && (int) $before['warehouse_id'] === $warehouseId, 409,
                'La mercancía ya no pertenece a la nave de la retirada. Revisa de nuevo la selección.');
            $changed = DB::table('stock_pallets')->where('id', $batch->id)->where('location_id', $batch->location_id)->update([
                'location_id' => null,
                'location_text' => null,
                'unlocated_warehouse_id' => $warehouseId,
            ]);
            abort_unless($changed === 1, 409, 'La partida cambió antes de registrar su traslado.');
            $after = array_replace($before, ['location_id' => null]);
            $this->movements->record($before, $after, InventoryMovement::TRANSFER,
                'location-retirement:'.$operation.':'.$batch->id, $operation,
                user: $actor, metadata: ['reason' => 'location_retirement', 'destination' => self::DESTINATION]);
        }

        foreach (array_chunk($locations->modelKeys(), 500) as $ids) {
            DB::table('items')->whereIn('default_location_id', $ids)->update(['default_location_id' => null]);
            DB::table('locations')->where('warehouse_id', $warehouseId)->where('catalog_version', 0)->whereIn('id', $ids)
                ->update(['active' => false, 'catalog_version' => DB::raw('id')]);
        }

        return $impact + ['correlation_id' => $operation];
    }

    private function inspect(Collection $locations): array
    {
        abort_unless(DB::transactionLevel() > 0, 500);
        $locations = $locations->reject(fn (Location $location): bool => $location->retired())->sortBy('id')->values();
        $warehouses = $locations->pluck('warehouse_id')->unique();
        abort_if($warehouses->count() > 1, 422, 'La retirada debe limitarse a una sola nave.');
        $warehouseId = $warehouses->isEmpty() ? null : (int) $warehouses->first();
        $ids = $locations->modelKeys();
        $stock = StockPallet::query()->whereIn('location_id', $ids)->with(['client', 'item', 'location.warehouse'])
            ->orderBy('id')->lockForUpdate()->get();
        $units = DB::table('logistic_units')->whereIn('stock_pallet_id', $stock->modelKeys())
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $reservations = DB::table('stock_reservations')->where('remaining_units', '>', 0)
            ->where(fn (Builder $query) => $query->whereIn('stock_pallet_id', $stock->modelKeys())->orWhereIn('logistic_unit_id', $units))
            ->orderBy('id')->lockForUpdate()->get();
        $occupied = $stock->filter(fn (StockPallet $batch): bool => $batch->quantity_units > 0 || $batch->full_pallets > 0 || $batch->peaks_count > 0 || (float) $batch->warehouse_pallets > 0
        );
        $tasks = $this->tasks->inspect($warehouseId, $ids, $stock);
        $blockers = $this->blockers($ids) + $tasks['blockers'];
        $warehouses = Warehouse::query()->whereIn('id', $locations->pluck('warehouse_id'))->orderBy('id')->get()->map(
            function (Warehouse $warehouse) use ($locations, $occupied): array {
                $selected = $locations->where('warehouse_id', $warehouse->id);
                $merchandise = $occupied->whereIn('location_id', $selected->modelKeys());

                return $warehouse->only(['id', 'name', 'code']) + [
                    'locations' => $selected->count(),
                    'occupied' => $merchandise->pluck('location_id')->unique()->count(),
                    'batches' => $merchandise->count(),
                    'units' => $merchandise->sum('quantity_units'),
                    'destination' => self::DESTINATION,
                ];
            },
        )->all();
        $merchandise = $stock->groupBy(fn (StockPallet $batch): string => json_encode(
            [$batch->client_id, $batch->item_id, $batch->lot], JSON_THROW_ON_ERROR,
        ));

        return ['warehouse_id' => $warehouseId, 'stock' => $stock, 'tasks' => $tasks, 'impact' => [
            'warehouses' => $warehouses,
            'locations' => $locations->count(),
            'selected_locations' => $locations->map(fn (Location $location): array => $location->only(['id', 'code', 'name']))->all(),
            'occupied' => $occupied->pluck('location_id')->unique()->count(),
            'batches' => $stock->count(),
            'units' => $occupied->sum('quantity_units'),
            'merchandise' => $merchandise->take(25)->map(fn (Collection $batches): array => [
                'sku' => $batches->first()->item?->sku ?? 'Sin referencia',
                'client' => $batches->first()->client?->name,
                'lot' => $batches->first()->lot,
                'units' => $batches->sum('quantity_units'),
            ])->values()->all(),
            'merchandise_total' => $merchandise->count(),
            'reservations' => $reservations->count(),
            'reserved_units' => $reservations->sum('remaining_units'),
            'tasks' => $tasks['count'],
            'blockers' => $blockers,
            'blocking_dispatches' => $tasks['blocking_dispatches'],
            'fingerprint' => hash('sha256', json_encode([
                $locations->map(fn (Location $location): array => $location->getAttributes())->all(),
                $stock->map(fn (StockPallet $batch): array => $batch->getAttributes())->all(),
                $units, $reservations, $tasks['fingerprint'], $blockers,
            ], JSON_THROW_ON_ERROR)),
        ]];
    }

    private function blockers(array $ids): array
    {
        $queries = [
            'Ubicaciones protegidas por un piloto' => ['location_id', DB::table('pilot_location_write_guards')->whereIn('location_id', $ids)],
            'Entradas pendientes con destino en la selección' => ['id', DB::table('goods_receipts')
                ->whereIn('status', [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW])
                ->whereIn('id', DB::table('goods_receipt_lines')->whereIn('location_id', $ids)->select('goods_receipt_id'))],
            'Inventarios abiertos sobre estas ubicaciones' => ['id', DB::table('stock_inventory_sessions')
                ->where('status', StockInventorySession::STATUS_IN_PROGRESS)
                ->whereIn('id', DB::table('stock_inventory_locations')->whereIn('location_id', $ids)->select('stock_inventory_session_id'))],
        ];
        $blockers = [];
        foreach ($queries as $label => [$key, $query]) {
            $count = $query->orderBy($key)->lockForUpdate()->pluck($key)->count();
            if ($count > 0) {
                $blockers[$label] = $count;
            }
        }

        return $blockers;
    }
}
