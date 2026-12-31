<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskScope;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobileSupervisorTaskAssignmentFixture
{
    private const REASSIGN_REASON = 'Relevo sintetico del operario de recepcion';

    private readonly string $action;

    private readonly string $auditEvent;

    private readonly MobileGuidedReceiptFixture $primary;

    private readonly MobileGuidedReceiptFixture $outside;

    public function __construct(string $cohort, private readonly bool $reassignment = false)
    {
        $this->action = $reassignment ? 'reassign' : 'assign';
        $this->auditEvent = 'operational_task_'.$this->action;
        $suffix = $reassignment ? 'TASK-REASSIGN' : 'TASK-ASSIGN';
        $this->primary = new MobileGuidedReceiptFixture($cohort, unitSuffix: $suffix);
        $this->outside = new MobileGuidedReceiptFixture($cohort, unitSuffix: $suffix.'-B');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $primary = $this->primary->seed();
            $outside = $this->outside->seed();
            $this->primary->audit(false);
            $this->outside->audit(false);
            $selected = $this->actor('almacen2');
            $other = $this->actor('almacen');
            $admin = $this->actor('administracion');
            OperationalTaskScope::query()->create([
                'client_id' => $primary['guidedReceiptClientId'], 'warehouse_id' => $primary['guidedReceiptWarehouseId'],
                'user_id' => $selected->id, 'enabled' => true,
            ]);
            OperationalTaskScope::query()->where('client_id', $outside['guidedReceiptClientId'])
                ->where('warehouse_id', $outside['guidedReceiptWarehouseId'])->where('user_id', $admin->id)
                ->sole()->update(['enabled' => false]);

            $task = $this->task($this->primary);
            if ($this->reassignment) {
                app(TaskCommands::class)->acquire($other, $task->id, [
                    'operation_key' => (string) Str::uuid(), 'version' => $task->version,
                ], hash('sha256', (string) Str::uuid()));
                $task->refresh();
            }
            $tasks = ['primary' => $task, 'outside' => $this->task($this->outside)];
            $baseline = $this->snapshot($tasks) + ['version_inicial' => hash('sha256', (string) $task->version)];
            $this->audit($baseline, false);

            return [
                'taskId' => (string) $task->id, 'version' => $task->version, 'reference' => 'Tarea #'.$task->id,
                'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
                'operatorId' => (string) $selected->id, 'operatorName' => $selected->name,
                'otherOperatorId' => (string) $other->id, 'otherOperatorName' => $other->name,
                'otherTaskId' => $outside['guidedReceiptTaskId'], 'otherReference' => 'Tarea #'.$outside['guidedReceiptTaskId'],
                'baseline' => $baseline,
            ] + ($this->reassignment ? [
                'reason' => self::REASSIGN_REASON,
                'status' => $task->status,
                'leaseActive' => $task->hasActiveAssignment(),
                'leaseExpiresAt' => $task->assignment_expires_at->utc()->toIso8601ZuluString(),
                'currentOperatorLogin' => $other->email,
                'operatorLogin' => $selected->email,
            ] : []);
        }, 3);
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }

    private function task(MobileGuidedReceiptFixture $fixture): OperationalTask
    {
        $receipt = $fixture->receipt();

        return OperationalTask::query()->where('client_id', $receipt->client_id)->where('kind', 'recepcion')
            ->where('source_type', 'receipt')->where('source_id', $receipt->id)->sole();
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $primary = $this->task($this->primary);
        $outside = $this->task($this->outside);
        $tasks = ['primary' => $primary, 'outside' => $outside];
        $clients = [$primary->client_id, $outside->client_id];
        $operator = $this->actor('almacen2');
        $previousOperator = $this->reassignment ? $this->actor('almacen') : null;
        $admin = $this->actor('administracion');
        $assignments = OperationalTaskEvent::query()->whereIn('operational_task_id', [$primary->id, $outside->id])->where('action', $this->action)->get();
        $records = AuditLog::query()->whereIn('client_id', $clients)->where('event', $this->auditEvent)->get();
        $event = $assignments->first();
        $record = $records->first();
        $initialVersion = $consumerStarted ? (int) ($record->old_values['version'] ?? 0) : $primary->version;
        $actual = $this->snapshot($tasks) + ['version_inicial' => hash('sha256', (string) $initialVersion)];
        $checks = ['base.campos' => count($expected) === count($actual)];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach ($tasks as $side => $task) {
            $receipt = $side === 'primary' ? $this->primary->receipt() : $this->outside->receipt();
            $checks += [
                $side.'.tarea_pendiente' => $task->status === OperationalTask::PENDING && $task->started_at === null && $task->closed_at === null,
                $side.'.albaran_borrador' => ! $receipt->isConfirmed() && ! $receipt->hasStockApplied(),
            ];
            if ($side === 'outside' || $consumerStarted || ! $this->reassignment) {
                $checks[$side.'.sin_lease'] = $task->assignment_id === null && $task->assignment_session_hash === null && $task->assignment_expires_at === null;
            }
        }
        if ($this->reassignment) {
            $acquisitions = $primary->events()->where('action', 'acquire')->get();
            $acquisition = $acquisitions->first();
            $checks['toma_anterior.canonica'] = $acquisitions->count() === 1 && (int) $acquisition?->actor_id === $previousOperator->id
                && $acquisition?->previous_assignee_id === null && (int) $acquisition?->new_assignee_id === $previousOperator->id
                && $acquisition?->new_status === OperationalTask::PENDING && ($acquisition->result['version'] ?? null) === $initialVersion;
            if (! $consumerStarted) {
                $checks['toma_anterior.custodia'] = $primary->assignment_id !== null && $primary->assignment_id === $acquisition?->operation_key
                    && $primary->assignment_session_hash !== null && $primary->assignment_expires_at !== null;
            }
        }
        $checks += [
            'fuera_de_ambito.sin_responsable' => $outside->assignee_id === null,
            'inventario.sin_partidas' => ! StockPallet::query()->whereIn('client_id', $clients)->exists(),
            'inventario.sin_movimientos' => ! InventoryMovement::query()->whereIn('client_id', $clients)->exists(),
        ];
        if ($consumerStarted) {
            $step = $primary->steps()->sole();
            $checks += [
                'asignacion.responsable_seleccionado' => (int) $primary->assignee_id === $operator->id,
                'asignacion.version_incrementada' => $initialVersion > 0 && $primary->version === $initialVersion + 1,
                'asignacion.evento_unico' => $assignments->count() === 1,
                'asignacion.auditoria_unica' => $records->count() === 1,
                'asignacion.evento_identidad' => $event !== null && (int) $event->operational_task_id === $primary->id
                    && (int) $event->actor_id === $admin->id && $event->previous_assignee_id === $previousOperator?->id
                    && $event->reason === ($this->reassignment ? self::REASSIGN_REASON : null)
                    && (int) $event->new_assignee_id === $operator->id && $event->operational_task_step_id === null,
                'asignacion.evento_pendiente' => $event?->previous_status === OperationalTask::PENDING && $event?->new_status === OperationalTask::PENDING
                    && ($event->result['status'] ?? null) === OperationalTask::PENDING
                    && ($event->result['version'] ?? null) === $primary->version
                    && (int) ($event->result['assignee_id'] ?? 0) === $operator->id
                    && (int) ($event->result['next_step_id'] ?? 0) === $step->id,
                'asignacion.auditoria_identidad' => $record !== null && $event !== null && $record->source === 'mobile'
                    && $record->auditable_type === $primary->getMorphClass() && (int) $record->auditable_id === $primary->id
                    && (int) $record->user_id === $admin->id && (int) $record->client_id === (int) $primary->client_id
                    && (int) ($record->metadata['task_event_id'] ?? 0) === $event->id
                    && (int) ($record->metadata['warehouse_id'] ?? 0) === (int) $primary->warehouse_id
                    && ($record->old_values['assignee_id'] ?? null) === $previousOperator?->id
                    && (int) ($record->new_values['assignee_id'] ?? 0) === $operator->id
                    && ($record->new_values['version'] ?? null) === $primary->version,
                'asignacion.correlacion' => $event !== null && $record !== null && Str::isUuid($event->operation_key)
                    && $event->correlation_id === $event->operation_key && $record->correlation_id === $event->operation_key,
            ];
        } else {
            $checks += [
                'inicio.responsable' => $primary->assignee_id === $previousOperator?->id,
                'inicio.sin_evento' => $assignments->isEmpty(),
                'inicio.sin_auditoria' => $records->isEmpty(),
            ];
        }

        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorTaskAssignmentAuditException($failed, $this->reassignment);
        }

        return [
            'supervisorTaskAssignments' => $assignments->count(), 'supervisorTaskAssignmentAudits' => $records->count(),
            'supervisorTaskAssignedOperatorId' => $consumerStarted ? (string) $operator->id : null,
            'supervisorTaskAssignmentVersion' => $primary->version, 'supervisorTaskAssignmentStatus' => $primary->status,
            'supervisorTaskAssignmentLeases' => (int) $primary->hasActiveAssignment(), 'supervisorTaskAssignmentMovements' => 0,
        ] + ($this->reassignment ? ['supervisorTaskPreviousOperatorId' => (string) $previousOperator->id] : []);
    }

    /** @param array<string, OperationalTask> $tasks */
    private function snapshot(array $tasks): array
    {
        $clientIds = array_map(fn (OperationalTask $task): int => (int) $task->client_id, $tasks);
        $taskIds = array_map(fn (OperationalTask $task): int => $task->id, $tasks);
        $rows = ['clients' => DB::table('clients')->whereIn('id', $clientIds)->orderBy('clients.id')->get()];
        foreach (['warehouses', 'operational_task_scopes', 'goods_receipts', 'inbound_notices', 'stock_reservations'] as $table) {
            $rows[$table] = DB::table($table)->whereIn('client_id', $clientIds)->orderBy($table.'.id')->get();
        }
        $rows += [
            'goods_receipt_lines' => DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', $rows['goods_receipts']->pluck('id'))
                ->orderBy('goods_receipt_lines.id')->get(),
            'inbound_notice_lines' => DB::table('inbound_notice_lines')->whereIn('inbound_notice_id', $rows['inbound_notices']->pluck('id'))
                ->orderBy('inbound_notice_lines.id')->get(),
            'pasos' => DB::table('operational_task_steps')->whereIn('operational_task_id', $taskIds)->orderBy('operational_task_steps.id')->get(),
            'eventos_previos' => DB::table('operational_task_events')->whereIn('operational_task_id', $taskIds)
                ->where('action', '<>', $this->action)->orderBy('operational_task_events.id')->get(),
            'auditoria_previa' => DB::table('audit_logs')->whereIn('client_id', $clientIds)
                ->where('event', '<>', $this->auditEvent)->orderBy('audit_logs.id')->get(),
            'recibos_mobile' => DB::table('mobile_operation_receipts')->whereIn('client_id', $clientIds)
                ->orderBy('mobile_operation_receipts.operation_key')->get(),
        ];
        foreach ($tasks as $side => $task) {
            $data = $task->getRawOriginal();
            if ($side === 'primary') {
                unset($data['assignee_id'], $data['version'], $data['updated_at']);
                if ($this->reassignment) {
                    unset($data['assignment_id'], $data['assignment_session_hash'], $data['assignment_expires_at']);
                }
            }
            $rows[$side.'.tarea'] = $data;
        }

        return array_map(fn (mixed $value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)), $rows);
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $primary = $this->primary->close();
            $outside = $this->outside->close();

            return [
                'supervisorTaskAssignmentScopesRetired' => $primary['guidedReceiptScopesRetired'] + $outside['guidedReceiptScopesRetired'],
                'supervisorTaskAssignmentClientsArchived' => (int) $primary['guidedReceiptClientArchived'] + (int) $outside['guidedReceiptClientArchived'],
            ];
        }, 3);
    }
}
