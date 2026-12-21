<?php

namespace App\Services\OperationalTasks;

use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaskAccess
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function actor(User $user): User
    {
        $actor = User::query()->with('role')->find($user->id);
        abort_unless($actor?->active && ($actor->canWorkInPda() || $actor->canAccessRole(Role::ALMACEN)), 403);

        return $actor;
    }

    public function compatibleWarehouse(int $clientId, int $warehouseId): bool
    {
        return Client::query()->whereKey($clientId)->where('active', true)->exists()
            && Warehouse::query()->whereKey($warehouseId)->where('active', true)
                ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $clientId))->exists();
    }

    public function allows(User $actor, int $clientId, int $warehouseId, bool $lock = false): bool
    {
        if (! $actor->active || ($actor->client_id !== null && (int) $actor->client_id !== $clientId)
            || ! $this->compatibleWarehouse($clientId, $warehouseId)) {
            return false;
        }

        return $actor->isSuperAdmin() || OperationalTaskScope::query()
            ->where('user_id', $actor->id)->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
            ->where('enabled', true)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first(['id']) !== null;
    }

    public function view(User $actor, OperationalTask $task, bool $lock = false, bool $supervision = false): void
    {
        abort_unless(($actor->canAccessRole($supervision ? Role::ALMACEN : Role::ADMINISTRACION) || (int) $task->assignee_id === (int) $actor->id)
            && $this->allows($actor, (int) $task->client_id, (int) $task->warehouse_id, $lock), 404);
    }

    public function visible(User $actor, bool $available = false, bool $supervision = false): Builder
    {
        return OperationalTask::query()
            ->when($actor->client_id !== null, fn (Builder $query) => $query->where('client_id', $actor->client_id))
            ->when($available, fn (Builder $query) => $query->where('status', '<>', OperationalTask::CLOSED)
                ->where(fn (Builder $owner) => $owner->where('assignee_id', $actor->id)
                    ->orWhere(fn (Builder $free) => $free->whereNull('assignee_id')->where('status', OperationalTask::PENDING)))
                ->where(fn (Builder $lease) => $lease->whereNull('assignment_expires_at')->orWhere('assignment_expires_at', '<=', now())))
            ->when(! $available && ! $actor->canAccessRole($supervision ? Role::ALMACEN : Role::ADMINISTRACION), fn (Builder $query) => $query->where('assignee_id', $actor->id))
            ->when(! $actor->isSuperAdmin(), fn (Builder $query) => $query->whereExists(fn ($scopes) => $scopes
                ->selectRaw('1')->from('operational_task_scopes')->where('user_id', $actor->id)->where('enabled', true)
                ->whereColumn('client_id', 'operational_tasks.client_id')->whereColumn('warehouse_id', 'operational_tasks.warehouse_id')))
            ->whereExists(fn ($warehouses) => $warehouses->selectRaw('1')->from('warehouses')->where('active', true)
                ->whereColumn('id', 'operational_tasks.warehouse_id')->where(fn ($allowed) => $allowed
                ->whereNull('client_id')->orWhereColumn('client_id', 'operational_tasks.client_id')))
            ->whereExists(fn ($clients) => $clients->selectRaw('1')->from('clients')->where('active', true)
                ->whereColumn('id', 'operational_tasks.client_id'));
    }

    public function assignee(int $userId, OperationalTask $task): User
    {
        $user = User::query()->with('role')->find($userId);
        if (! $user?->canWorkInPda() || ! $this->allows($user, (int) $task->client_id, (int) $task->warehouse_id, lock: true)) {
            throw ValidationException::withMessages(['assignee_id' => 'El responsable debe estar activo y habilitado para el cliente y la nave.']);
        }

        return $user;
    }

    public function setScope(User $user, int $targetId, int $clientId, int $warehouseId, bool $enabled): OperationalTaskScope
    {
        return DB::transaction(function () use ($user, $targetId, $clientId, $warehouseId, $enabled): OperationalTaskScope {
            $actor = $this->actor($user);
            abort_unless($actor->isSuperAdmin() && ($actor->client_id === null || (int) $actor->client_id === $clientId), 403);
            $target = User::query()->with('role')->lockForUpdate()->findOrFail($targetId);
            if ($enabled && (! $target->active || ! in_array($target->role?->slug, [...Role::PDA_WORKERS, Role::ADMINISTRACION], true)
                || ($target->client_id !== null && (int) $target->client_id !== $clientId)
                || ! $this->compatibleWarehouse($clientId, $warehouseId))) {
                throw ValidationException::withMessages(['scope' => 'La habilitación requiere un usuario activo y un par cliente/nave compatible.']);
            }

            $scope = OperationalTaskScope::query()->firstOrNew([
                'user_id' => $target->id, 'client_id' => $clientId, 'warehouse_id' => $warehouseId,
            ]);
            abort_if(! $enabled && ! $scope->exists, 404);
            if (! $scope->exists || $scope->enabled !== $enabled) {
                $previous = $scope->exists ? ['enabled' => $scope->enabled] : [];
                $scope->fill(['enabled' => $enabled])->save();
                $this->audit->record('operational_task_scope_changed', 'operational_tasks', 'Habilitación de tareas actualizada.',
                    auditable: $scope, subject: $target, user: $actor, clientId: $clientId,
                    oldValues: $previous, newValues: ['enabled' => $enabled, 'warehouse_id' => $warehouseId]);
            }

            return $scope;
        }, 3);
    }
}
