<?php

namespace App\Services\Mobile;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\User;
use App\Services\OperationalTasks\ReceiptTaskOrigins;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileProblem;
use Illuminate\Support\Str;

final class MobileReceiptCheckCompletion
{
    public const CAPABILITY = 'tasks.receipt-check.complete';

    private const MAX_VERSION = 4294967295;

    public function __construct(
        private readonly TaskAccess $access,
        private readonly ReceiptTaskOrigins $origins,
        private readonly TaskCommands $commands,
    ) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.receipt_check_completion') === true;
    }

    public function context(User $actor, int $taskId, string $family): array
    {
        [$task, $step] = $this->taskAndStep($actor, $taskId);

        return $this->review($actor, $task, $step, $family);
    }

    /** The caller locks the actor, active Mobile session and family until all canonical commands commit. */
    public function complete(User $actor, int $taskId, string $family, array $input, string $key): array
    {
        [$task, $step] = $this->taskAndStep($actor, $taskId);
        $fingerprint = $this->digest([$task->id, $actor->id, $family, $input['assignmentId'], $input['version'], $input['stepId'], $input['precondition']]);
        $closed = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
        if ($closed !== null) {
            $confirmation = $this->confirmation($task, $step, $actor, $closed);
            if ($confirmation === null || ! hash_equals($confirmation['closure_fingerprint'], $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($task, $step, $closed);
        }

        $context = $this->review($actor, $task, $step, $family);
        abort_unless($input['version'] === $context['version'] && $input['assignmentId'] === $context['assignmentId']
            && $input['stepId'] === $context['stepId'] && hash_equals($context['precondition'], $input['precondition']), 409);

        $data = ['assignment_id' => $input['assignmentId']];
        $version = $task->version;
        if ($task->status === OperationalTask::PENDING) {
            $started = $this->commands->execute($actor, $task->id, $data + [
                'action' => 'start', 'version' => $version, 'operation_key' => (string) Str::uuid(),
            ], $family, source: 'mobile');
            $version = $started['version'];
        }

        $confirmed = $this->commands->execute($actor, $task->id, $data + [
            'action' => 'confirm_step', 'version' => $version, 'step_id' => $step->id, 'operation_key' => (string) Str::uuid(),
        ], $family, validateConfirmation: static fn (): array => [null, [
            'mode' => 'receipt_documentary', 'closure_key' => $key, 'closure_fingerprint' => $fingerprint,
        ]], source: 'mobile');
        $this->commands->execute($actor, $task->id, $data + [
            'action' => 'close', 'version' => $confirmed['version'], 'operation_key' => $key,
        ], $family, source: 'mobile');

        $closed = $task->events()->where('operation_key', $key)->lockForUpdate()->firstOrFail();
        abort_unless($this->confirmation($task->refresh(), $step->refresh(), $actor, $closed) !== null, 409);

        return $this->project($task, $step, $closed);
    }

    public function operation(User $actor, int $taskId, string $key): array
    {
        [$task, $step] = $this->taskAndStep($actor, $taskId, historical: true);
        $closed = $task->events()->where('operation_key', $key)->where('actor_id', $actor->id)
            ->where('action', 'close')->sharedLock()->firstOrFail();
        abort_unless($this->confirmation($task, $step, $actor, $closed) !== null, 404);

        return $this->project($task, $step, $closed);
    }

    /** @return array{OperationalTask, OperationalTaskStep} */
    private function taskAndStep(User $actor, int $taskId, bool $historical = false): array
    {
        $task = OperationalTask::query()->where('source_type', 'receipt')
            ->where('kind', MobileReceiptTaskCreation::KIND)->where('occurrence', MobileReceiptTaskCreation::OCCURRENCE)
            ->when(! $historical, fn ($query) => $query->where('assignee_id', $actor->id))->lockForUpdate()->findOrFail($taskId);
        abort_unless($this->access->allows($actor, $task->client_id, $task->warehouse_id, lock: true), 404);
        $steps = $task->steps()->lockForUpdate()->limit(2)->get();
        $step = $steps->first();
        abort_unless($steps->count() === 1 && $step->kind === 'check' && $step->required && $step->source_ref === null
            && $step->evidence_id === null && $step->evidence_type === null && $step->evidence === null, 404);

        $created = $task->events()->where('action', 'create')->where('operation_key', $task->creation_key)
            ->where('actor_id', $task->created_by)->sharedLock()->firstOrFail()->result;
        abort_unless(($created['creation_source'] ?? null) === 'mobile' && ($created['version'] ?? null) === 1
            && ($created['status'] ?? null) === OperationalTask::PENDING
            && (string) ($created['next_step_id'] ?? '') === (string) $step->id, 404);

        return [$task, $step];
    }

    private function review(User $actor, OperationalTask $task, OperationalTaskStep $step, string $family): array
    {
        $assignment = $this->commands->assignment($task, $actor, $family);
        abort_unless($assignment['status'] === 'current' && $assignment['id'] !== null, 409);
        $commands = $task->status === OperationalTask::PENDING ? 3 : 2;
        abort_unless(in_array($task->status, [OperationalTask::PENDING, OperationalTask::IN_PROGRESS], true)
            && in_array($step->status, [OperationalTask::PENDING, OperationalTask::IN_PROGRESS], true)
            && $task->version <= self::MAX_VERSION - $commands, 409);
        $receipt = $this->origins->documentary($task->client_id, $task->warehouse_id, currentRead: true, existingTaskId: $task->id)
            ->where('receipt.id', $task->source_id)->lockForUpdate()
            ->first(['receipt.id', 'receipt.receipt_number', 'receipt.status', 'receipt.updated_at', 'receipt.inbound_notice_id']);
        abort_if($receipt === null, 409);

        $context = [
            'taskId' => (string) $task->id, 'receiptId' => 'entrada-'.$receipt->id, 'stepId' => (string) $step->id,
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'receiptReference' => (string) $receipt->receipt_number, 'receiptStatus' => $receipt->status,
            'instruction' => $step->instruction, 'taskStatus' => $task->status, 'version' => $task->version,
            'assignmentId' => $assignment['id'],
        ];

        return $context + ['precondition' => $this->digest([$context, $receipt->inbound_notice_id, $receipt->updated_at, $step->status])];
    }

    private function confirmation(OperationalTask $task, OperationalTaskStep $step, User $actor, OperationalTaskEvent $closed): ?array
    {
        if ($closed->action !== 'close' || (int) $closed->actor_id !== $actor->id || $closed->new_status !== OperationalTask::CLOSED
            || $task->status !== OperationalTask::CLOSED || (int) $task->closed_by !== $actor->id
            || $step->status !== OperationalTaskStep::CONFIRMED || (int) $step->confirmed_by !== $actor->id) {
            return null;
        }
        $confirmed = $task->events()->where('action', 'confirm_step')->where('actor_id', $actor->id)
            ->where('operational_task_step_id', $step->id)->where('id', '<', $closed->id)->latest('id')->sharedLock()->first();
        $proof = $confirmed?->result['confirmation'] ?? [];
        if (($proof['mode'] ?? null) !== 'receipt_documentary' || ($proof['closure_key'] ?? null) !== $closed->operation_key
            || ! is_string($proof['closure_fingerprint'] ?? null) || ($confirmed->result['version'] ?? null) !== ($closed->result['version'] ?? 0) - 1
            || $confirmed->result['evidence'] !== null) {
            return null;
        }

        return $proof;
    }

    private function project(OperationalTask $task, OperationalTaskStep $step, OperationalTaskEvent $closed): array
    {
        return [
            'operationKey' => $closed->operation_key, 'taskId' => (string) $task->id, 'receiptId' => 'entrada-'.$task->source_id,
            'stepId' => (string) $step->id, 'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'taskStatus' => $closed->new_status, 'stepStatus' => $step->status, 'version' => $closed->result['version'],
            'recordedAt' => $closed->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $closed->correlation_id,
        ];
    }

    private function digest(array $data): string
    {
        return hash('sha256', json_encode([self::CAPABILITY, ...$data], JSON_THROW_ON_ERROR));
    }
}
