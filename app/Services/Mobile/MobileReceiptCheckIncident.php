<?php

namespace App\Services\Mobile;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileProblem;
use Illuminate\Support\Str;

final class MobileReceiptCheckIncident
{
    public const CAPABILITY = 'tasks.receipt-check.incident';

    public const MAX_INPUT_VERSION = 4294967294;

    private const STATES = [OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED];

    public function __construct(
        private readonly MobileDocumentaryReceiptCheck $checks,
        private readonly TaskCommands $commands,
    ) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.receipt_check_incident') === true;
    }

    public function context(User $actor, int $taskId, string $family): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId);

        return $this->review($actor, $task, $step, $family);
    }

    /** The caller locks the actor, active Mobile session and family until both commands commit. */
    public function report(User $actor, int $taskId, string $family, array $input, string $key): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);
        $fingerprint = $this->digest([
            $taskId, $actor->id, $family, $input['assignmentId'], $input['version'], $input['stepId'], $input['precondition'], $input['reason'],
        ]);
        $event = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
        if ($event !== null) {
            abort_unless((int) $event->actor_id === $actor->id, 404);
            $proof = $this->proof($task, $step, $event);
            if ($proof === null || ! hash_equals($proof['fingerprint'], $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($task, $step, $event, $proof);
        }

        abort_unless((int) $task->assignee_id === $actor->id, 404);
        $context = $this->review($actor, $task, $step, $family);
        abort_unless($input['version'] === $context['version'] && $input['assignmentId'] === $context['assignmentId']
            && $input['stepId'] === $context['stepId'] && hash_equals($context['precondition'], $input['precondition']), 409);

        $version = $context['version'];
        $priorStatus = $context['taskStatus'];
        $commands = ['assignment_id' => $input['assignmentId']];
        $startKey = null;
        if ($priorStatus === OperationalTask::PENDING) {
            $startKey = (string) Str::uuid();
            $started = $this->commands->execute($actor, $taskId, $commands + [
                'action' => 'start', 'version' => $version, 'operation_key' => $startKey,
            ], $family, source: 'mobile');
            $version = $started['version'];
        }

        $this->commands->execute($actor, $taskId, $commands + [
            'action' => 'incident', 'version' => $version, 'operation_key' => $key, 'reason' => $input['reason'],
        ], $family, source: 'mobile', documentaryIncident: [
            'fingerprint' => $fingerprint, 'step_id' => $step->id, 'previous_status' => $priorStatus,
            'previous_version' => $context['version'], 'start_key' => $startKey,
        ]);
        $event = $task->events()->where('operation_key', $key)->lockForUpdate()->firstOrFail();
        $proof = $this->proof($task, $step, $event);
        abort_unless($proof !== null, 409);

        return $this->project($task, $step, $event, $proof);
    }

    public function operation(User $actor, int $taskId, string $key): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);
        $event = $task->events()->where('action', 'incident')->where('operation_key', $key)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();
        $proof = $this->proof($task, $step, $event);
        abort_unless($proof !== null, 404);

        return $this->project($task, $step, $event, $proof);
    }

    private function review(User $actor, OperationalTask $task, OperationalTaskStep $step, string $family): array
    {
        $assignment = $this->commands->assignment($task, $actor, $family);
        $maxVersion = self::MAX_INPUT_VERSION - (int) ($task->status === OperationalTask::PENDING);
        abort_unless($assignment['status'] === 'current' && $assignment['id'] !== null && $task->version <= $maxVersion
            && in_array($task->status, self::STATES, true) && $this->checks->pendingStep($step), 409);
        $receipt = $this->checks->receipt($task);
        $context = $this->checks->identity($task, $step) + [
            'receiptReference' => (string) $receipt->receipt_number, 'receiptStatus' => $receipt->status,
            'instruction' => $step->instruction, 'taskStatus' => $task->status, 'stepStatus' => $step->status,
            'version' => $task->version, 'assignmentId' => $assignment['id'],
        ];

        return $context + ['precondition' => $this->digest([$context, $receipt->inbound_notice_id, $receipt->updated_at])];
    }

    public function recognizes(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): bool
    {
        return $this->proof($task, $step, $event) !== null;
    }

    private function proof(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): ?array
    {
        $result = $event->result;
        $proof = $result['documentary_incident'] ?? [];
        $priorStatus = $proof['previous_status'] ?? null;
        $priorVersion = $proof['previous_version'] ?? null;
        if ($event->action !== 'incident' || $event->new_status !== OperationalTask::INCIDENT
            || $event->operational_task_step_id !== null || blank($event->reason)
            || (int) $event->previous_assignee_id !== (int) $event->actor_id || (int) $event->new_assignee_id !== (int) $event->actor_id
            || (int) ($result['next_step_id'] ?? 0) !== (int) $step->id || (int) ($proof['step_id'] ?? 0) !== (int) $step->id
            || ! is_string($proof['fingerprint'] ?? null) || ! is_int($priorVersion) || ! in_array($priorStatus, self::STATES, true)
            || ! $this->checks->hasMobileAudit($task, $event)) {
            return null;
        }

        $startKey = $proof['start_key'] ?? null;
        if ($priorStatus !== OperationalTask::PENDING) {
            return $startKey === null && $event->previous_status === $priorStatus
                && $result['version'] === $priorVersion + 1 ? $proof : null;
        }
        if (! is_string($startKey) || $event->previous_status !== OperationalTask::IN_PROGRESS || $result['version'] !== $priorVersion + 2) {
            return null;
        }
        $start = $task->events()->where('action', 'start')->where('operation_key', $startKey)
            ->where('actor_id', $event->actor_id)->where('id', '<', $event->id)->sharedLock()->first();

        return $start !== null && $start->previous_status === OperationalTask::PENDING && $start->new_status === OperationalTask::IN_PROGRESS
            && (int) $start->previous_assignee_id === (int) $event->actor_id && (int) $start->new_assignee_id === (int) $event->actor_id
            && ($start->result['version'] ?? null) === $priorVersion + 1 && $this->checks->hasMobileAudit($task, $start) ? $proof : null;
    }

    private function project(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event, array $proof): array
    {
        return $this->checks->identity($task, $step) + [
            'operationKey' => $event->operation_key, 'previousTaskStatus' => $proof['previous_status'],
            'taskStatus' => $event->new_status, 'stepStatus' => OperationalTask::PENDING, 'version' => $event->result['version'],
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $event->correlation_id,
        ];
    }

    private function digest(array $data): string
    {
        return hash('sha256', json_encode([self::CAPABILITY, ...$data], JSON_THROW_ON_ERROR));
    }
}
