<?php

namespace App\Services\Mobile;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileProblem;

final class MobileReceiptCheckIncidentResolution
{
    public const CAPABILITY = 'tasks.receipt-check.incident.resolve';

    public const MAX_INPUT_VERSION = 4294967294;

    public function __construct(
        private readonly MobileDocumentaryReceiptCheck $checks,
        private readonly MobileReceiptCheckIncident $incidents,
        private readonly TaskCommands $commands,
    ) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.receipt_check_incident_resolution') === true;
    }

    public static function allowsActor(User $actor): bool
    {
        return $actor->active && $actor->hasRole(Role::ADMINISTRACION) && $actor->portal_permissions === null;
    }

    public function context(User $actor, int $taskId): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);

        [$context] = $this->review($task, $step);

        return $context;
    }

    /** The caller keeps the supervisor and current session locked until the command and its audit commit. */
    public function resolve(User $actor, int $taskId, array $input, string $key): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);
        $fingerprint = $this->digest([$taskId, $actor->id, $input['version'], $input['precondition'], $input['reason']]);
        $event = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
        if ($event !== null) {
            abort_unless((int) $event->actor_id === $actor->id, 404);
            $proof = $this->proof($task, $step, $event);
            if ($proof === null || ! hash_equals($proof['fingerprint'], $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($task, $step, $event);
        }

        [$context, $incident] = $this->review($task, $step);
        abort_unless($input['version'] === $context['version'] && hash_equals($context['precondition'], $input['precondition']), 409);

        $this->commands->execute($actor, $taskId, [
            'action' => 'resolve', 'version' => $input['version'], 'operation_key' => $key, 'reason' => $input['reason'],
        ], source: 'mobile', documentaryResolution: [
            'fingerprint' => $fingerprint, 'step_id' => $step->id, 'previous_version' => $input['version'],
            'incident_key' => $incident->operation_key,
        ]);

        $event = $task->events()->where('operation_key', $key)->sharedLock()->firstOrFail();
        abort_unless($this->recognizes($task, $step, $event), 409);

        return $this->project($task, $step, $event);
    }

    public function operation(User $actor, int $taskId, string $key): array
    {
        [$task, $step] = $this->checks->lock($actor, $taskId, historical: true);
        $event = $task->events()->where('action', 'resolve')->where('operation_key', $key)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();
        abort_unless($this->recognizes($task, $step, $event), 404);

        return $this->project($task, $step, $event);
    }

    /** @return array{array, OperationalTaskEvent} */
    private function review(OperationalTask $task, OperationalTaskStep $step): array
    {
        abort_unless($task->status === OperationalTask::INCIDENT && $task->version <= self::MAX_INPUT_VERSION
            && $this->checks->pendingStep($step), 409);
        $incident = $this->latestTransition($task);
        abort_unless($incident !== null && $this->incidents->recognizes($task, $step, $incident)
            && $incident->result['version'] <= $task->version, 409);
        $receipt = $this->checks->receipt($task);
        $context = $this->checks->identity($task, $step) + [
            'receiptReference' => (string) $receipt->receipt_number, 'receiptStatus' => $receipt->status,
            'taskStatus' => $task->status, 'stepStatus' => $step->status, 'version' => $task->version,
            'incidentRecordedAt' => $incident->created_at->utc()->toIso8601ZuluString(),
        ];

        return [$context + ['precondition' => $this->digest([
            $context, $incident->operation_key, $receipt->inbound_notice_id, $receipt->updated_at, $task->assignee_id, $task->assignment_id,
        ])], $incident];
    }

    private function latestTransition(OperationalTask $task, ?OperationalTaskEvent $before = null): ?OperationalTaskEvent
    {
        return $task->events()->whereColumn('previous_status', '<>', 'new_status')
            ->when($before !== null, fn ($events) => $events->where('id', '<', $before->id))
            ->latest('id')->sharedLock()->first();
    }

    public function recognizes(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): bool
    {
        return $this->proof($task, $step, $event) !== null;
    }

    private function proof(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): ?array
    {
        $result = $event->result;
        $proof = $result['documentary_resolution'] ?? [];
        $previousVersion = $proof['previous_version'] ?? null;
        if ($event->action !== 'resolve' || $event->previous_status !== OperationalTask::INCIDENT || $event->new_status !== OperationalTask::PAUSED
            || $event->operational_task_step_id !== null || blank($event->reason) || $event->previous_assignee_id !== $event->new_assignee_id
            || ($result['status'] ?? null) !== OperationalTask::PAUSED || (int) ($result['next_step_id'] ?? 0) !== $step->id
            || (int) ($proof['step_id'] ?? 0) !== $step->id || ! is_int($previousVersion) || ($result['version'] ?? null) !== $previousVersion + 1
            || ! is_string($proof['fingerprint'] ?? null) || ! is_string($proof['incident_key'] ?? null)
            || ! $this->checks->hasMobileAudit($task, $event)) {
            return null;
        }

        $incident = $this->latestTransition($task, $event);

        return $incident !== null && $incident->operation_key === $proof['incident_key']
            && $this->incidents->recognizes($task, $step, $incident) && $incident->result['version'] <= $previousVersion ? $proof : null;
    }

    private function project(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $event): array
    {
        return $this->checks->identity($task, $step) + [
            'operationKey' => $event->operation_key, 'previousTaskStatus' => OperationalTask::INCIDENT,
            'taskStatus' => OperationalTask::PAUSED, 'stepStatus' => OperationalTask::PENDING, 'version' => $event->result['version'],
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $event->correlation_id,
        ];
    }

    private function digest(array $data): string
    {
        return hash('sha256', json_encode([self::CAPABILITY, ...$data], JSON_THROW_ON_ERROR));
    }
}
