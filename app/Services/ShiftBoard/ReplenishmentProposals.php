<?php

namespace App\Services\ShiftBoard;

use App\Models\OperationalTask;
use App\Models\PickingReplenishmentRule;
use App\Models\User;
use App\Services\Locations\LocationIntegrityService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\PickingReplenishments;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

final class ReplenishmentProposals
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly PickingReplenishments $replenishments,
        private readonly LocationIntegrityService $integrity,
    ) {}

    public function read(User $actor, ?int $clientId = null, ?int $warehouseId = null): Collection
    {
        if (! PickingReplenishments::enabled()) {
            return collect();
        }

        $table = 'picking_replenishment_rules';
        $rules = $this->access->withinScopes(PickingReplenishmentRule::query(), $actor, $table)
            ->when($clientId !== null, fn ($query) => $query->where("$table.client_id", $clientId))
            ->when($warehouseId !== null, fn ($query) => $query->where("$table.warehouse_id", $warehouseId))
            ->whereHas('client', fn ($query) => $query->whereNotNull('stock_reservations_enabled_at'))
            ->whereHas('item', fn ($query) => $query->whereColumn('items.client_id', "$table.client_id")
                ->where('active', true)->where('merchandise_management_mode', 'units'))
            ->whereColumn('reserve_location_id', '<>', 'picking_location_id')
            ->whereDoesntHave('open')
            ->whereExists(fn (Builder $stock) => $stock->selectRaw('1')->from('stock_pallets as batch')
                ->whereColumn('batch.client_id', "$table.client_id")->whereColumn('batch.item_id', "$table.item_id")
                ->whereColumn('batch.location_id', "$table.reserve_location_id")
                ->where('batch.active', true)->where('batch.quantity_units', '>', 0))
            ->whereNotExists(fn (Builder $tasks) => $tasks->selectRaw('1')->from('stock_putaways as putaway')
                ->join('operational_tasks as task', 'task.id', '=', 'putaway.operational_task_id')
                ->join('inventory_movements as receipt', 'receipt.id', '=', 'putaway.receipt_movement_id')
                ->whereColumn('task.client_id', "$table.client_id")->whereColumn('task.warehouse_id', "$table.warehouse_id")
                ->whereColumn('receipt.item_id', "$table.item_id")
                ->whereColumn('putaway.replenishment_destination_id', "$table.picking_location_id")
                ->where('task.status', '<>', OperationalTask::CLOSED))
            ->with(['client', 'item'])->lazyById(50);

        $locations = $compatible = [];
        $proposals = collect();
        foreach ($rules as $rule) {
            if ($rule->client->allowsUnitStockDeficit()) {
                continue;
            }

            $compatible[$rule->client_id] ??= $this->integrity->compatibleLocationOptionsForClient($rule->client)->keyBy('id');
            $locations[$rule->warehouse_id] ??= $this->replenishments->locations($rule->warehouse_id)->keyBy('id');
            $allowed = $compatible[$rule->client_id];
            $origin = $locations[$rule->warehouse_id]->get($rule->reserve_location_id);
            $destination = $locations[$rule->warehouse_id]->get($rule->picking_location_id);
            if (! $origin || ! $destination || ! $allowed->has([$origin->id, $destination->id])) {
                continue;
            }

            $preview = $this->replenishments->preview($rule, $origin, $destination);
            if ($preview !== null) {
                $proposals->put($rule->id, $preview);
            }
        }

        return $proposals;
    }

    /** @param  list<int>  $ruleIds */
    public function query(array $ruleIds): Builder
    {
        return PickingReplenishmentRule::query()->whereIntegerInRaw('picking_replenishment_rules.id', $ruleIds)
            ->whereDoesntHave('open')
            ->join('items as item', 'item.id', '=', 'picking_replenishment_rules.item_id')
            ->select('picking_replenishment_rules.id as source_id', 'picking_replenishment_rules.client_id',
                'picking_replenishment_rules.warehouse_id', 'item.sku as reference')
            ->selectRaw("'reposicion' as type, NULL as reference_date, item.id as item_id, NULL as lot, NULL as quantity_units")
            ->toBase();
    }
}
