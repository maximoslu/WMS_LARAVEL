<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GuidedPickingRun;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

final class MobilePickingReleaseFixture
{
    public const REASON = 'Liberación sintética antes de comenzar la preparación';

    private readonly MobilePickingLabFixture $primary;

    private readonly MobilePickingLabFixture $control;

    public function __construct(private readonly string $cohort)
    {
        $this->primary = new MobilePickingLabFixture($cohort, execute: true, executionSuffix: 'PICK-REL');
        $this->control = new MobilePickingLabFixture($cohort, execute: true, executionSuffix: 'PICK-REL-B');
    }

    public function queueName(): string
    {
        return 'mobile-picking-release-'.strtolower($this->cohort);
    }

    public function usesDedicatedQueue(): bool
    {
        return config('queue.default') === 'database'
            && config('queue.connections.database.connection') === config('database.default')
            && config('queue.connections.database.table') === 'jobs'
            && config('queue.connections.database.queue') === $this->queueName();
    }

    public function seed(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            $primary = $this->primary->seed();
            $control = $this->control->seed('almacen2');
            $run = $this->primary->run();
            $step = $run->task->steps()->sole();
            $this->check(OperationalTaskScope::query()->where('client_id', $control['pickingClientId'])
                ->where('warehouse_id', $control['pickingWarehouseId'])->where('user_id', $this->actor()->id)
                ->where('enabled', true)->update(['enabled' => false]) === 1, 'control.pareja_ajena');
            $this->check($run->task->version === 2, 'tarea.version_inicial');
            $baseline = $this->baseline();
            $this->audit($baseline, false);

            return [
                'runId' => (string) $run->id, 'taskId' => (string) $run->operational_task_id, 'stepId' => (string) $step->id,
                'reference' => $primary['pickingOrderReference'], 'clientId' => $primary['pickingClientId'],
                'warehouseId' => $primary['pickingWarehouseId'], 'initialVersion' => $run->task->version,
                'reason' => self::REASON, 'actorLogin' => $this->actor()->email, 'controlLogin' => 'almacen2@mobile-lab.test',
                'otherRunId' => $control['pickingId'], 'otherClientId' => $control['pickingClientId'], 'otherWarehouseId' => $control['pickingWarehouseId'],
                'queue' => $this->queueName(), 'baseline' => $baseline,
            ];
        }, 3), [EvaluateStockAlertsJob::class]);
    }

    public function audit(array $baseline, bool $released): array
    {
        $this->check($this->usesDedicatedQueue() && DB::table('jobs')->where('queue', $this->queueName())->doesntExist()
            && DB::table('failed_jobs')->where('queue', $this->queueName())->doesntExist(), 'cola.vacia_y_aislada');
        $this->check($this->baseline() === $baseline, 'huellas.reserva_paso_stock_control');
        $this->primary->audit();
        $this->control->audit();
        $run = $this->primary->run();
        $task = $run->task;
        $step = $task->steps()->sole();
        $actor = $this->actor();
        $events = $task->events()->orderBy('id')->get();
        $expected = $released ? ['create', 'assign', 'acquire', 'release'] : ['create', 'assign'];
        $this->check($events->pluck('action')->all() === $expected, 'eventos.orden');
        $this->check($task->status === OperationalTask::PENDING && $task->started_at === null && $step->status === OperationalTask::PENDING
            && $step->started_at === null && $step->confirmed_at === null && $task->assignment_id === null
            && $task->assignment_session_hash === null && $task->assignment_expires_at === null
            && $task->version === ($released ? 4 : 2), 'tarea.pendiente_sin_lease');
        $this->check($released ? $task->assignee_id === null : (int) $task->assignee_id === $actor->id, 'tarea.responsable');
        if ($released) {
            $acquire = $events[2];
            $release = $events[3];
            $audit = AuditLog::query()->where('auditable_type', $task->getMorphClass())->where('auditable_id', $task->id)
                ->where('module', 'operational_tasks')->where('event', 'operational_task_release')->sole();
            $this->check((int) $acquire->actor_id === $actor->id && ($acquire->result['version'] ?? null) === 3
                && (int) $release->actor_id === $actor->id && (int) $release->previous_assignee_id === $actor->id
                && $release->new_assignee_id === null && $release->operational_task_step_id === null
                && $release->previous_status === OperationalTask::PENDING && $release->new_status === OperationalTask::PENDING
                && (int) ($release->result['next_step_id'] ?? 0) === $step->id && ($release->result['version'] ?? null) === 4
                && $release->reason === self::REASON && Str::isUuid($release->operation_key)
                && $release->operation_key === $release->correlation_id, 'recibo.liberacion_original');
            $this->check((int) $audit->user_id === $actor->id && $audit->source === 'mobile' && (int) $audit->client_id === $task->client_id
                && $audit->correlation_id === $release->correlation_id && (int) ($audit->metadata['warehouse_id'] ?? 0) === $task->warehouse_id
                && (int) ($audit->metadata['task_event_id'] ?? 0) === $release->id, 'recibo.auditoria');
        }

        return [
            'pickingReleaseReceipts' => (int) $released, 'pickingReleaseTakes' => (int) $released,
            'pickingReleaseTaskVersion' => $task->version, 'pickingReleaseReservedUnits' => 9,
            'pickingReleasePhysicalSteps' => 0, 'pickingReleaseNewMovements' => 0, 'pickingReleasePacking' => 0, 'pickingReleaseDispatches' => 0,
        ];
    }

    private function baseline(): array
    {
        $own = $this->primary->run();
        $control = $this->control->run();
        $clients = [$own->task->client_id, $control->task->client_id];
        foreach ([$own, $control] as $run) {
            $this->check($run->order->goodsDispatches()->doesntExist()
                && DB::table('packing_jobs')->where('merchandise_request_id', $run->merchandise_request_id)->doesntExist()
                && DB::table('picking_wave_orders')->where('guided_picking_id', $run->id)->doesntExist()
                && DB::table('guided_picking_shortages')->where('guided_picking_line_id', $run->lines()->sole()->id)->doesntExist(),
                'sin_salida_packing_oleada_faltante');
        }
        $task = $own->task->getRawOriginal();
        foreach (['assignee_id', 'assignment_id', 'assignment_session_hash', 'assignment_expires_at', 'version', 'updated_at'] as $field) {
            unset($task[$field]);
        }

        return [
            'inventory' => $this->primary->cohortInventorySnapshot(), 'otherInventory' => $this->control->cohortInventorySnapshot(),
            'scope' => $this->digest(DB::table('operational_task_scopes')->whereIn('client_id', $clients)->orderBy('id')->get()),
            'task' => $this->digest($task),
            'controlTask' => $this->digest([$control->task->getRawOriginal(), $control->task->events()->orderBy('id')->get()]),
            'physical' => $this->digest([$this->physical($own), $this->physical($control)]),
            'otherJobs' => $this->digest(DB::table('jobs')->where('queue', '<>', $this->queueName())->orderBy('id')->get()),
        ];
    }

    private function physical(GuidedPickingRun $run): array
    {
        return [$run->getRawOriginal(), $run->task->steps()->get(), $run->lines()->get()];
    }

    private function digest(mixed $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $own = $this->primary->run()->task;
            $control = $this->control->run()->task;
            $clients = [$own->client_id, $control->client_id];
            $warehouses = [$own->warehouse_id, $control->warehouse_id];
            $retired = OperationalTaskScope::query()->whereIn('client_id', $clients)->whereIn('warehouse_id', $warehouses)
                ->where('enabled', true)->update(['enabled' => false]);
            $archived = Client::query()->whereIn('id', $clients)->where('active', true)->update(['active' => false]);
            $deactivated = Warehouse::query()->whereIn('id', $warehouses)->whereIn('client_id', $clients)->where('active', true)
                ->update(['active' => false]);

            return ['pickingReleaseScopesRetired' => $retired, 'pickingReleaseClientsArchived' => $archived,
                'pickingReleaseWarehousesRetired' => $deactivated];
        }, 3);
    }

    private function actor(): User
    {
        return User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', Role::ALMACEN))->sole();
    }

    private function check(bool $valid, string $test): void
    {
        if (! $valid) {
            throw new RuntimeException('Controles de liberación de picking: '.$test);
        }
    }
}
