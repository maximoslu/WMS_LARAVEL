<?php

namespace App\Services\Mobile;

use App\Models\InventoryMovement;
use App\Models\Role;
use App\Models\StockInventoryCountLine;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\BlindStockCount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

final class MobileCountDiscrepancies
{
    public function __construct(
        private readonly BlindStockCount $counts,
        private readonly TaskAccess $access,
    ) {}

    public function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.inventory_count_discrepancies') === true;
    }

    public function allowsRole(User $actor): bool
    {
        return $actor->active && $actor->portal_permissions === null && $actor->canAccessRole(Role::ADMINISTRACION);
    }

    public function scopes(User $actor): array
    {
        if (! $this->enabled() || ! $this->allowsRole($actor)) {
            return [];
        }

        return $this->visible($actor)
            ->select([
                'company.id as client_id', 'company.name as client_name',
                'site.id as warehouse_id', 'site.name as warehouse_name',
            ])->distinct()->orderBy('company.id')->orderBy('site.id')->limit(100)->get()
            ->map(fn (StockInventorySession $count): array => [
                'clientId' => (string) $count->client_id, 'clientName' => $count->client_name,
                'warehouseId' => (string) $count->warehouse_id, 'warehouseName' => $count->warehouse_name,
            ])->all();
    }

    public function index(User $actor, int $clientId, int $warehouseId, int $page, int $limit): array
    {
        $records = $this->forPair($actor, $clientId, $warehouseId)->orderByDesc('stock_inventory_sessions.completed_at')
            ->orderByDesc('stock_inventory_sessions.id')->simplePaginate($limit, page: $page);

        return $this->page($records, $records->getCollection()->map($this->summary(...))->all());
    }

    public function show(User $actor, int $clientId, int $warehouseId, string $count, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $clientId, $warehouseId, $count, $page, $limit): array {
            $record = $this->forPair($actor, $clientId, $warehouseId)->findOrFail($count);
            $records = $this->discrepancies($record->countLines()->getQuery())
                ->select('stock_inventory_count_lines.*')
                ->addSelect(['verified_movement_id' => InventoryMovement::query()->select('inventory_movements.id')
                    ->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
                    ->where('source_type', $record->getMorphClass())->where('source_id', $record->id)
                    ->where('movement_type', InventoryMovement::MANUAL_ADJUSTMENT)
                    ->whereColumn('id', 'stock_inventory_count_lines.movement_id')
                    ->whereColumn('source_line_id', 'stock_inventory_count_lines.id')])
                ->with(['inventoryLocation:id,location_code', 'readings' => fn ($readings) => $readings
                    ->select('id', 'stock_inventory_count_line_id', 'version', 'round', 'physical_units')
                    ->whereExists(fn (QueryBuilder $lines) => $lines->selectRaw('1')->from('stock_inventory_count_lines as line')
                        ->whereColumn('line.id', 'stock_inventory_readings.stock_inventory_count_line_id')
                        ->whereColumn('line.version', 'stock_inventory_readings.version'))])
                ->orderBy('stock_inventory_count_lines.id')->simplePaginate($limit, page: $page);

            return ['count' => $this->summary($record)] + $this->page($records, $records->getCollection()->map($this->line(...))->all());
        });
    }

    private function visible(User $actor): Builder
    {
        return $this->access->withinScopes($this->counts->clientSessions($actor), $actor, 'stock_inventory_sessions', 'scope_filters->warehouse_id')
            ->join('clients as company', 'company.id', '=', 'stock_inventory_sessions.client_id')
            ->join('warehouses as site', 'site.id', '=', 'stock_inventory_sessions.scope_filters->warehouse_id')
            ->where('stock_inventory_sessions.status', StockInventorySession::STATUS_COMPLETED)
            ->whereNotNull('stock_inventory_sessions.completed_at')->whereHas('countLines', $this->discrepancies(...));
    }

    private function forPair(User $actor, int $clientId, int $warehouseId): Builder
    {
        abort_unless($this->enabled(), 404);
        abort_unless($this->allowsRole($actor), 403);
        abort_unless($this->access->allows($actor, $clientId, $warehouseId), 404);

        return $this->visible($actor)->where('stock_inventory_sessions.client_id', $clientId)->where('site.id', $warehouseId)
            ->select([
                'stock_inventory_sessions.id', 'stock_inventory_sessions.client_id', 'stock_inventory_sessions.completed_at',
                'stock_inventory_sessions.scope_filters', 'company.name as client_name', 'site.id as warehouse_id',
                'site.name as warehouse_name',
            ])->withCount(['countLines as discrepancy_lines' => $this->discrepancies(...)]);
    }

    private function discrepancies(Builder $lines): Builder
    {
        return $lines->whereIn('stock_inventory_count_lines.state', ['adjusted', 'dismissed'])
            ->whereHas('inventoryLocation', fn (Builder $location) => $location
                ->whereColumn('stock_inventory_locations.stock_inventory_session_id', 'stock_inventory_count_lines.stock_inventory_session_id')
                ->whereExists(fn (QueryBuilder $source) => $source->selectRaw('1')->from('stock_inventory_sessions as count_source')
                    ->whereColumn('count_source.id', 'stock_inventory_count_lines.stock_inventory_session_id')
                    ->whereColumn('count_source.client_id', 'stock_inventory_locations.client_id')
                    ->whereColumn('count_source.scope_filters->warehouse_id', 'stock_inventory_locations.warehouse_id')));
    }

    private function summary(StockInventorySession $count): array
    {
        return [
            'id' => (string) $count->id, 'clientId' => (string) $count->client_id, 'clientName' => $count->client_name,
            'warehouseId' => (string) $count->warehouse_id, 'warehouseName' => $count->warehouse_name,
            'zone' => $count->scope_filters['zone'] ?? null,
            'completedAt' => $count->completed_at->utc()->toIso8601ZuluString(),
            'discrepancyLines' => (int) $count->discrepancy_lines,
        ];
    }

    private function line(StockInventoryCountLine $line): array
    {
        ['first' => $first, 'second' => $second, 'delta' => $delta] = $line->comparison();

        return [
            'id' => (string) $line->id, 'location' => $line->inventoryLocation->location_code, 'sku' => $line->identity['sku'],
            'lot' => $line->identity['lot'] ?? null, 'logisticUnit' => $line->identity['label'] ?? null,
            'state' => $line->state, 'serialTracked' => $line->capturesSerials(), 'expectedUnits' => (int) $line->expected_units,
            'firstUnits' => $first?->physical_units, 'secondUnits' => $second?->physical_units, 'deltaUnits' => $delta,
            'movementId' => $line->verified_movement_id === null ? null : (string) $line->verified_movement_id,
        ];
    }

    private function page(Paginator $page, array $items): array
    {
        return [
            'items' => $items, 'page' => $page->currentPage(),
            'nextPage' => $page->hasMorePages() && $page->currentPage() < 1000 ? $page->currentPage() + 1 : null,
        ];
    }
}
