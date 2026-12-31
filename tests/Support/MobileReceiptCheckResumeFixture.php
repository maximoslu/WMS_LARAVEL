<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileReceiptCheckIncidentResolution;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileReceiptCheckResumeFixture
{
    private readonly MobileReceiptCheckIncidentResolutionFixture $resolution;

    private readonly MobileReceiptTaskCreationFixture $origins;

    public function __construct(private readonly string $cohort)
    {
        $this->resolution = new MobileReceiptCheckIncidentResolutionFixture($cohort);
        $this->origins = new MobileReceiptTaskCreationFixture($cohort);
    }

    public function seed(#[\SensitiveParameter] string $operatorPassword): array
    {
        return DB::transaction(function () use ($operatorPassword): array {
            $manifest = $this->resolution->seed($operatorPassword);
            $task = $this->task('A1');
            $admin = User::query()->where('email', $manifest['adminLogin'])->where('active', true)
                ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->lockForUpdate()->sole();
            $resolution = app(MobileReceiptCheckIncidentResolution::class);
            $context = $resolution->context($admin, $task->id);
            $resolution->resolve($admin, $task->id, [
                'version' => $context['version'], 'precondition' => $context['precondition'], 'reason' => $manifest['reason'],
            ], (string) Str::uuid());
            $this->resolution->audit($manifest['baseline'], true);

            // Advance only this newly prepared synthetic lease to an expired state to let Firefox acquire it.
            $expired = DB::table('operational_tasks')->where('id', $task->id)->where('version', 5)
                ->where('assignment_id', $task->assignment_id)->where('status', OperationalTask::PAUSED)
                ->where('assignment_expires_at', '>', now())->update(['assignment_expires_at' => now()->subSecond()]);
            if ($expired !== 1) {
                throw new RuntimeException('La toma sintética resuelta no pudo prepararse como vencida.');
            }
            $snapshot = $this->snapshot($task->refresh(), $this->task('B1'));
            $this->audit($snapshot, false);

            unset($manifest['reason'], $manifest['leaseExpiresAt']);

            return array_replace($manifest, ['baseline' => $snapshot]);
        }, 3);
    }

    public function audit(array $expected, bool $consumerStarted): array
    {
        $task = $this->task('A1');
        $outside = $this->task('B1');
        $step = $task->steps()->sole();
        $events = $task->events()->orderBy('id')->get();
        $actions = ['create', 'acquire', 'start', 'incident', 'resolve'];
        if ($consumerStarted) {
            array_push($actions, 'acquire', 'resume');
        }
        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)->sole();
        $resolution = $events->get(4);
        $afterTake = $events->get(5);
        $resume = $events->get(6);
        $snapshot = $this->snapshot($task, $outside);
        $resumeAudits = AuditLog::query()->where('event', 'operational_task_resume')->whereIn('client_id', [$task->client_id, $outside->client_id])
            ->where('auditable_type', $task->getMorphClass())->get();
        $checks = [
            'base.campos' => count($expected) === count($snapshot),
            'eventos.orden' => $events->pluck('action')->all() === $actions,
            'eventos.versiones' => $events->pluck('result.version')->all() === range(1, count($actions)),
            'resolucion.prevista' => $resolution !== null && app(MobileReceiptCheckIncidentResolution::class)->recognizes($task, $step, $resolution),
            'estado.y.version' => $task->status === ($consumerStarted ? OperationalTask::IN_PROGRESS : OperationalTask::PAUSED)
                && $task->version === ($consumerStarted ? 7 : 5) && $task->closed_at === null,
            'paso.pendiente' => $step->status === OperationalTask::PENDING && $step->started_at === null && $step->confirmed_at === null
                && $step->evidence_id === null && $step->evidence_type === null && $step->evidence === null,
            'toma.actor' => (int) $task->assignee_id === $operator->id && filled($task->assignment_session_hash),
            'auditoria.reanudacion_unica' => $resumeAudits->count() === (int) $consumerStarted,
        ];
        foreach ($snapshot as $label => $hash) {
            $checks[$label] = is_string($expected[$label] ?? null) && hash_equals($expected[$label], $hash);
        }

        if ($consumerStarted) {
            $audit = $resumeAudits->first();
            $checks['toma.nueva_y_vigente'] = $afterTake !== null && $task->assignment_id === $afterTake->operation_key
                && $task->assignment_id !== $events->get(1)?->operation_key && (int) $afterTake->actor_id === $operator->id
                && (int) $afterTake->previous_assignee_id === $operator->id && (int) $afterTake->new_assignee_id === $operator->id
                && $afterTake->previous_status === OperationalTask::PAUSED && $afterTake->new_status === OperationalTask::PAUSED
                && $task->assignment_expires_at !== null && $resume !== null && $task->assignment_expires_at > $resume->created_at;
            $checks['reanudacion.acuse'] = $resume !== null && $resolution !== null && (int) $resume->actor_id === $operator->id
                && $resume->previous_status === OperationalTask::PAUSED && $resume->new_status === OperationalTask::IN_PROGRESS
                && $resume->previous_assignee_id === $resume->new_assignee_id && $resume->operational_task_step_id === null
                && $resume->reason === null && $resume->correlation_id === $resume->operation_key
                && ($resume->result['documentary_resume']['resolution_key'] ?? null) === $resolution->operation_key
                && ($resume->result['documentary_resume']['step_id'] ?? null) === $step->id;
            $checks['reanudacion.auditoria'] = $resume !== null && $audit !== null && $audit->source === 'mobile'
                && (int) $audit->user_id === $operator->id && (int) $audit->client_id === $task->client_id
                && (int) $audit->auditable_id === $task->id && $audit->correlation_id === $resume->operation_key
                && (int) ($audit->metadata['task_event_id'] ?? 0) === $resume->id && (int) ($audit->metadata['warehouse_id'] ?? 0) === $task->warehouse_id
                && ($audit->old_values['version'] ?? null) === 6 && ($audit->new_values['version'] ?? null) === 7;
        } else {
            $checks['toma.original_vencida'] = $task->assignment_id === $events->get(1)?->operation_key
                && $task->assignment_expires_at !== null && ! $task->hasActiveAssignment();
        }

        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileReceiptTaskCreationAuditException($failed);
        }

        return [
            'receiptCheckResumeOperations' => $resumeAudits->count(), 'receiptCheckResumeEvents' => $events->count() - 5,
            'receiptCheckResumeStatus' => $task->status, 'receiptCheckResumeVersion' => $task->version,
            'receiptCheckResumeStep' => $step->status, 'receiptCheckResumeMovements' => 0,
        ];
    }

    public function close(): array
    {
        return $this->resolution->close();
    }

    private function task(string $suffix): OperationalTask
    {
        $receipt = GoodsReceipt::query()->where('receipt_number', 'MOB-'.$this->cohort.'-DOC-'.$suffix)->sole();

        return OperationalTask::query()->where('client_id', $receipt->client_id)->where('source_type', 'receipt')
            ->where('source_id', $receipt->id)->where('occurrence', 'comprobacion')->sole();
    }

    private function snapshot(OperationalTask $task, OperationalTask $outside): array
    {
        $clients = [$task->client_id, $outside->client_id];
        $audits = AuditLog::query()->where('module', 'operational_tasks')->where('auditable_type', $task->getMorphClass());
        $snapshot = [
            'tarea.identidad' => $task->only(['id', 'client_id', 'warehouse_id', 'source_type', 'source_id', 'kind', 'occurrence', 'created_by', 'creation_key', 'priority', 'started_at']),
            'paso.atributos' => $task->steps()->sole()->getAttributes(),
            'eventos.previos' => DB::table('operational_task_events')->where('operational_task_id', $task->id)->orderBy('id')->limit(5)->get(),
            'auditoria.previa' => (clone $audits)->where('auditable_id', $task->id)->orderBy('id')->limit(5)->get(),
            'tareas.control' => OperationalTask::query()->whereIn('client_id', $clients)->whereKeyNot($task->id)->with(['steps', 'events'])->orderBy('id')->get(),
            'auditoria.control' => (clone $audits)->whereIn('client_id', $clients)->where('auditable_id', '<>', $task->id)->orderBy('id')->get(),
            'avisos.internos' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id',
                User::query()->select('id')->where(fn ($users) => $users->whereIn('email', ['almacen@mobile-lab.test', 'administracion@mobile-lab.test'])
                    ->orWhere('email', 'control-documental-'.strtolower($this->cohort).'@mobile-lab.test')))->orderBy('id')->get(),
        ];

        return $this->origins->originSnapshot()
            + array_map(static fn ($value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)), $snapshot);
    }
}
