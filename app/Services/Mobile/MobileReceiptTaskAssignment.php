<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\OperationalTasks\TaskOrigin;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MobileReceiptTaskAssignment
{
    public const PERMISSION = 'tasks.supervisor.assign';

    public const REASSIGN_PERMISSION = 'tasks.supervisor.reassign';

    private const PAGE_SIZE = 25;

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
        private readonly TaskOrigin $origins,
    ) {}

    public function context(User $actor, int $taskId, int $page): array
    {
        return DB::transaction(function () use ($actor, $taskId, $page): array {
            $task = $this->task($actor, $taskId);
            $eligible = $this->assignable($task) && GoodsReceipt::query()->whereKey($task->source_id)
                ->where('client_id', $task->client_id)->where('status', '<>', GoodsReceipt::STATUS_CANCELLED)->exists();

            return [
                'taskId' => (string) $task->id, 'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
                'version' => $task->version, 'assignable' => $eligible,
            ] + $this->operators($task, $page, $eligible);
        });
    }

    public function reassignmentContext(User $actor, int $taskId, int $page): array
    {
        return DB::transaction(function () use ($actor, $taskId, $page): array {
            $task = $this->task($actor, $taskId);
            $eligible = $task->version < 4294967295 && $this->commands->canReassign($task)
                && GoodsReceipt::query()->whereKey($task->source_id)->where('client_id', $task->client_id)
                    ->where('status', '<>', GoodsReceipt::STATUS_CANCELLED)->exists();

            return [
                'taskId' => (string) $task->id, 'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
                'version' => $task->version, 'reassignable' => $eligible, 'leaseActive' => $task->hasActiveAssignment(),
                'currentOperatorId' => $task->assignee_id === null ? null : (string) $task->assignee_id,
                'currentOperatorName' => $task->assignedTo()
                    ->where(fn (Builder $operator) => $operator->whereNull('client_id')->orWhere('client_id', $task->client_id))->value('name'),
            ] + $this->operators($task, $page, $eligible, $task->assignee_id);
        });
    }

    private function operators(OperationalTask $task, int $page, bool $eligible, ?int $except = null): array
    {
        $operators = $eligible ? User::query()->where('active', true)
            ->whereHas('role', fn (Builder $role) => $role->where('slug', Role::ALMACEN))
            ->where(fn (Builder $users) => $users->whereNull('client_id')->orWhere('client_id', $task->client_id))
            ->whereIn('id', OperationalTaskScope::query()->select('user_id')->where('enabled', true)
                ->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id))
            ->when($except !== null, fn (Builder $users) => $users->where('id', '<>', $except))
            ->orderBy('name')->orderBy('id')->simplePaginate(self::PAGE_SIZE, ['id', 'name'], page: $page) : null;

        return [
            'items' => $operators?->getCollection()->map(fn (User $operator): array => [
                'id' => (string) $operator->id, 'name' => $operator->name,
            ])->all() ?? [],
            'page' => $page, 'nextPage' => $operators?->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** The caller locks the actor and session until the canonical assignment and its audit commit. */
    public function assign(User $actor, int $taskId, string $key, int $version, int $operatorId): array
    {
        $task = $this->task($actor, $taskId, lock: true);
        $event = $task->events()->where('operation_key', $key)->sharedLock()->first();
        if ($event !== null) {
            $receipt = $this->receipt($task, $actor, $event);
            if ($receipt['version'] !== $version + 1 || $receipt['operatorId'] !== (string) $operatorId) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $receipt;
        }

        abort_unless($task->version === $version && $this->assignable($task, currentRead: true), 409);
        $this->origins->resolve($task);
        $this->lockOperator($task, $operatorId);
        $this->commands->execute($actor, $taskId, [
            'operation_key' => $key, 'action' => 'assign', 'version' => $version, 'assignee_id' => $operatorId,
        ], source: 'mobile');

        return $this->receipt($task, $actor, $task->events()->where('operation_key', $key)->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $taskId, string $key): array
    {
        $task = $this->task($actor, $taskId, lock: true);

        return $this->receipt($task, $actor, $task->events()->where('operation_key', $key)->sharedLock()->firstOrFail());
    }

    /** The caller locks the actor and session until the canonical reassignment and its audit commit. */
    public function reassign(User $actor, int $taskId, string $key, int $version, int $operatorId, string $reason): array
    {
        $task = $this->task($actor, $taskId, lock: true);
        $event = $task->events()->where('operation_key', $key)->sharedLock()->first();
        if ($event !== null) {
            $receipt = $this->receipt($task, $actor, $event, 'reassign');
            if ($receipt['version'] !== $version + 1 || $receipt['operatorId'] !== (string) $operatorId
                || $event->reason !== $reason) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $receipt;
        }

        abort_unless($task->version === $version && $operatorId !== (int) $task->assignee_id
            && $this->commands->canReassign($task, currentRead: true), 409);
        $this->origins->resolve($task);
        $this->lockOperator($task, $operatorId);
        $this->commands->execute($actor, $taskId, [
            'operation_key' => $key, 'action' => 'reassign', 'version' => $version, 'assignee_id' => $operatorId, 'reason' => $reason,
        ], source: 'mobile');

        return $this->receipt($task, $actor, $task->events()->where('operation_key', $key)->sharedLock()->firstOrFail(), 'reassign');
    }

    public function reassignmentOperation(User $actor, int $taskId, string $key): array
    {
        $task = $this->task($actor, $taskId, lock: true);

        return $this->receipt($task, $actor, $task->events()->where('operation_key', $key)->sharedLock()->firstOrFail(), 'reassign');
    }

    private function lockOperator(OperationalTask $task, int $operatorId): void
    {
        $operator = User::query()->with('role')->lockForUpdate()->find($operatorId);
        if (! $operator?->active || ! $operator->hasRole(Role::ALMACEN)
            || ($operator->client_id !== null && (int) $operator->client_id !== (int) $task->client_id)) {
            throw ValidationException::withMessages(['operatorId' => 'Indica un operario activo habilitado para la tarea.']);
        }
    }

    private function task(User $actor, int $id, bool $lock = false): OperationalTask
    {
        $task = $this->access->visible($actor)->where('source_type', 'receipt')
            ->when($lock, fn (Builder $tasks) => $tasks->lockForUpdate())->findOrFail($id);
        abort_unless($this->mobile->allowsReceiptTaskAssignmentScope($actor, (int) $task->client_id, (int) $task->warehouse_id, $lock), 404);
        $this->access->view($actor, $task, lock: $lock);

        return $task;
    }

    private function assignable(OperationalTask $task, bool $currentRead = false): bool
    {
        return $task->status === OperationalTask::PENDING && $task->assignee_id === null && $task->started_at === null
            && $task->assignment_id === null && $task->version < 4294967295
            && $task->events()->where(fn (Builder $events) => $events->whereNotNull('new_assignee_id')->orWhereNotNull('previous_assignee_id'))
                ->when($currentRead, fn (Builder $events) => $events->sharedLock())->first(['id']) === null;
    }

    private function receipt(OperationalTask $task, User $actor, OperationalTaskEvent $event, string $action = 'assign'): array
    {
        $expectedChange = $action === 'assign'
            ? $event->previous_assignee_id === null && $event->new_status === OperationalTask::PENDING
            : $event->previous_assignee_id !== null && in_array($event->new_status, [OperationalTask::PENDING, OperationalTask::PAUSED], true);
        abort_unless($event->action === $action && (int) $event->actor_id === $actor->id && $expectedChange
            && $event->new_assignee_id !== null && AuditLog::query()
                ->where('event', 'operational_task_'.$action)->where('source', 'mobile')
                ->where('auditable_type', $task->getMorphClass())->where('auditable_id', $task->id)
                ->where('client_id', $task->client_id)->where('user_id', $actor->id)->where('correlation_id', $event->correlation_id)
                ->where('metadata->task_event_id', $event->id)->where('metadata->warehouse_id', (int) $task->warehouse_id)
                ->sharedLock()->first(['id']) !== null, 404);

        return [
            'operationKey' => $event->operation_key, 'taskId' => (string) $task->id,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'operatorId' => (string) $event->new_assignee_id, 'version' => (int) $event->result['version'],
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $event->correlation_id,
        ] + ($action === 'reassign' ? [
            'previousOperatorId' => (string) $event->previous_assignee_id, 'status' => $event->new_status,
        ] : []);
    }
}
