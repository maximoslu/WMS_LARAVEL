<?php

namespace App\Services\WarehouseVisual;

use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

final class VisualAccess
{
    public function unrestricted(User $actor): bool
    {
        return $actor->isSuperAdmin() && $actor->client_id === null;
    }

    /** The caller first resolves the warehouse from warehouses($actor). */
    public function canReadCapacity(User $actor, Warehouse $warehouse): bool
    {
        return $actor->client_id === null && ($this->unrestricted($actor) || $warehouse->client_id !== null);
    }

    /** A client-specific view cannot include physical facts attributable to another client. */
    public function hasForeignCapacityFacts(Warehouse $warehouse): bool
    {
        $clientId = $warehouse->client_id;
        if ($clientId === null) {
            return true;
        }

        return StockPallet::query()->withPhysicalStock()->whereIn('location_id', $warehouse->locations()->select('id'))
            ->where(fn (Builder $stock) => $stock->where('client_id', '<>', $clientId)
                ->orWhereHas('item', fn (Builder $item) => $item->where('client_id', '<>', $clientId))
                ->orWhereHas('logisticUnits', fn (Builder $units) => $units->inStock()->where('client_id', '<>', $clientId)))->exists()
            || DB::table('stock_putaways as hold')->join('operational_tasks as task', 'task.id', '=', 'hold.operational_task_id')
                ->join('logistic_units as unit', 'unit.id', '=', 'hold.logistic_unit_id')
                ->whereIn('hold.held_location_id', $warehouse->locations()->select('id'))
                ->where(fn (Query $commitment) => $commitment->where('task.client_id', '<>', $clientId)
                    ->orWhere('unit.client_id', '<>', $clientId))->exists();
    }

    public function warehouses(User $actor): Builder
    {
        return Warehouse::query()->where('warehouses.active', true)
            ->when(! $this->unrestricted($actor), fn (Builder $query) => $query->whereExists(
                $this->scopes($actor)->selectRaw('1')->whereColumn('warehouse_id', 'warehouses.id')
                    ->where(fn (Builder $allowed) => $allowed->whereNull('warehouses.client_id')
                        ->orWhereColumn('operational_task_scopes.client_id', 'warehouses.client_id'))
            ));
    }

    public function clients(User $actor, Warehouse $warehouse): Builder
    {
        return Client::query()
            ->when(! $this->unrestricted($actor) && $warehouse->client_id !== null, fn (Builder $query) => $query->whereKey($warehouse->client_id))
            ->when(! $this->unrestricted($actor), fn (Builder $query) => $query->whereIn('id',
                $this->scopes($actor)->where('warehouse_id', $warehouse->id)->select('client_id')
            ));
    }

    private function scopes(User $actor): Builder
    {
        return OperationalTaskScope::query()->where('user_id', $actor->id)->where('enabled', true)
            ->when($actor->client_id !== null, fn (Builder $query) => $query->where('client_id', $actor->client_id))
            ->whereIn('client_id', Client::query()->where('active', true)->select('id'));
    }
}
