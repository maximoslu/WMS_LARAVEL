<?php

namespace App\Services\OperationalTasks;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TaskCommands
{
    public const ACTIONS = [
        'assign', 'start', 'resume', 'pause', 'incident', 'resolve', 'release', 'reassign', 'start_step', 'confirm_step', 'close',
    ];

    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskOrigin $origins,
        private readonly AuditLogService $audit,
    ) {}

    public function create(User $user, array $data): array
    {
        $actor = $this->access->actor($user);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);
        $key = strtolower($data['operation_key']);
        $attributes = [
            'client_id' => (int) $data['client_id'],
            'warehouse_id' => (int) $data['warehouse_id'],
            'kind' => strtolower($data['kind']),
            'source_type' => $data['source_type'],
            'source_id' => (int) $data['source_id'],
            'occurrence' => strtolower($data['occurrence']),
            'priority' => OperationalTask::PRIORITIES[$data['priority']],
        ];
        $steps = collect($data['steps'])->values()->map(fn (array $step, int $index) => [
            'position' => $index + 1,
            'kind' => $step['kind'],
            'instruction' => $step['instruction'],
            'required' => (bool) $step['required'],
            'source_ref' => isset($step['source_ref']) ? (int) $step['source_ref'] : null,
            'status' => OperationalTask::PENDING,
        ])->all();
        $fingerprint = $this->fingerprint(['create', (int) $actor->id, $attributes, $steps]);

        try {
            return DB::transaction(function () use ($actor, $key, $attributes, $steps, $fingerprint): array {
                abort_unless($this->access->allows($actor, $attributes['client_id'], $attributes['warehouse_id'], lock: true), 403);
                $existing = OperationalTask::query()->where('creation_key', $key)->first();
                if ($existing) {
                    return $this->creationReplay($actor, $existing, $key, $fingerprint);
                }

                $task = new OperationalTask($attributes + [
                    'creation_key' => $key, 'created_by' => $actor->id, 'status' => OperationalTask::PENDING, 'version' => 1,
                ]);
                $origin = $this->origins->resolve($task);
                foreach ($steps as $step) {
                    $this->origins->validateStep($origin, $task, new OperationalTaskStep($step));
                }
                $task->save();
                $task->setRelation('steps', $task->steps()->createMany($steps));

                return $this->record($task, $actor, $key, $fingerprint, 'create');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $existing = OperationalTask::query()->where('creation_key', $key)->first();
            if ($existing) {
                return $this->creationReplay($this->access->actor($user), $existing, $key, $fingerprint);
            }

            abort(409, 'Ya existe una tarea para esta ocurrencia.');
        }
    }

    public function execute(User $user, int $taskId, array $data): array
    {
        $key = strtolower($data['operation_key']);
        $action = $data['action'];
        abort_unless(in_array($action, self::ACTIONS, true), 422);
        $version = (int) $data['version'];
        $reason = $data['reason'] ?? null;
        $assigneeId = isset($data['assignee_id']) ? (int) $data['assignee_id'] : null;
        $stepId = isset($data['step_id']) ? (int) $data['step_id'] : null;
        $evidenceId = isset($data['evidence_id']) ? (int) $data['evidence_id'] : null;

        try {
            return DB::transaction(function () use ($user, $taskId, $key, $action, $version, $reason, $assigneeId, $stepId, $evidenceId): array {
                $actor = $this->access->actor($user);
                $task = OperationalTask::query()->lockForUpdate()->findOrFail($taskId);
                $this->access->view($actor, $task, lock: true);
                $this->authorizeAction($actor, $task, $action);
                $fingerprint = $this->fingerprint([$action, (int) $actor->id, $version, $assigneeId, $stepId, $evidenceId, $reason]);
                // MySQL must read the receipt committed by any writer that held the task lock.
                $event = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
                if ($event) {
                    return $this->replay($event, $fingerprint);
                }
                abort_if($task->version !== $version, 409, 'La versión de la tarea ha cambiado.');
                abort_if($task->status === OperationalTask::CLOSED, 409, 'La tarea está cerrada.');

                $before = ['status' => $task->status, 'assignee_id' => $task->assignee_id, 'version' => $task->version];
                $steps = $task->steps()->lockForUpdate()->get();
                $task->setRelation('steps', $steps);
                $step = null;
                if (in_array($action, ['start_step', 'confirm_step'], true)) {
                    $step = $this->applyStep($task, $steps, $actor, $action, $stepId, $evidenceId);
                } else {
                    $this->applyState($task, $steps, $actor, $action, $assigneeId, $reason);
                }
                $task->version++;
                $task->save();

                return $this->record($task, $actor, $key, $fingerprint, $action, $before, $reason, $step);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'El comprobante ya está asociado a un paso confirmado.');
        }
    }

    private function authorizeAction(User $actor, OperationalTask $task, string $action): void
    {
        $administrative = in_array($action, ['assign', 'resolve', 'reassign'], true);
        $manager = $actor->canAccessRole(Role::ADMINISTRACION);
        $owner = (int) $task->assignee_id === (int) $actor->id;
        abort_unless($administrative ? $manager : ($owner || ($manager && in_array($action, ['incident', 'release'], true))), 403);
    }

    private function applyState(OperationalTask $task, Collection $steps, User $actor, string $action, ?int $assigneeId, ?string $reason): void
    {
        $pending = OperationalTask::PENDING;
        $running = OperationalTask::IN_PROGRESS;
        $paused = OperationalTask::PAUSED;
        $incident = OperationalTask::INCIDENT;
        $allowed = match ($action) {
            'assign', 'start' => [$pending],
            'reassign' => [$pending, $paused],
            'resume' => [$paused],
            'pause', 'close' => [$running],
            'incident' => [$running, $paused],
            'resolve' => [$incident],
            'release' => [$pending, $running, $paused],
        };
        abort_unless(in_array($task->status, $allowed, true), 409, 'La transición no está disponible en este estado.');
        abort_if(in_array($action, ['pause', 'incident', 'resolve', 'release', 'reassign'], true) && blank($reason), 422, 'Indica el motivo.');
        if (in_array($action, ['release', 'reassign', 'close'], true)) {
            abort_if($steps->contains(fn (OperationalTaskStep $step) => $step->kind === 'physical'
                && $step->status === $running), 409, 'Hay una acción física iniciada cuyo resultado queda por comprobar.');
        }

        switch ($action) {
            case 'assign':
            case 'reassign':
                abort_if($assigneeId === null, 422, 'Indica el responsable.');
                abort_if($action === 'assign' ? $task->assignee_id !== null
                    : ($task->assignee_id === null || (int) $task->assignee_id === $assigneeId), 409, 'La asignación no corresponde al estado vigente.');
                $task->assignee_id = $this->access->assignee($assigneeId, $task)->id;
                break;
            case 'start':
            case 'resume':
                $this->origins->resolve($task);
                $task->started_at ??= now();
                $task->status = $running;
                break;
            case 'pause':
            case 'resolve':
                $task->status = $paused;
                break;
            case 'incident':
                $task->status = $incident;
                break;
            case 'release':
                abort_if($task->assignee_id === null, 409, 'La tarea ya está libre.');
                $task->assignee_id = null;
                $task->status = $pending;
                break;
            case 'close':
                abort_if($steps->contains(fn (OperationalTaskStep $step) => $step->required
                    && $step->status !== OperationalTaskStep::CONFIRMED), 409, 'Quedan pasos obligatorios pendientes.');
                $this->origins->resolve($task);
                $task->status = OperationalTask::CLOSED;
                $task->closed_by = $actor->id;
                $task->closed_at = now();
                break;
        }
    }

    private function applyStep(OperationalTask $task, Collection $steps, User $actor, string $action, ?int $stepId, ?int $evidenceId): OperationalTaskStep
    {
        abort_unless($task->status === OperationalTask::IN_PROGRESS, 409, 'La tarea debe estar en curso.');
        $step = $steps->firstWhere('id', $stepId);
        abort_unless($step instanceof OperationalTaskStep, 404);
        abort_if($step->status === OperationalTaskStep::CONFIRMED || $steps->contains(fn (OperationalTaskStep $previous) => $previous->required
            && $previous->position < $step->position && $previous->status !== OperationalTaskStep::CONFIRMED), 409, 'El paso ya está confirmado o hay un paso obligatorio anterior.');
        abort_if($steps->contains(fn (OperationalTaskStep $other) => $other->id !== $step->id && $other->kind === 'physical'
            && $other->status === OperationalTask::IN_PROGRESS), 409, 'Comprueba el resultado del paso físico iniciado antes de continuar.');
        $origin = $this->origins->resolve($task);
        $step->started_at ??= now();
        if ($action === 'start_step') {
            abort_unless($step->status === OperationalTask::PENDING, 409, 'El paso ya está iniciado.');
            $this->origins->validateStep($origin, $task, $step);
            $step->status = OperationalTask::IN_PROGRESS;
        } else {
            $evidence = $this->origins->evidence($origin, $task, $step, $evidenceId);
            $step->fill([
                'status' => OperationalTaskStep::CONFIRMED, 'confirmed_at' => now(), 'confirmed_by' => $actor->id,
                'evidence_type' => $evidence['type'] ?? null, 'evidence_id' => $evidence['id'] ?? null, 'evidence' => $evidence,
            ]);
        }
        $step->save();

        return $step;
    }

    private function record(OperationalTask $task, User $actor, string $key, string $fingerprint, string $action, array $before = [], ?string $reason = null, ?OperationalTaskStep $step = null): array
    {
        $next = $task->steps->first(fn (OperationalTaskStep $step) => $step->status !== OperationalTaskStep::CONFIRMED
            && ($step->required || $step->status === OperationalTask::IN_PROGRESS));
        $result = [
            'task_id' => $task->id, 'status' => $task->status, 'assignee_id' => $task->assignee_id,
            'version' => $task->version, 'next_step_id' => $next?->id, 'step_id' => $step?->id,
            'step_status' => $step?->status, 'evidence' => $step?->evidence,
        ];
        $event = $task->events()->create([
            'operational_task_step_id' => $step?->id, 'operation_key' => $key, 'fingerprint' => $fingerprint,
            'action' => $action, 'actor_id' => $actor->id, 'reason' => $reason, 'correlation_id' => $key,
            'previous_status' => $before['status'] ?? null, 'new_status' => $task->status,
            'previous_assignee_id' => $before['assignee_id'] ?? null, 'new_assignee_id' => $task->assignee_id,
            'result' => $result,
        ]);
        $this->audit->record('operational_task_'.$action, 'operational_tasks', 'Comando de tarea operativa.',
            auditable: $task, subject: $step, user: $actor, clientId: $task->client_id, oldValues: $before,
            newValues: $result, metadata: ['task_event_id' => $event->id], correlationId: $key);

        return $result;
    }

    private function creationReplay(User $actor, OperationalTask $task, string $key, string $fingerprint): array
    {
        abort_unless($this->access->allows($actor, (int) $task->client_id, (int) $task->warehouse_id), 409, 'La clave ya se utilizó.');

        return $this->replay($task->events()->where('operation_key', $key)->firstOrFail(), $fingerprint);
    }

    private function replay(OperationalTaskEvent $event, string $fingerprint): array
    {
        abort_unless(hash_equals($event->fingerprint, $fingerprint), 409, 'La clave se utilizó con otros datos.');

        return $event->result;
    }

    private function fingerprint(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
