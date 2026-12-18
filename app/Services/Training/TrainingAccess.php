<?php

namespace App\Services\Training;

use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\TrainingWorkspace;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class TrainingAccess
{
    public function __construct(private readonly TaskAccess $tasks) {}

    /** @return Collection<int, TrainingWorkspace> */
    public function visible(User $actor): Collection
    {
        abort_unless($actor->active && $actor->canAccessRole(Role::CLIENTE), 403);
        abort_if($actor->hasRole(Role::CLIENTE) && ! $actor->client?->active, 403);

        return TrainingWorkspace::query()->with(['client', 'warehouse'])->whereHas('client', fn (Builder $query) => $query->where('active', true))
            ->whereHas('warehouse', fn (Builder $query) => $query->where('active', true))
            ->when($actor->client_id, fn (Builder $query, int $id) => $query->where('client_id', $id))
            ->when(! $actor->isSuperAdmin() && ! $actor->hasRole(Role::CLIENTE), fn (Builder $query) => $query->whereExists(
                fn ($scope) => $scope->selectRaw('1')->from('operational_task_scopes')->where('user_id', $actor->id)->where('enabled', true)
                    ->whereColumn('client_id', 'training_workspaces.client_id')->whereColumn('warehouse_id', 'training_workspaces.warehouse_id')
            ))
            ->orderBy('lab_name')->get()
            ->filter(fn (TrainingWorkspace $workspace): bool => $this->compatible($workspace))->values();
    }

    public function workspace(User $actor, int $id, bool $supervisor = false): TrainingWorkspace
    {
        $workspace = TrainingWorkspace::query()->with(['client', 'warehouse'])->findOrFail($id);
        $this->authorize($actor, $workspace, $supervisor);

        return $workspace;
    }

    public function authorize(User $actor, TrainingWorkspace $workspace, bool $supervisor = false, bool $lock = false): void
    {
        abort_unless($actor->active && $actor->canAccessRole($supervisor ? Role::ADMINISTRACION : Role::CLIENTE), 403);
        if (! $supervisor && $actor->hasRole(Role::CLIENTE)) {
            abort_unless($this->compatible($workspace) && (int) $actor->client_id === (int) $workspace->client_id, 404);

            return;
        }

        abort_unless($this->tasks->allows($actor, $workspace->client_id, $workspace->warehouse_id, $lock), 404);
    }

    /** @return Collection<int, array{key:string,label:string}> */
    public function configurationScopes(User $actor): Collection
    {
        abort_unless($actor->active && $actor->canAccessRole(Role::ADMINISTRACION), 403);
        if ($actor->isSuperAdmin()) {
            $clients = Client::query()->where('active', true)->when($actor->client_id, fn (Builder $query, int $id) => $query->whereKey($id))->orderBy('name')->get();
            $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->get();

            return $clients->flatMap(fn (Client $client) => $warehouses
                ->filter(fn (Warehouse $warehouse) => $warehouse->client_id === null || (int) $warehouse->client_id === $client->id)
                ->map(fn (Warehouse $warehouse) => $this->option($client, $warehouse)))->values();
        }

        return OperationalTaskScope::query()
            ->join('clients', 'clients.id', '=', 'operational_task_scopes.client_id')
            ->join('warehouses', 'warehouses.id', '=', 'operational_task_scopes.warehouse_id')
            ->where('user_id', $actor->id)->where('enabled', true)
            ->where('clients.active', true)->where('warehouses.active', true)
            ->where(fn (Builder $query) => $query->whereNull('warehouses.client_id')->orWhereColumn('warehouses.client_id', 'clients.id'))
            ->when($actor->client_id, fn (Builder $query, int $id) => $query->where('clients.id', $id))
            ->orderBy('clients.name')->orderBy('warehouses.name')
            ->get(['operational_task_scopes.client_id',
                'operational_task_scopes.warehouse_id', 'clients.name as client_name', 'warehouses.name as warehouse_name'])
            ->map(fn (OperationalTaskScope $scope) => [
                'key' => $scope->client_id.':'.$scope->warehouse_id, 'label' => $scope->client_name.' · '.$scope->warehouse_name,
            ]);
    }

    private function option(Client $client, Warehouse $warehouse): array
    {
        return ['key' => $client->id.':'.$warehouse->id, 'label' => $client->name.' · '.$warehouse->name];
    }

    private function compatible(TrainingWorkspace $workspace): bool
    {
        return $workspace->client?->active && $workspace->warehouse?->active
            && ($workspace->warehouse->client_id === null || (int) $workspace->warehouse->client_id === (int) $workspace->client_id);
    }
}
