<?php

namespace App\Services\ShiftBoard;

use App\Models\Client;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ShiftBoardAssignments
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
    ) {}

    public function context(User $actor, int $taskId): array
    {
        $task = $this->access->visible($actor, supervision: true)->findOrFail($taskId);
        $uncertain = $this->uncertainSteps($task)->exists();
        $blockedReason = $this->blockedReason($task, $uncertain);
        $operators = $blockedReason === null ? $this->operators($task) : [];
        $capacityComplete = $operators !== [] && ! in_array(null, array_column($operators, 'limit'), true);

        return [
            'task' => $task,
            'clientName' => Client::query()->whereKey($task->client_id)->value('name'),
            'warehouseName' => Warehouse::query()->whereKey($task->warehouse_id)->value('name'),
            'currentOwner' => $task->assignee_id === null ? null : User::query()->whereKey($task->assignee_id)->value('name'),
            'action' => $blockedReason !== null ? null : ($task->assignee_id === null ? 'assign' : 'reassign'),
            'blockedReason' => $blockedReason,
            'operators' => $operators,
            'capacityComplete' => $capacityComplete,
            'recommendedId' => $capacityComplete ? $this->recommend($operators) : null,
            'operationKey' => (string) Str::uuid(),
        ];
    }

    public function execute(User $actor, int $taskId, array $command): array
    {
        return DB::transaction(function () use ($actor, $taskId, $command): array {
            $task = OperationalTask::query()->lockForUpdate()->findOrFail($taskId);
            $this->access->view($actor, $task, lock: true, supervision: true);

            // Replay is delegated even if the operation itself changed the version or eligibility.
            $event = $task->events()->where('operation_key', strtolower($command['operation_key']))
                ->lockForUpdate()->first(['id']);
            if ($event === null && in_array($command['action'], ['assign', 'reassign'], true)) {
                abort_if($task->version !== (int) $command['version'], 409, 'La versión de la tarea ha cambiado.');
                $uncertain = $this->uncertainSteps($task)->lockForUpdate()->first(['id']) !== null;
                $blocked = $this->blockedReason($task, $uncertain);
                abort_if($blocked !== null, 409, $blocked ?? '');
            }

            return $this->commands->execute($actor, $taskId, $command);
        }, 3);
    }

    private function uncertainSteps(OperationalTask $task): HasMany
    {
        return $task->steps()->where('kind', 'physical')->where('status', OperationalTask::IN_PROGRESS);
    }

    private function blockedReason(OperationalTask $task, bool $uncertain): ?string
    {
        return match (true) {
            in_array($task->status, OperationalTask::TERMINAL_STATES, true) => 'La tarea está finalizada o cancelada.',
            $uncertain => 'Hay una acción física iniciada cuyo resultado queda por comprobar.',
            $task->status === OperationalTask::INCIDENT => 'La incidencia debe resolverse antes de asignar otro responsable.',
            $task->hasActiveAssignment() => 'La asignación sigue vigente en el terminal del operario.',
            $task->assignment_id !== null && $task->assignment_expires_at === null => 'El vencimiento de la asignación requiere comprobación.',
            $task->status === OperationalTask::PENDING => null,
            $task->status === OperationalTask::PAUSED && $task->assignee_id !== null => null,
            $task->status === OperationalTask::IN_PROGRESS && $task->assignee_id !== null && $task->assignment_id !== null => null,
            default => 'El estado de la tarea requiere recuperación desde el motor operativo.',
        };
    }

    private function operators(OperationalTask $task): array
    {
        $loads = OperationalTask::query()
            ->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id)
            ->whereNotIn('status', OperationalTask::TERMINAL_STATES)->whereNotNull('assignee_id')
            ->groupBy('assignee_id')->select('assignee_id')->selectRaw('count(*) as open_count');

        $capacities = config("shift_board.capacities.{$task->client_id}.{$task->warehouse_id}", []);

        return User::query()->join('roles', 'roles.id', '=', 'users.role_id')
            ->join('operational_task_scopes as scope', 'scope.user_id', '=', 'users.id')
            ->leftJoinSub($loads, 'loads', 'loads.assignee_id', '=', 'users.id')
            ->where('users.active', true)->whereIn('roles.slug', Role::PDA_WORKERS)
            ->where('scope.enabled', true)->where('scope.client_id', $task->client_id)->where('scope.warehouse_id', $task->warehouse_id)
            ->where(fn (Builder $query) => $query->whereNull('users.client_id')->orWhere('users.client_id', $task->client_id))
            ->when($task->assignee_id !== null, fn (Builder $query) => $query->where('users.id', '<>', $task->assignee_id))
            ->orderBy('users.name')->orderBy('users.id')
            ->get(['users.id', 'users.name', 'loads.open_count'])
            ->map(function (User $operator) use ($capacities): array {
                $configured = $capacities[$operator->id] ?? [];
                $limit = $configured['max_open_tasks'] ?? null;
                $reference = $configured['reference'] ?? null;
                $accredited = is_int($limit) && $limit >= 0 && is_string($reference) && filled($reference);

                return [
                    'id' => $operator->id,
                    'name' => $operator->name,
                    'open' => (int) $operator->open_count,
                    'limit' => $accredited ? $limit : null,
                ];
            })->all();
    }

    private function recommend(array $operators): ?int
    {
        return collect($operators)
            ->filter(fn (array $operator) => $operator['open'] < $operator['limit'])
            ->sortBy(fn (array $operator) => [$operator['open'] / $operator['limit'], $operator['open'], $operator['id']])
            ->first()['id'] ?? null;
    }
}
