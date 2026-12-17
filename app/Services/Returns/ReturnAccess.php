<?php

namespace App\Services\Returns;

use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder;

final class ReturnAccess
{
    public function __construct(private readonly TaskAccess $tasks) {}

    public function authorize(User $actor, ?int $client, int $warehouse, string $role = Role::ALMACEN, bool $lock = false): User
    {
        $actor = $this->tasks->actor($actor);
        abort_unless($actor->canAccessRole($role), 403);
        if ($client === null) {
            abort_unless($actor->canAccessRole(Role::ADMINISTRACION) && $actor->client_id === null
                && Warehouse::query()->where('active', true)->whereNull('client_id')->whereKey($warehouse)->exists(), 404);

            return $actor;
        }

        abort_unless($this->tasks->allows($actor, $client, $warehouse, $lock), 404);

        return $actor;
    }

    public function visible(User $actor): Builder
    {
        $actor = $this->tasks->actor($actor);

        return ReturnCase::query()
            ->when($actor->client_id !== null, fn (Builder $query) => $query->where('client_id', $actor->client_id))
            ->where(function (Builder $query) use ($actor): void {
                $query->whereNotNull('client_id');
                if (! $actor->isSuperAdmin()) {
                    $query->whereExists(fn ($scopes) => $scopes->selectRaw('1')->from('operational_task_scopes')
                        ->where('user_id', $actor->id)->where('enabled', true)
                        ->whereColumn('client_id', 'return_cases.client_id')->whereColumn('warehouse_id', 'return_cases.warehouse_id'));
                }
                if ($actor->canAccessRole(Role::ADMINISTRACION) && $actor->client_id === null) {
                    $query->orWhere(fn (Builder $unknown) => $unknown->whereNull('client_id')
                        ->whereHas('warehouse', fn (Builder $warehouse) => $warehouse->whereNull('client_id')->where('active', true)));
                }
            });
    }
}
