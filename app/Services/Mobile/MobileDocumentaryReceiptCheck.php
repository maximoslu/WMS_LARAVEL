<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\User;
use App\Services\OperationalTasks\ReceiptTaskOrigins;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder;

final class MobileDocumentaryReceiptCheck
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly ReceiptTaskOrigins $origins,
    ) {}

    /** @return array{OperationalTask, OperationalTaskStep} */
    public function lock(User $actor, int $taskId, bool $historical = false): array
    {
        $task = $this->documentaryTasks(OperationalTask::query())
            ->when(! $historical, fn ($query) => $query->where('assignee_id', $actor->id))->lockForUpdate()->findOrFail($taskId);
        abort_unless($this->access->allows($actor, $task->client_id, $task->warehouse_id, lock: true)
            && $this->access->compatibleWarehouse($task->client_id, $task->warehouse_id, lock: true), 404);

        return [$task, $this->documentaryStep($task, lock: true)];
    }

    public function visibleTask(User $actor, int $taskId): OperationalTask
    {
        $task = $this->documentaryTasks($this->access->visible($actor))->findOrFail($taskId);
        $this->documentaryStep($task, lock: false);

        return $task;
    }

    /** @param  Builder<OperationalTask>  $tasks
     * @return Builder<OperationalTask>
     */
    private function documentaryTasks(Builder $tasks): Builder
    {
        return $tasks->where('source_type', 'receipt')->where('kind', MobileReceiptTaskCreation::KIND)
            ->where('occurrence', MobileReceiptTaskCreation::OCCURRENCE);
    }

    private function documentaryStep(OperationalTask $task, bool $lock): OperationalTaskStep
    {
        $steps = $task->steps()->when($lock, fn ($query) => $query->lockForUpdate())->limit(2)->get();
        $step = $steps->first();
        abort_unless($steps->count() === 1 && $step->kind === 'check' && $step->required && $step->source_ref === null, 404);

        $created = $task->events()->where('action', 'create')->where('operation_key', $task->creation_key)
            ->where('actor_id', $task->created_by)->when($lock, fn ($query) => $query->sharedLock())->firstOrFail()->result;
        abort_unless(($created['creation_source'] ?? null) === 'mobile' && ($created['version'] ?? null) === 1
            && ($created['status'] ?? null) === OperationalTask::PENDING
            && (string) ($created['next_step_id'] ?? '') === (string) $step->id, 404);

        return $step;
    }

    public function receipt(OperationalTask $task): object
    {
        $receipt = $this->origins->documentary($task->client_id, $task->warehouse_id, currentRead: true, existingTaskId: $task->id)
            ->where('receipt.id', $task->source_id)->lockForUpdate()
            ->first(['receipt.id', 'receipt.receipt_number', 'receipt.status', 'receipt.updated_at', 'receipt.inbound_notice_id']);
        abort_if($receipt === null, 409);

        return $receipt;
    }

    public function pendingStep(OperationalTaskStep $step): bool
    {
        return $step->status === OperationalTask::PENDING && $step->started_at === null && $step->confirmed_at === null
            && $step->confirmed_by === null && $step->evidence_id === null && $step->evidence_type === null && $step->evidence === null;
    }

    public function identity(OperationalTask $task, OperationalTaskStep $step): array
    {
        return [
            'taskId' => (string) $task->id, 'receiptId' => 'entrada-'.$task->source_id, 'stepId' => (string) $step->id,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
        ];
    }

    public function hasMobileAudit(OperationalTask $task, OperationalTaskEvent $event): bool
    {
        $version = $event->result['version'] ?? null;
        if (! is_int($version) || $event->correlation_id !== $event->operation_key) {
            return false;
        }
        $audit = AuditLog::query()->where('correlation_id', $event->correlation_id)->where('source', 'mobile')
            ->where('event', 'operational_task_'.$event->action)->where('client_id', $task->client_id)->where('user_id', $event->actor_id)
            ->where('auditable_type', $task->getMorphClass())->where('auditable_id', $task->id)
            ->sharedLock()->first(['metadata', 'old_values', 'new_values']);

        return $audit !== null && (int) ($audit->metadata['task_event_id'] ?? 0) === (int) $event->id
            && (int) ($audit->metadata['warehouse_id'] ?? 0) === (int) $task->warehouse_id
            && ($audit->old_values['version'] ?? null) === $version - 1
            && ($audit->new_values['version'] ?? null) === $version;
    }
}
