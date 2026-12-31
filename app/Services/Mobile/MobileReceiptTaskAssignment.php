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
            $operators = $eligible ? User::query()->where('active', true)
                ->whereHas('role', fn (Builder $role) => $role->where('slug', Role::ALMACEN))
                ->where(fn (Builder $users) => $users->whereNull('client_id')->orWhere('client_id', $task->client_id))
                ->whereIn('id', OperationalTaskScope::query()->select('user_id')->where('enabled', true)
                    ->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id))
                ->orderBy('name')->orderBy('id')->simplePaginate(self::PAGE_SIZE, ['id', 'name'], page: $page) : null;

            return [
                'taskId' => (string) $task->id, 'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
                'version' => $task->version, 'assignable' => $eligible,
                'items' => $operators?->getCollection()->map(fn (User $operator): array => [
                    'id' => (string) $operator->id, 'name' => $operator->name,
                ])->all() ?? [],
                'page' => $page, 'nextPage' => $operators?->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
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
        $operator = User::query()->with('role')->lockForUpdate()->find($operatorId);
        if (! $operator?->active || ! $operator->hasRole(Role::ALMACEN)
            || ($operator->client_id !== null && (int) $operator->client_id !== (int) $task->client_id)) {
            throw ValidationException::withMessages(['operatorId' => 'Indica un operario activo habilitado para la tarea.']);
        }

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

    private function receipt(OperationalTask $task, User $actor, OperationalTaskEvent $event): array
    {
        abort_unless($event->action === 'assign' && (int) $event->actor_id === $actor->id && $event->previous_assignee_id === null
            && $event->new_assignee_id !== null && $event->new_status === OperationalTask::PENDING && AuditLog::query()
                ->where('event', 'operational_task_assign')->where('source', 'mobile')
                ->where('auditable_type', $task->getMorphClass())->where('auditable_id', $task->id)
                ->where('client_id', $task->client_id)->where('user_id', $actor->id)->where('correlation_id', $event->correlation_id)
                ->where('metadata->task_event_id', $event->id)->where('metadata->warehouse_id', (int) $task->warehouse_id)
                ->sharedLock()->first(['id']) !== null, 404);

        return [
            'operationKey' => $event->operation_key, 'taskId' => (string) $task->id,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'operatorId' => (string) $event->new_assignee_id, 'version' => (int) $event->result['version'],
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $event->correlation_id,
        ];
    }
}
