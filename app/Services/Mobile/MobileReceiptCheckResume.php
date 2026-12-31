<?php

namespace App\Services\Mobile;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileProblem;

final class MobileReceiptCheckResume
{
    public const CAPABILITY = 'tasks.receipt-check.resume';

    public const MAX_INPUT_VERSION = 4294967294;

    public function __construct(
        private readonly MobileDocumentaryReceiptCheck $checks,
        private readonly MobileReceiptCheckIncidentResolution $resolutions,
        private readonly TaskCommands $commands,
    ) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.receipt_check_resume') === true;
    }

    public function context(User $actor, int $taskId, string $family): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId);
        [$context] = $this->review($actor, $task, $step, $family);

        return $context;
    }

    /** The caller keeps the actor and current Mobile session locked until the command and its audit commit. */
    public function resume(User $actor, int $taskId, string $family, array $input, string $key): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);
        $fingerprint = $this->digest([
            $taskId, $actor->id, $family, $input['assignmentId'], $input['version'], $input['stepId'], $input['precondition'],
        ]);
        $event = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
        if ($event !== null) {
            abort_unless((int) $event->actor_id === $actor->id, 404);
            $proof = $this->proof($task, $step, $event);
            if ($proof === null || ! hash_equals($proof['fingerprint'], $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($task, $step, $event);
        }

        abort_unless((int) $task->assignee_id === $actor->id, 404);
        [$context, $resolution] = $this->review($actor, $task, $step, $family);
        abort_unless($input['version'] === $context['version'] && $input['assignmentId'] === $context['assignmentId']
            && $input['stepId'] === $context['stepId'] && hash_equals($context['precondition'], $input['precondition']), 409);

        $this->commands->execute($actor, $taskId, [
            'action' => 'resume', 'version' => $input['version'], 'operation_key' => $key, 'assignment_id' => $input['assignmentId'],
        ], $family, source: 'mobile', documentaryResume: [
            'fingerprint' => $fingerprint, 'step_id' => $step->id, 'previous_version' => $input['version'],
            'resolution_key' => $resolution->operation_key,
        ]);

        $event = $task->events()->where('operation_key', $key)->sharedLock()->firstOrFail();
        abort_unless($this->proof($task, $step, $event) !== null, 409);

        return $this->project($task, $step, $event);
    }

    public function operation(User $actor, int $taskId, string $key): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);
        $event = $task->events()->where('action', 'resume')->where('operation_key', $key)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();
        abort_unless($this->proof($task, $step, $event) !== null, 404);

        return $this->project($task, $step, $event);
    }

    /** @return array{array, OperationalTaskEvent} */
    private function review(User $actor, OperationalTask $task, OperationalTaskStep $step, string $family): array
    {
        $assignment = $this->commands->assignment($task, $actor, $family);
        abort_unless($assignment['status'] === 'current' && $assignment['id'] !== null
            && $task->status === OperationalTask::PAUSED && $task->version <= self::MAX_INPUT_VERSION
            && $this->checks->pendingStep($step), 409);

        $resolution = $this->latestActionOtherThanAcquire($task);
        abort_unless($resolution !== null && (int) $resolution->new_assignee_id === $actor->id
            && $this->resolutions->recognizes($task, $step, $resolution), 409);

        if ($resolution->result['version'] !== $task->version) {
            // A new lease can follow an expiry while the same operator and WMS pause remain in force.
            $acquire = $task->events()->where('action', 'acquire')->where('operation_key', $assignment['id'])
                ->where('actor_id', $actor->id)->where('id', '>', $resolution->id)->sharedLock()->first();
            abort_unless($acquire !== null && $acquire->previous_status === OperationalTask::PAUSED
                && $acquire->new_status === OperationalTask::PAUSED && (int) $acquire->previous_assignee_id === $actor->id
                && (int) $acquire->new_assignee_id === $actor->id && ($acquire->result['version'] ?? null) === $task->version, 409);
        }

        $receipt = $this->checks->receipt($task);
        $context = $this->checks->identity($task, $step) + [
            'receiptReference' => (string) $receipt->receipt_number, 'receiptStatus' => $receipt->status,
            'instruction' => $step->instruction, 'taskStatus' => $task->status, 'stepStatus' => $step->status,
            'version' => $task->version, 'assignmentId' => $assignment['id'],
        ];

        return [$context + ['precondition' => $this->digest([
            $context, $resolution->operation_key, $receipt->inbound_notice_id, $receipt->updated_at,
        ])], $resolution];
    }

    private function latestActionOtherThanAcquire(OperationalTask $task, ?OperationalTaskEvent $before = null): ?OperationalTaskEvent
    {
        return $task->events()->where('action', '<>', 'acquire')
            ->when($before !== null, fn ($events) => $events->where('id', '<', $before->id))
            ->latest('id')->sharedLock()->first();
    }

    private function proof(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): ?array
    {
        $result = $event->result;
        $proof = $result['documentary_resume'] ?? [];
        $previousVersion = $proof['previous_version'] ?? null;
        if ($event->action !== 'resume' || $event->previous_status !== OperationalTask::PAUSED || $event->new_status !== OperationalTask::IN_PROGRESS
            || $event->operational_task_step_id !== null || $event->reason !== null
            || (int) $event->previous_assignee_id !== (int) $event->actor_id || (int) $event->new_assignee_id !== (int) $event->actor_id
            || ($result['status'] ?? null) !== OperationalTask::IN_PROGRESS || (int) ($result['next_step_id'] ?? 0) !== $step->id
            || (int) ($proof['step_id'] ?? 0) !== $step->id || ! is_int($previousVersion) || ($result['version'] ?? null) !== $previousVersion + 1
            || ! is_string($proof['fingerprint'] ?? null) || ! is_string($proof['resolution_key'] ?? null)
            || ! $this->checks->hasMobileAudit($task, $event)) {
            return null;
        }

        $resolution = $this->latestActionOtherThanAcquire($task, $event);

        return $resolution !== null && $resolution->operation_key === $proof['resolution_key']
            && (int) $resolution->new_assignee_id === (int) $event->actor_id
            && $this->resolutions->recognizes($task, $step, $resolution) && $resolution->result['version'] <= $previousVersion ? $proof : null;
    }

    private function project(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): array
    {
        return $this->checks->identity($task, $step) + [
            'operationKey' => $event->operation_key, 'previousTaskStatus' => OperationalTask::PAUSED,
            'taskStatus' => OperationalTask::IN_PROGRESS, 'stepStatus' => OperationalTask::PENDING, 'version' => $event->result['version'],
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $event->correlation_id,
        ];
    }

    private function digest(array $data): string
    {
        return hash('sha256', json_encode([self::CAPABILITY, ...$data], JSON_THROW_ON_ERROR));
    }
}
