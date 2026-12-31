<?php

namespace App\Services\Mobile;

use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\User;
use App\Services\OperationalTasks\ReceiptTaskOrigins;
use App\Services\OperationalTasks\TaskAccess;

final class MobileDocumentaryReceiptCheck
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly ReceiptTaskOrigins $origins,
    ) {}

    /** @return array{OperationalTask, OperationalTaskStep} */
    public function lock(User $actor, int $taskId, bool $historical = false): array
    {
        $task = OperationalTask::query()->where('source_type', 'receipt')
            ->where('kind', MobileReceiptTaskCreation::KIND)->where('occurrence', MobileReceiptTaskCreation::OCCURRENCE)
            ->when(! $historical, fn ($query) => $query->where('assignee_id', $actor->id))->lockForUpdate()->findOrFail($taskId);
        abort_unless($this->access->allows($actor, $task->client_id, $task->warehouse_id, lock: true)
            && $this->access->compatibleWarehouse($task->client_id, $task->warehouse_id, lock: true), 404);
        $steps = $task->steps()->lockForUpdate()->limit(2)->get();
        $step = $steps->first();
        abort_unless($steps->count() === 1 && $step->kind === 'check' && $step->required && $step->source_ref === null, 404);

        $created = $task->events()->where('action', 'create')->where('operation_key', $task->creation_key)
            ->where('actor_id', $task->created_by)->sharedLock()->firstOrFail()->result;
        abort_unless(($created['creation_source'] ?? null) === 'mobile' && ($created['version'] ?? null) === 1
            && ($created['status'] ?? null) === OperationalTask::PENDING
            && (string) ($created['next_step_id'] ?? '') === (string) $step->id, 404);

        return [$task, $step];
    }

    public function receipt(OperationalTask $task): object
    {
        $receipt = $this->origins->documentary($task->client_id, $task->warehouse_id, currentRead: true, existingTaskId: $task->id)
            ->where('receipt.id', $task->source_id)->lockForUpdate()
            ->first(['receipt.id', 'receipt.receipt_number', 'receipt.status', 'receipt.updated_at', 'receipt.inbound_notice_id']);
        abort_if($receipt === null, 409);

        return $receipt;
    }
}
