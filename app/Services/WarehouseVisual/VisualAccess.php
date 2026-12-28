<?php

namespace App\Services\WarehouseVisual;

use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;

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

    public function warehouses(User $actor): Builder
    {
        return Warehouse::query()->where('active', true)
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
