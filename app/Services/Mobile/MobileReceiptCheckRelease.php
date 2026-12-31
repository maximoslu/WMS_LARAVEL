<?php

namespace App\Services\Mobile;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileProblem;

final class MobileReceiptCheckRelease
{
    public const CAPABILITY = 'tasks.receipt-check.release';

    public const MAX_INPUT_VERSION = 4294967294;

    public function __construct(
        private readonly MobileDocumentaryReceiptCheck $checks,
        private readonly TaskCommands $commands,
    ) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.receipt_check_release') === true;
    }

    public function context(User $actor, int $taskId, string $family): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId);
        $assignment = $this->currentAssignment($actor, $task, $step, $family);
        $receipt = $this->checks->receipt($task);

        return $this->checks->identity($task, $step) + [
            'receiptReference' => (string) $receipt->receipt_number, 'receiptStatus' => $receipt->status,
            'instruction' => $step->instruction, 'taskStatus' => $task->status, 'stepStatus' => $step->status,
            'version' => $task->version, 'assignmentId' => $assignment,
        ];
    }

    /** The caller locks the actor, active Mobile session and family until the canonical release commits. */
    public function release(User $actor, int $taskId, string $family, array $input, string $key): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);
        $event = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
        if ($event !== null) {
            abort_unless((int) $event->actor_id === $actor->id, 404);
            if (! $this->provesRelease($task, $step, $event)
                || ! $this->commands->matchesReleaseReceipt($event, $input['version'], $input['reason'], $input['assignmentId'], $family)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($task, $step, $event);
        }

        abort_unless((int) $task->assignee_id === $actor->id, 404);
        $assignment = $this->currentAssignment($actor, $task, $step, $family);
        abort_unless($input['version'] === $task->version && $input['assignmentId'] === $assignment, 409);
        $this->checks->receipt($task);
        $this->commands->execute($actor, $task->id, [
            'action' => 'release', 'version' => $input['version'], 'reason' => $input['reason'],
            'assignment_id' => $input['assignmentId'], 'operation_key' => $key,
        ], $family, source: 'mobile');

        $event = $task->events()->where('operation_key', $key)->lockForUpdate()->firstOrFail();
        abort_unless($this->provesRelease($task, $step, $event)
            && ($event->result['version'] ?? null) === $input['version'] + 1, 409);

        return $this->project($task, $step, $event);
    }

    public function operation(User $actor, int $taskId, string $key): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);
        $event = $task->events()->where('operation_key', $key)->where('action', 'release')
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();
        abort_unless($this->provesRelease($task, $step, $event), 404);

        return $this->project($task, $step, $event);
    }

    private function currentAssignment(User $actor, OperationalTask $task, OperationalTaskStep $step, string $family): string
    {
        $assignment = $this->commands->assignment($task, $actor, $family);
        abort_unless($assignment['status'] === 'current' && $assignment['id'] !== null
            && $task->status === OperationalTask::PENDING && $task->version <= self::MAX_INPUT_VERSION
            && $this->checks->pendingStep($step), 409);

        return $assignment['id'];
    }

    private function provesRelease(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): bool
    {
        $result = $event->result;
        if ($event->action !== 'release' || $event->previous_status !== OperationalTask::PENDING
            || $event->new_status !== OperationalTask::PENDING || (int) $event->previous_assignee_id !== (int) $event->actor_id
            || $event->new_assignee_id !== null || $event->operational_task_step_id !== null
            || (int) ($result['next_step_id'] ?? 0) !== (int) $step->id || ($result['status'] ?? null) !== OperationalTask::PENDING) {
            return false;
        }

        return $this->checks->hasMobileAudit($task, $event);
    }

    private function project(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): array
    {
        return $this->checks->identity($task, $step) + [
            'operationKey' => $event->operation_key, 'taskStatus' => $event->new_status, 'stepStatus' => OperationalTask::PENDING,
            'version' => $event->result['version'], 'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(),
            'correlationId' => $event->correlation_id,
        ];
    }
}
