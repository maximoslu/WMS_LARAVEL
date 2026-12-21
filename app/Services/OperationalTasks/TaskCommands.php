<?php

namespace App\Services\OperationalTasks;

use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Pda\PdaWarehouseWork;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PackingStation;
use App\Services\Stock\PickingWaves;
use App\Services\Stock\StockPutaway;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TaskCommands
{
    public const ACTIONS = [
        'assign', 'start', 'resume', 'pause', 'incident', 'resolve', 'release', 'reassign', 'prioritize', 'start_step', 'confirm_step', 'close', 'reconcile_step', 'close_putaway',
    ];

    private const SUPERVISION = ['assign', 'reassign', 'prioritize', 'resolve'];

    private readonly StockPutaway $putaway;

    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskOrigin $origins,
        private readonly AuditLogService $audit,
        ?StockPutaway $putaway = null,
    ) {
        $this->putaway = $putaway ?? app(StockPutaway::class);
    }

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
        $putaway = $attributes['source_type'] === StockPutaway::SOURCE ? ($data['putaway'] ?? null) : null;
        if ($attributes['source_type'] === StockPutaway::SOURCE) {
            abort_unless($this->putaway->enabled() && $putaway !== null, 404);
        }
        $input = ['create', (int) $actor->id, $attributes, $steps];
        if ($putaway !== null) {
            $input[] = $putaway;
        }
        $fingerprint = $this->fingerprint($input);

        try {
            return DB::transaction(function () use ($actor, $key, $attributes, $steps, $fingerprint, $putaway): array {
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
                if ($putaway !== null) {
                    $this->putaway->assertPilotOpen($task);
                }
                $task->save();
                $task->setRelation('steps', $task->steps()->createMany($steps));
                if ($putaway !== null) {
                    $this->putaway->register($task, $putaway['movement_id'], $putaway['unit_id'],
                        $putaway['replenishment_destination_id'] ?? null, $putaway['replenishment_transfer_id'] ?? null);
                }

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

    public function acquire(User $user, int $taskId, array $data, string $sessionHash): array
    {
        return DB::transaction(function () use ($user, $taskId, $data, $sessionHash): array {
            $actor = $this->access->actor($user);
            abort_unless($actor->canWorkInPda() && $sessionHash !== '', 403);
            $task = OperationalTask::query()->lockForUpdate()->findOrFail($taskId);
            abort_unless($this->access->allows($actor, $task->client_id, $task->warehouse_id, lock: true), 404);
            abort_if(in_array($task->status, OperationalTask::TERMINAL_STATES, true), 409, 'La tarea está cerrada.');
            abort_if($task->assignee_id !== null && (int) $task->assignee_id !== (int) $actor->id, 409, 'La tarea tiene otro responsable.');
            abort_if($task->assignee_id === null && $task->status !== OperationalTask::PENDING, 409, 'La tarea requiere una revisión administrativa.');

            $key = strtolower($data['operation_key']);
            $version = (int) $data['version'];
            $fingerprint = $this->fingerprint(['acquire', (int) $actor->id, $version, $sessionHash]);
            $event = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
            if ($event) {
                $receipt = $this->replay($event, $fingerprint);
                $this->requireAssignment($task, $sessionHash, $key);

                return $receipt + ['assignment' => $this->assignment($task, $actor, $sessionHash)];
            }

            abort_if($task->hasActiveAssignment(), 409, 'La tarea tiene una asignación vigente.');
            if ($task->source_type === StockPutaway::SOURCE) {
                abort_unless($this->putaway->enabled(), 404);
                abort_if($task->steps()->where('kind', 'physical')->where('status', OperationalTask::IN_PROGRESS)->exists(),
                    409, 'Administración debe conciliar la instrucción física antes de retomar la tarea.');
            }
            abort_if($task->version !== $version, 409, 'La versión de la tarea ha cambiado.');
            $this->origins->resolve($task);
            $before = ['status' => $task->status, 'assignee_id' => $task->assignee_id, 'version' => $task->version];
            $task->fill([
                'assignee_id' => $actor->id, 'assignment_id' => $key, 'assignment_session_hash' => $sessionHash,
                'assignment_expires_at' => now()->addSeconds($this->assignmentTtl()), 'version' => $version + 1,
            ])->save();

            return $this->record($task->load('steps'), $actor, $key, $fingerprint, 'acquire', $before)
                + ['assignment' => $this->assignment($task, $actor, $sessionHash)];
        }, 3);
    }

    public function renew(User $user, int $taskId, string $assignmentId, string $sessionHash): array
    {
        return DB::transaction(function () use ($user, $taskId, $assignmentId, $sessionHash): array {
            $actor = $this->access->actor($user);
            $task = OperationalTask::query()->lockForUpdate()->findOrFail($taskId);
            $this->access->view($actor, $task, lock: true);
            abort_unless($actor->canWorkInPda() && (int) $actor->id === (int) $task->assignee_id, 403);
            $this->requireAssignment($task, $sessionHash, strtolower($assignmentId));
            $this->refreshExpiry($task);
            if ($task->isDirty('assignment_expires_at')) {
                $task->save();
            }

            return $this->assignment($task, $actor, $sessionHash);
        }, 3);
    }

    public function assignment(OperationalTask $task, User $actor, string $sessionHash): array
    {
        $active = $task->hasActiveAssignment();
        $owned = $active && (int) $task->assignee_id === (int) $actor->id && $task->assignment_session_hash === $sessionHash;

        return [
            'id' => $owned ? $task->assignment_id : null,
            'status' => match (true) {
                in_array($task->status, OperationalTask::TERMINAL_STATES, true) => 'closed',
                $owned => 'current',
                $active => 'busy',
                $task->assignment_id !== null => 'expired',
                default => 'unclaimed',
            },
            'expires_at' => $task->assignment_expires_at?->toJSON(),
            'heartbeat_seconds' => $this->heartbeatSeconds(),
        ];
    }

    public function execute(User $user, int $taskId, array $data, ?string $sessionHash = null, ?Closure $validateConfirmation = null): array
    {
        $key = strtolower($data['operation_key']);
        $action = $data['action'];
        abort_unless(in_array($action, self::ACTIONS, true) || $action === 'redirect_putaway' || ($action === 'review_receipt' && $validateConfirmation !== null), 422);
        $version = (int) $data['version'];
        $reason = $data['reason'] ?? null;
        $priority = $data['priority'] ?? null;
        $assigneeId = isset($data['assignee_id']) ? (int) $data['assignee_id'] : null;
        $stepId = isset($data['step_id']) ? (int) $data['step_id'] : null;
        $evidenceId = isset($data['evidence_id']) ? (int) $data['evidence_id'] : null;
        $assignmentId = isset($data['assignment_id']) ? strtolower($data['assignment_id']) : null;
        $resolution = $data['resolution'] ?? null;
        $observations = $data['observations'] ?? [];
        $receiptLines = $data['receipt_lines'] ?? [];
        $putaway = $data['putaway'] ?? [];
        if (isset($putaway['destination_id'])) {
            $putaway['destination_id'] = (int) $putaway['destination_id'];
        }
        if (isset($putaway['serials'])) {
            sort($putaway['serials'], SORT_STRING);
        }
        ksort($putaway);

        try {
            return DB::transaction(function () use ($user, $taskId, $key, $action, $version, $reason, $priority, $assigneeId, $stepId, $evidenceId, $assignmentId, $sessionHash, $resolution, $observations, $receiptLines, $validateConfirmation, $putaway): array {
                $actor = $this->access->actor($user);
                $task = OperationalTask::query()->lockForUpdate()->findOrFail($taskId);
                $supervision = in_array($action, self::SUPERVISION, true);
                $this->access->view($actor, $task, lock: true, supervision: $supervision);
                $this->authorizeAction($actor, $task, $action);
                $isPutaway = $task->source_type === StockPutaway::SOURCE;
                $isPicking = $task->source_type === GuidedPicking::SOURCE;
                abort_if(($isPutaway && ! $this->putaway->enabled())
                    || ($isPicking && ! GuidedPicking::enabledFor((int) $task->client_id, (int) $task->warehouse_id)), 404);
                abort_if($isPicking && in_array($action, ['review_receipt', 'reconcile_step'], true), 422);
                abort_if(! $isPutaway && ($putaway !== [] || in_array($action, ['redirect_putaway', 'close_putaway'], true)), 422);
                abort_if($isPutaway && $action === 'review_receipt', 422);
                $managed = $supervision || ($actor->canAccessRole(Role::ADMINISTRACION)
                    && in_array($action, ['incident', 'release', 'reconcile_step', 'redirect_putaway', 'close_putaway'], true));
                $input = [$action, (int) $actor->id, $version, $assigneeId, $stepId, $evidenceId, $reason];
                if ($action === 'prioritize') {
                    $input[] = $priority;
                }
                if ($action === 'reconcile_step') {
                    $input[] = $resolution;
                }
                if ($observations !== []) {
                    $input[] = $observations;
                }
                if ($receiptLines !== []) {
                    $input[] = ['receipt_lines' => $receiptLines];
                }
                if ($putaway !== []) {
                    $input[] = ['putaway' => $putaway];
                }
                $fingerprint = $this->fingerprint($managed ? $input : [...$input, $assignmentId, $sessionHash]);
                // MySQL must read the receipt committed by any writer that held the task lock.
                $event = $task->events()->where('operation_key', $key)->lockForUpdate()->first();
                if ($event) {
                    if ($validateConfirmation !== null) {
                        $this->requireAssignment($task, $sessionHash, $assignmentId);
                    }
                    if (! $managed && ! ($action === 'close' && $task->status === OperationalTask::CLOSED)) {
                        abort_unless($assignmentId !== null && $sessionHash !== null && $task->assignment_id === $assignmentId
                            && $task->assignment_session_hash === $sessionHash, 409, 'El recibo pertenece a otra asignación. Recupera la tarea.');
                    }

                    return $this->replay($event, $fingerprint);
                }
                abort_if($task->version !== $version, 409, 'La versión de la tarea ha cambiado.');
                abort_if(in_array($task->status, OperationalTask::TERMINAL_STATES, true), 409, 'La tarea está cerrada.');
                if (! $managed) {
                    $this->requireAssignment($task, $sessionHash, $assignmentId);
                    $this->refreshExpiry($task);
                }

                $before = ['status' => $task->status, 'assignee_id' => $task->assignee_id, 'version' => $task->version];
                $steps = $task->steps()->lockForUpdate()->get();
                $task->setRelation('steps', $steps);
                if ($isPicking && in_array($action, ['start_step', 'close'], true)) {
                    app(PickingWaves::class)->assertAllowed($task, $action);
                }
                $step = null;
                $confirmation = null;
                $putawayResult = [];
                if ($action === 'reconcile_step') {
                    [$step, $confirmation, $putawayResult] = $this->reconcileStep($task, $steps, $actor, $stepId, $evidenceId, $reason, $resolution, $putaway, $key);
                } elseif ($action === 'close_putaway') {
                    abort_unless(filled($reason) && ! $task->hasActiveAssignment(), 409, 'Documenta el cierre y espera a que venza la asignación.');
                    $step = $steps->sole();
                    $outcome = $this->putaway->closureOutcome($task, $step);
                    if ($outcome === 'destination') {
                        $this->origins->evidence($this->origins->resolve($task), $task, $step, $step->evidence_id);
                    }
                    $this->finish($task, $actor);
                    $putawayResult = ['closure' => $outcome];
                } elseif ($action === 'redirect_putaway') {
                    abort_unless(isset($putaway['destination_id']) && filled($reason), 422);
                    $this->putaway->redirect($task, $actor, $putaway['destination_id'], $reason);
                } elseif (in_array($action, ['start_step', 'confirm_step', 'review_receipt'], true)) {
                    [$step, $confirmation] = $this->applyStep($task, $steps, $actor, $action, $stepId, $evidenceId, $validateConfirmation, $putaway, $key, $sessionHash, $observations);
                    if ($confirmation['inventory_difference'] ?? false) {
                        $task->status = OperationalTask::INCIDENT;
                        $reason = 'Diferencia de inventario registrada sin ajustar existencias.';
                    }
                    if ($isPicking && $action === 'confirm_step' && $step->kind === 'physical') {
                        app(PickingWaves::class)->releaseCart($task);
                    }
                } elseif ($action === 'prioritize') {
                    abort_unless(is_string($priority) && isset(OperationalTask::PRIORITIES[$priority]) && filled($reason), 422);
                    $before['priority'] = $task->priority;
                    $task->priority = OperationalTask::PRIORITIES[$priority];
                    $putawayResult = ['priority' => $task->priority];
                } else {
                    $this->applyState($task, $steps, $actor, $action, $assigneeId, $reason);
                    if ($isPicking && $action === 'close') {
                        $putawayResult = ['picking_handoff' => app(GuidedPicking::class)->finish($task, $key)];
                    }
                }
                $task->version++;
                $task->save();

                if (isset($putawayResult['picking_handoff'])) {
                    app(PackingStation::class)->acceptPicking($putawayResult['picking_handoff']);
                }

                return $this->record($task, $actor, $key, $fingerprint, $action, $before, $reason, $step, $confirmation, $putawayResult);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'El comprobante ya está asociado a un paso confirmado.');
        }
    }

    private function authorizeAction(User $actor, OperationalTask $task, string $action): void
    {
        if (in_array($action, self::SUPERVISION, true)) {
            abort_unless($actor->canAccessRole(Role::ALMACEN), 403);

            return;
        }

        $administrative = in_array($action, ['reconcile_step', 'redirect_putaway', 'close_putaway'], true);
        $manager = $actor->canAccessRole(Role::ADMINISTRACION);
        $owner = (int) $task->assignee_id === (int) $actor->id;
        abort_unless($administrative ? $manager : ($owner || ($manager && in_array($action, ['incident', 'release'], true))), 403);
    }

    public function cancelFromSource(User $user, int $taskId, string $key): void
    {
        DB::transaction(function () use ($user, $taskId, $key): void {
            $actor = $this->access->actor($user);
            abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);
            $task = OperationalTask::query()->lockForUpdate()->findOrFail($taskId);
            $this->access->view($actor, $task, lock: true);
            if (in_array($task->status, OperationalTask::TERMINAL_STATES, true)
                || $task->events()->where('operation_key', $key)->exists()) {
                return;
            }

            $model = TaskOrigin::SOURCES[$task->source_type] ?? null;
            $source = $model ? $model::query()->where('client_id', $task->client_id)->lockForUpdate()->find($task->source_id) : null;
            abort_unless($source?->status === 'cancelled', 409, 'El origen no está cancelado.');
            $steps = $task->steps()->lockForUpdate()->get();
            $physical = $steps->contains(fn (OperationalTaskStep $step) => $step->kind === 'physical'
                && $step->status !== OperationalTask::PENDING);
            $before = ['status' => $task->status, 'assignee_id' => $task->assignee_id, 'version' => $task->version];
            $task->status = $physical ? OperationalTask::INCIDENT : OperationalTask::CANCELLED;
            if (! $physical) {
                $task->closed_by = $actor->id;
                $task->closed_at = now();
                $task->forgetAssignment();
            }
            $task->version++;
            $task->save();
            $task->setRelation('steps', $steps);
            $this->record($task, $actor, $key, $this->fingerprint(['source_cancelled', $taskId]),
                $physical ? 'incident' : 'source_cancelled', $before,
                $physical ? 'Origen cancelado. Concilia el trabajo físico antes de reasignar.' : 'El documento de origen se ha cancelado.',
                extra: $physical ? [] : ['closure' => 'cancelled']);
        }, 3);
    }

    private function applyState(OperationalTask $task, Collection $steps, User $actor, string $action, ?int $assigneeId, ?string $reason): void
    {
        $pending = OperationalTask::PENDING;
        $running = OperationalTask::IN_PROGRESS;
        $paused = OperationalTask::PAUSED;
        $incident = OperationalTask::INCIDENT;
        $allowed = match ($action) {
            'assign', 'start' => [$pending],
            'reassign' => $task->assignment_id !== null && ! $task->hasActiveAssignment() ? [$pending, $paused, $running] : [$pending, $paused],
            'resume' => [$paused],
            'pause', 'close' => [$running],
            'incident' => [$running, $paused],
            'resolve' => [$incident],
            'release' => [$pending, $running, $paused],
        };
        abort_unless(in_array($task->status, $allowed, true), 409, 'La transición no está disponible en este estado.');
        abort_if(in_array($action, ['pause', 'incident', 'resolve', 'release', 'reassign'], true) && blank($reason), 422, 'Indica el motivo.');
        if (in_array($action, ['release', 'reassign', 'close'], true)
            || ($action === 'resolve' && $task->source_type === StockPutaway::SOURCE && ! $task->hasActiveAssignment())) {
            abort_if($steps->contains(fn (OperationalTaskStep $step) => $step->kind === 'physical'
                && $step->status === $running), 409, 'Hay una acción física iniciada cuyo resultado queda por comprobar.');
        }

        switch ($action) {
            case 'assign':
            case 'reassign':
                abort_if($assigneeId === null, 422, 'Indica el responsable.');
                if ($task->source_type === 'replenishment_job') {
                    abort_unless((int) $this->origins->resolve($task)->operator_id === $assigneeId, 409,
                        'Reasigna primero la reubicación original y concilia cualquier acción física iniciada.');
                }
                if ($task->source_type === 'inventory_count') {
                    $inventory = $this->origins->resolve($task);
                    $owner = $task->occurrence === 'om019-first' ? $inventory->counter_id : $inventory->recounter_id;
                    abort_unless((int) $owner === $assigneeId, 409, 'El responsable debe coincidir con la ronda del recuento.');
                }
                abort_if($action === 'assign' ? $task->assignee_id !== null
                    : ($task->assignee_id === null || (int) $task->assignee_id === $assigneeId), 409, 'La asignación no corresponde al estado vigente.');
                $task->assignee_id = $this->access->assignee($assigneeId, $task)->id;
                $task->forgetAssignment();
                if ($task->status === $running) {
                    $task->status = $paused;
                }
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
                $task->forgetAssignment();
                $task->status = $pending;
                break;
            case 'close':
                abort_if($steps->contains(fn (OperationalTaskStep $step) => $step->required
                    && $step->status !== OperationalTaskStep::CONFIRMED), 409, 'Quedan pasos obligatorios pendientes.');
                $this->origins->resolve($task);
                $this->finish($task, $actor);
                break;
        }
    }

    private function finish(OperationalTask $task, User $actor): void
    {
        $task->status = OperationalTask::CLOSED;
        $task->forgetAssignment();
        $task->closed_by = $actor->id;
        $task->closed_at = now();
    }

    private function applyStep(OperationalTask $task, Collection $steps, User $actor, string $action, ?int $stepId, ?int $evidenceId, ?Closure $validateConfirmation, array $putaway, string $key, ?string $sessionHash, array $observations): array
    {
        $isPutaway = $task->source_type === StockPutaway::SOURCE;
        if ($isPutaway) {
            abort_unless(isset($putaway['destination_id'], $putaway['unit']) && $evidenceId === null, 422, 'Coteja la matrícula y el destino.');
        }
        abort_unless($task->status === OperationalTask::IN_PROGRESS, 409, 'La tarea debe estar en curso.');
        $step = $steps->firstWhere('id', $stepId);
        abort_unless($step instanceof OperationalTaskStep, 404);
        abort_if($step->status === OperationalTaskStep::CONFIRMED || $steps->contains(fn (OperationalTaskStep $previous) => $previous->required
            && $previous->position < $step->position && $previous->status !== OperationalTaskStep::CONFIRMED), 409, 'El paso ya está confirmado o hay un paso obligatorio anterior.');
        abort_if($steps->contains(fn (OperationalTaskStep $other) => $other->id !== $step->id && $other->kind === 'physical'
            && $other->status === OperationalTask::IN_PROGRESS), 409, 'Comprueba el resultado del paso físico iniciado antes de continuar.');
        $origin = $this->origins->resolve($task);
        abort_if($action === 'confirm_step' && PdaWarehouseWork::uses($task) && $validateConfirmation === null, 403,
            'Confirma este paso desde el terminal y su sesión operativa.');
        $step->started_at ??= now();
        $confirmation = null;
        if ($action === 'start_step') {
            abort_unless($step->status === OperationalTask::PENDING, 409, 'El paso ya está iniciado.');
            $this->origins->validateStep($origin, $task, $step);
            if ($isPutaway) {
                $this->putaway->issue($task, $putaway);
            }
            $step->status = OperationalTask::IN_PROGRESS;
        } elseif ($task->source_type === GuidedPicking::SOURCE) {
            abort_unless($validateConfirmation !== null && $evidenceId === null
                && ($step->kind === 'check' || $step->status === OperationalTask::IN_PROGRESS), 409, 'Inicia y confirma el paso desde la PDA.');
            $this->origins->validateStep($origin, $task, $step);
            $confirmation = app(GuidedPicking::class)->confirm($task, $step, $observations, $actor);
            $this->confirmStep($step, $actor, ['type' => 'picking', 'id' => $confirmation['picking_line_id']]);
        } else {
            if ($isPutaway) {
                abort_unless($step->status === OperationalTask::IN_PROGRESS, 409, 'Obtén primero la instrucción física.');
                $evidenceId = $this->putaway->confirm($task, $actor, $putaway, $key, $sessionHash);
                $confirmation = ['mode' => 'putaway', 'movement_id' => $evidenceId];
            } elseif ($validateConfirmation !== null) {
                [$evidenceId, $confirmation] = $validateConfirmation($origin, $task, $step, $evidenceId);
            }
            if ($action !== 'review_receipt') {
                $this->confirmStep($step, $actor, $this->origins->evidence($origin, $task, $step, $evidenceId));
            }
        }
        $step->save();

        return [$step, $confirmation];
    }

    private function reconcileStep(OperationalTask $task, Collection $steps, User $actor, ?int $stepId, ?int $evidenceId, ?string $reason, ?string $resolution, array $putaway, string $key): array
    {
        abort_if(blank($reason), 422, 'Documenta la comprobación física.');
        $isPutaway = $task->source_type === StockPutaway::SOURCE;
        $confirmPutaway = $isPutaway && $evidenceId === null
            && isset($putaway['destination_id'], $putaway['unit'], $putaway['location']);
        $unknown = $isPutaway && $resolution === 'unknown' && $evidenceId === null && $putaway === [];
        abort_unless($unknown || ($resolution === 'confirmed' && ($evidenceId !== null || $confirmPutaway))
            || ($resolution === 'not_executed' && $evidenceId === null),
            422, 'Indica el resultado comprobado y, si se ejecutó el paso, su comprobante.');
        abort_if($task->hasActiveAssignment(), 409, 'La sesión operativa todavía está vigente.');
        abort_unless(in_array($task->status, [OperationalTask::IN_PROGRESS, OperationalTask::PAUSED, OperationalTask::INCIDENT], true), 409);
        $step = $steps->firstWhere('id', $stepId);
        abort_unless($step instanceof OperationalTaskStep, 404);
        abort_unless($step->kind === 'physical' && $step->status === OperationalTask::IN_PROGRESS, 409, 'El paso no tiene resultado pendiente de comprobación.');
        $result = [];
        if ($isPutaway) {
            $instruction = $this->putaway->instruction($task);
            abort_unless($instruction !== null, 409, 'No hay una instrucción pendiente para conciliar.');
            $outcome = match ($resolution) {
                'unknown' => 'unknown', 'confirmed' => 'destination', default => 'origin'
            };
            $result = ['reconciliation' => ['outcome' => $outcome, ...$instruction, 'observed_location' => $putaway['location'] ?? null]];
        }
        if ($unknown) {
            $task->status = OperationalTask::INCIDENT;

            return [$step, null, $result];
        }

        $origin = $this->origins->resolve($task);
        $confirmation = null;
        if ($resolution === 'confirmed') {
            if ($confirmPutaway) {
                $evidenceId = $this->putaway->confirm($task, $actor, $putaway, $key, reconcile: true);
                $confirmation = ['mode' => 'putaway', 'movement_id' => $evidenceId];
            }
            $this->confirmStep($step, $actor, $this->origins->evidence($origin, $task, $step, $evidenceId));
        } else {
            $this->origins->requireNoPhysicalResult($origin, $task, $step);
            if ($task->source_type === StockPutaway::SOURCE) {
                $this->putaway->reconcileAtOrigin($task, $putaway);
            }
            $step->fill(['status' => OperationalTask::PENDING, 'started_at' => null]);
        }
        $step->save();
        if ($isPutaway && $resolution === 'not_executed' && $this->putaway->isReplenishment($task)) {
            $this->finish($task, $actor);

            return [$step, $confirmation, $result];
        }
        $task->forgetAssignment();
        if ($task->status === OperationalTask::IN_PROGRESS) {
            $task->status = OperationalTask::PAUSED;
        }

        return [$step, $confirmation, $result];
    }

    private function confirmStep(OperationalTaskStep $step, User $actor, ?array $evidence): void
    {
        $step->fill([
            'status' => OperationalTaskStep::CONFIRMED, 'confirmed_at' => now(), 'confirmed_by' => $actor->id,
            'evidence_type' => $evidence['type'] ?? null, 'evidence_id' => $evidence['id'] ?? null, 'evidence' => $evidence,
        ]);
    }

    private function requireAssignment(OperationalTask $task, ?string $sessionHash, ?string $assignmentId): void
    {
        abort_unless($sessionHash !== null && $sessionHash !== '' && $assignmentId !== null
            && $task->hasActiveAssignment() && $task->assignment_id === $assignmentId
            && $task->assignment_session_hash === $sessionHash, 409, 'La asignación no está vigente en esta sesión. Recupera la tarea.');
    }

    private function assignmentTtl(): int
    {
        return max(30, (int) config('operational_tasks.assignment_ttl_seconds'));
    }

    private function heartbeatSeconds(): int
    {
        return min(max(5, (int) config('operational_tasks.heartbeat_seconds')), intdiv($this->assignmentTtl(), 2));
    }

    private function refreshExpiry(OperationalTask $task): void
    {
        $now = now();
        if ($task->assignment_expires_at->lessThanOrEqualTo($now->copy()->addSeconds($this->assignmentTtl() - $this->heartbeatSeconds()))) {
            $task->assignment_expires_at = $now->addSeconds($this->assignmentTtl());
        }
    }

    private function record(OperationalTask $task, User $actor, string $key, string $fingerprint, string $action, array $before = [], ?string $reason = null, ?OperationalTaskStep $step = null, ?array $confirmation = null, array $extra = []): array
    {
        $next = isset($extra['closure']) ? null : $task->nextStep();
        $result = [
            'task_id' => $task->id, 'status' => $task->status, 'assignee_id' => $task->assignee_id,
            'version' => $task->version, 'next_step_id' => $next?->id, 'step_id' => $step?->id,
            'step_status' => $step?->status, 'evidence' => $step?->evidence, ...$extra,
        ];
        if ($confirmation !== null) {
            $result['confirmation'] = ['operation_key' => $key, ...$confirmation];
            if ($action !== 'review_receipt') {
                $result['confirmation']['confirmed_at'] = $step->confirmed_at->toJSON();
            }
        }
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
