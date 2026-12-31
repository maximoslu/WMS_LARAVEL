<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobileReceiptCheckCompletionFixture
{
    private const INSTRUCTION = 'Coteja la documentación de la entrada.';

    private readonly MobileReceiptTaskCreationFixture $origins;

    public function __construct(private readonly string $cohort)
    {
        $this->origins = new MobileReceiptTaskCreationFixture($cohort);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $manifest = $this->origins->seed();
            $operator = $this->actor('almacen', Role::ALMACEN);
            $admin = $this->actor('administracion', Role::ADMINISTRACION);
            $commands = app(TaskCommands::class);
            $primary = $this->create($commands, $admin, $manifest['clientId'], $manifest['warehouseId'], $manifest['receiptId']);
            $web = $this->create($commands, $admin, $manifest['clientId'], $manifest['warehouseId'], $manifest['controlReceiptId']);
            $commands->acquire($operator, $web->id, ['version' => $web->version, 'operation_key' => (string) Str::uuid()],
                hash('sha256', (string) Str::uuid()));
            $outsideScope = DB::table('operational_task_scopes')->where('client_id', $manifest['otherClientId'])
                ->where('warehouse_id', $manifest['otherWarehouseId'])->where('user_id', $admin->id);
            $outsideScope->update(['enabled' => true]);
            try {
                $outside = $this->create($commands, $admin, $manifest['otherClientId'], $manifest['otherWarehouseId'], $manifest['otherReceiptId']);
            } finally {
                $outsideScope->update(['enabled' => false]);
            }
            $baseline = $manifest['baseline'] + $this->taskSnapshot($primary, [$web->id, $outside->id]);
            $this->audit($baseline, false);

            return [
                'taskId' => (string) $primary->id, 'reference' => 'Tarea #'.$primary->id, 'stepId' => (string) $primary->steps()->sole()->id,
                'clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId'],
                'receiptId' => $manifest['receiptId'], 'receiptReference' => $manifest['reference'],
                'webTaskId' => (string) $web->id, 'webReference' => 'Tarea #'.$web->id,
                'otherTaskId' => (string) $outside->id, 'otherClientId' => $manifest['otherClientId'], 'otherWarehouseId' => $manifest['otherWarehouseId'],
                'operatorLogin' => $operator->email, 'adminLogin' => $admin->email, 'baseline' => $baseline,
            ];
        }, 3);
    }

    private function create(TaskCommands $commands, User $admin, string $clientId, string $warehouseId, string $receiptId): OperationalTask
    {
        $result = $commands->create($admin, [
            'operation_key' => (string) Str::uuid(), 'source_type' => 'receipt', 'source_id' => (int) substr($receiptId, strlen('entrada-')),
            'client_id' => (int) $clientId, 'warehouse_id' => (int) $warehouseId, 'kind' => 'recepcion', 'occurrence' => 'comprobacion',
            'priority' => 'urgent', 'steps' => [['kind' => 'check', 'required' => true, 'instruction' => self::INSTRUCTION]],
        ], source: 'mobile');

        return OperationalTask::query()->findOrFail($result['task_id']);
    }

    public function audit(array $expected, bool $consumerStarted): array
    {
        $primary = $this->task('A1');
        $web = $this->task('A2');
        $outside = $this->task('B1');
        $step = $primary->steps()->sole();
        $events = $primary->events()->orderBy('id')->get();
        $ledger = $this->taskAudits([$primary->id])->get();
        $operator = $this->actor('almacen', Role::ALMACEN);
        $actual = $this->origins->originSnapshot() + $this->taskSnapshot($primary, [$web->id, $outside->id]);
        $actions = $consumerStarted ? ['create', 'acquire', 'start', 'confirm_step', 'close'] : ['create'];
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'tareas.unicamente_cohorte' => OperationalTask::query()->whereIn('client_id', [$primary->client_id, $outside->client_id])->count() === 3,
            'eventos.orden' => $events->pluck('action')->all() === $actions,
            'auditoria.orden' => $ledger->pluck('event')->all() === array_map(fn (string $action): string => 'operational_task_'.$action, $actions),
            'tarea.sin_toma' => $primary->assignment_id === null && $primary->assignment_session_hash === null && $primary->assignment_expires_at === null,
            'paso.sin_prueba_fisica' => $step->evidence === null && $step->evidence_type === null && $step->evidence_id === null,
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        if ($consumerStarted && $checks['eventos.orden'] && $checks['auditoria.orden']) {
            [, $take, $start, $confirmation, $closure] = $events;
            $proof = $confirmation->result['confirmation'] ?? [];
            $checks += [
                'tarea.cerrada' => $primary->status === OperationalTask::CLOSED && $primary->version === 5
                    && (int) $primary->assignee_id === $operator->id && (int) $primary->closed_by === $operator->id
                    && $primary->started_at !== null && $primary->closed_at !== null,
                'paso.confirmado' => $step->status === OperationalTaskStep::CONFIRMED && $step->started_at !== null
                    && $step->confirmed_at !== null && (int) $step->confirmed_by === $operator->id,
                'toma.previa' => $take->previous_assignee_id === null && (int) $take->new_assignee_id === $operator->id
                    && $take->new_status === OperationalTask::PENDING && ($take->result['version'] ?? null) === 2
                    && $take->correlation_id === $take->operation_key && $ledger[1]->correlation_id === $take->operation_key
                    && ($ledger[1]->metadata['task_event_id'] ?? null) === $take->id,
                'cierre.transiciones' => $start->previous_status === OperationalTask::PENDING && $start->new_status === OperationalTask::IN_PROGRESS
                    && $confirmation->new_status === OperationalTask::IN_PROGRESS && $closure->previous_status === OperationalTask::IN_PROGRESS
                    && $closure->new_status === OperationalTask::CLOSED && $closure->correlation_id === $closure->operation_key,
                'cierre.acuse_documental' => (int) $confirmation->operational_task_step_id === $step->id
                    && ($proof['mode'] ?? null) === 'receipt_documentary' && ($proof['closure_key'] ?? null) === $closure->operation_key
                    && preg_match('/\A[0-9a-f]{64}\z/', (string) ($proof['closure_fingerprint'] ?? '')) === 1
                    && ($confirmation->result['step_status'] ?? null) === OperationalTaskStep::CONFIRMED
                    && ($closure->result['status'] ?? null) === OperationalTask::CLOSED && ($closure->result['version'] ?? null) === 5,
                'cierre.actor_y_versiones' => $events->slice(1)->every(fn ($event) => (int) $event->actor_id === $operator->id)
                    && $events->pluck('result.version')->all() === [1, 2, 3, 4, 5],
                'auditoria.mobile_correlacionada' => $ledger->slice(2)->every(fn (AuditLog $entry, int $index) => $entry->source === 'mobile'
                    && (int) $entry->user_id === $operator->id && $entry->correlation_id === $events[$index]->correlation_id
                    && ($entry->metadata['task_event_id'] ?? null) === $events[$index]->id),
            ];
        } elseif (! $consumerStarted) {
            $checks['tarea.pendiente'] = $primary->status === OperationalTask::PENDING && $primary->version === 1
                && $primary->assignee_id === null && $primary->closed_at === null && $step->status === OperationalTask::PENDING;
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileReceiptTaskCreationAuditException($failed);
        }

        return [
            'receiptCheckCompletions' => $consumerStarted ? 1 : 0, 'receiptCheckMobileTakes' => $consumerStarted ? 1 : 0,
            'receiptCheckCompletionEvents' => $events->count() - 1, 'receiptCheckCompletionStatus' => $primary->status,
            'receiptCheckCompletionStepStatus' => $step->status, 'receiptCheckCompletionMovements' => 0,
        ];
    }

    private function task(string $suffix): OperationalTask
    {
        $receipt = GoodsReceipt::query()->where('receipt_number', 'MOB-'.$this->cohort.'-DOC-'.$suffix)->sole();

        return OperationalTask::query()->where('client_id', $receipt->client_id)->where('source_type', 'receipt')
            ->where('source_id', $receipt->id)->where('occurrence', 'comprobacion')->sole();
    }

    private function taskSnapshot(OperationalTask $primary, array $controlIds): array
    {
        $unchanged = [
            'tarea.identidad' => $primary->only(['id', 'client_id', 'warehouse_id', 'kind', 'source_type', 'source_id', 'occurrence', 'creation_key', 'priority', 'created_by', 'created_at']),
            'paso.identidad' => $primary->steps()->sole()->only(['id', 'position', 'instruction', 'source_ref', 'required', 'kind']),
            'evento.alta' => $primary->events()->where('action', 'create')->orderBy('id')->get(),
            'auditoria.alta' => $this->taskAudits([$primary->id])->where('event', 'operational_task_create')->get(),
            'controles.tareas' => DB::table('operational_tasks')->whereIn('id', $controlIds)->orderBy('id')->get(),
            'controles.pasos' => DB::table('operational_task_steps')->whereIn('operational_task_id', $controlIds)->orderBy('id')->get(),
            'controles.eventos' => DB::table('operational_task_events')->whereIn('operational_task_id', $controlIds)->orderBy('id')->get(),
            'controles.auditoria' => $this->taskAudits($controlIds)->get(),
        ];

        return array_map(static fn ($value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)), $unchanged);
    }

    private function taskAudits(array $tasks): Builder
    {
        return AuditLog::query()->where('module', 'operational_tasks')->where('auditable_type', (new OperationalTask)->getMorphClass())
            ->whereIn('auditable_id', $tasks)->orderBy('id');
    }

    private function actor(string $name, string $role): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
    }

    public function close(): array
    {
        return $this->origins->close();
    }
}
