<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileReceiptCheckCompletionFixture
{
    private const INSTRUCTION = 'Coteja la documentación de la entrada.';

    private const RELEASE_REASON = 'Dejo disponible la comprobacion documental para el siguiente operario autorizado.';

    private const INCIDENT_REASON = 'Falta el albarán para cotejar la entrada.';

    private readonly MobileReceiptTaskCreationFixture $origins;

    public function __construct(
        private readonly string $cohort,
        private readonly bool $release = false,
        private readonly bool $document = false,
        private readonly bool $incident = false,
    ) {
        if ((int) $release + (int) $document + (int) $incident > 1) {
            throw new RuntimeException('Cada cohorte admite un único recorrido documental.');
        }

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
            $this->takeInPreparation($commands, $operator, $web);
            $outsideScope = DB::table('operational_task_scopes')->where('client_id', $manifest['otherClientId'])
                ->where('warehouse_id', $manifest['otherWarehouseId'])->where('user_id', $admin->id);
            $outsideScope->update(['enabled' => true]);
            try {
                $outside = $this->create($commands, $admin, $manifest['otherClientId'], $manifest['otherWarehouseId'], $manifest['otherReceiptId']);
            } finally {
                $outsideScope->update(['enabled' => false]);
            }
            $handoff = [];
            if ($this->release) {
                $nextOperator = $this->actor('almacen2', Role::ALMACEN);
                foreach ([$primary, $outside] as $task) {
                    OperationalTaskScope::query()->create([
                        'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id,
                        'user_id' => $nextOperator->id, 'enabled' => true,
                    ]);
                }
                $this->takeInPreparation($commands, $nextOperator, $outside);
                $handoff = ['nextOperatorLogin' => $nextOperator->email, 'reason' => self::RELEASE_REASON];
            }
            if ($this->document) {
                $this->attachDocument($primary);
                $handoff = ['fileBytes' => MobileReturnEvidenceFixture::SIZE, 'fileSha256' => MobileReturnEvidenceFixture::SHA256];
            }
            if ($this->incident) {
                $handoff['reason'] = self::INCIDENT_REASON;
            }
            $baseline = $this->origins->originSnapshot() + $this->taskSnapshot($primary, [$web->id, $outside->id]);
            $this->audit($baseline, false);

            return [
                'taskId' => (string) $primary->id, 'reference' => 'Tarea #'.$primary->id, 'stepId' => (string) $primary->steps()->sole()->id,
                'clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId'],
                'receiptId' => $manifest['receiptId'], 'receiptReference' => $manifest['reference'],
                'webTaskId' => (string) $web->id, 'webReference' => 'Tarea #'.$web->id,
                'otherTaskId' => (string) $outside->id, 'otherClientId' => $manifest['otherClientId'], 'otherWarehouseId' => $manifest['otherWarehouseId'],
                'operatorLogin' => $operator->email, 'adminLogin' => $admin->email, 'baseline' => $baseline,
            ] + $handoff;
        }, 3);
    }

    private function attachDocument(OperationalTask $task): void
    {
        $temporary = tmpfile();
        if ($temporary === false) {
            throw new RuntimeException('No se pudo preparar el PDF sintético.');
        }
        try {
            if (fwrite($temporary, MobileReturnEvidenceFixture::bytes()) !== MobileReturnEvidenceFixture::SIZE) {
                throw new RuntimeException('No se completó el PDF sintético.');
            }
            fflush($temporary);
            $file = new UploadedFile(stream_get_meta_data($temporary)['uri'], 'albaran-sintetico-original.pdf', 'application/pdf', test: true);
            $storage = app(GoodsReceiptDocumentStorage::class);
            GoodsReceipt::query()->findOrFail($task->source_id)->forceFill($storage->store($file))->save();
        } finally {
            fclose($temporary);
        }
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

    private function takeInPreparation(TaskCommands $commands, User $actor, OperationalTask $task): void
    {
        $commands->acquire($actor, $task->id, ['version' => $task->version, 'operation_key' => (string) Str::uuid()],
            hash('sha256', (string) Str::uuid()));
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
        $actions = match (true) {
            ! $consumerStarted => ['create'],
            $this->incident => ['create', 'acquire', 'start', 'incident'],
            $this->release => ['create', 'acquire', 'release', 'acquire'],
            $this->document => ['create', 'acquire'],
            default => ['create', 'acquire', 'start', 'confirm_step', 'close'],
        };
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'tareas.unicamente_cohorte' => OperationalTask::query()->whereIn('client_id', [$primary->client_id, $outside->client_id])->count() === 3,
            'eventos.orden' => $events->pluck('action')->all() === $actions,
            'auditoria.orden' => $ledger->pluck('event')->all() === array_map(fn (string $action): string => 'operational_task_'.$action, $actions),
            'paso.sin_prueba_fisica' => $step->evidence === null && $step->evidence_type === null && $step->evidence_id === null,
        ];
        if ((! $this->release && ! $this->document && ! $this->incident) || ! $consumerStarted) {
            $checks['tarea.sin_toma'] = $primary->assignment_id === null && $primary->assignment_session_hash === null && $primary->assignment_expires_at === null;
        }
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        if ($this->document) {
            $checks += $this->documentChecks($primary, $outside, $operator, $events, $ledger, $consumerStarted);
        } elseif ($this->incident && $consumerStarted && $checks['eventos.orden'] && $checks['auditoria.orden']) {
            $checks += $this->incidentChecks($primary, $step, $operator, $events, $ledger);
        } elseif ($this->release && $consumerStarted && $checks['eventos.orden'] && $checks['auditoria.orden']) {
            $checks += $this->releaseChecks($primary, $step, $operator, $events, $ledger);
        } elseif ($consumerStarted && $checks['eventos.orden'] && $checks['auditoria.orden']) {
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

        if ($this->incident) {
            return [
                'receiptCheckIncidents' => (int) $consumerStarted, 'receiptCheckIncidentMobileTakes' => (int) $consumerStarted,
                'receiptCheckIncidentEvents' => $events->count() - 1, 'receiptCheckIncidentStatus' => $primary->status,
                'receiptCheckIncidentStepStatus' => $step->status, 'receiptCheckIncidentVersion' => $primary->version,
                'receiptCheckIncidentMovements' => 0,
            ];
        }
        if ($this->release) {
            return [
                'receiptCheckReleases' => $consumerStarted ? 1 : 0, 'receiptCheckReleaseMobileTakes' => $consumerStarted ? 2 : 0,
                'receiptCheckReleaseEvents' => $events->count() - 1, 'receiptCheckReleaseStatus' => $primary->status,
                'receiptCheckReleaseVersion' => $consumerStarted ? $events[2]->result['version'] : null,
                'receiptCheckReleaseCurrentVersion' => $primary->version, 'receiptCheckReleaseMovements' => 0,
            ];
        }

        if ($this->document) {
            return [
                'receiptCheckDocumentDownloads' => $consumerStarted ? 1 : 0,
                'receiptCheckDocumentMobileTakes' => $consumerStarted ? 1 : 0,
                'receiptCheckDocumentStatus' => $primary->status, 'receiptCheckDocumentVersion' => $primary->version,
                'receiptCheckDocumentFileBytes' => MobileReturnEvidenceFixture::SIZE, 'receiptCheckDocumentMovements' => 0,
            ];
        }

        return [
            'receiptCheckCompletions' => $consumerStarted ? 1 : 0, 'receiptCheckMobileTakes' => $consumerStarted ? 1 : 0,
            'receiptCheckCompletionEvents' => $events->count() - 1, 'receiptCheckCompletionStatus' => $primary->status,
            'receiptCheckCompletionStepStatus' => $step->status, 'receiptCheckCompletionMovements' => 0,
        ];
    }

    private function documentChecks(OperationalTask $task, OperationalTask $outside, User $operator, Collection $events, Collection $ledger, bool $consumerStarted): array
    {
        $downloads = AuditLog::query()->whereIn('client_id', [$task->client_id, $outside->client_id])
            ->where('event', 'goods_receipt_document_downloaded')->orderBy('id')->get();
        $checks = [
            'documento.integridad' => $this->documentHash($task) === MobileReturnEvidenceFixture::SHA256,
            'documento.descarga_unica' => $downloads->count() === (int) $consumerStarted,
            'tarea.pendiente_sin_transicion' => $task->status === OperationalTask::PENDING
                && $task->version === ($consumerStarted ? 2 : 1)
                && $task->started_at === null && $task->closed_at === null && $task->closed_by === null,
        ];
        if (! $consumerStarted) {
            return $checks;
        }

        $take = $events->get(1);
        $takeAudit = $ledger->get(1);
        $download = $downloads->first();
        $checks['toma.mobile_intacta'] = $take !== null && $takeAudit !== null && $take->action === 'acquire'
            && (int) $take->actor_id === $operator->id && $take->previous_assignee_id === null
            && (int) $take->new_assignee_id === $operator->id && (int) $task->assignee_id === $operator->id
            && $take->operation_key === $task->assignment_id && $takeAudit->correlation_id === $take->operation_key
            && ($takeAudit->metadata['task_event_id'] ?? null) === $take->id && ($take->result['version'] ?? null) === 2
            && $task->assignment_expires_at !== null && preg_match('/\A[0-9a-f]{64}\z/', (string) $task->assignment_session_hash) === 1;
        $checks['documento.auditoria_canonica'] = $download !== null && $take !== null
            && $download->module === 'goods_receipts' && $download->source === 'mobile_lab'
            && (int) $download->user_id === $operator->id && (int) $download->client_id === $task->client_id
            && $download->auditable_type === (new GoodsReceipt)->getMorphClass() && (int) $download->auditable_id === $task->source_id
            && $download->subject_type === $task->getMorphClass() && (int) $download->subject_id === $task->id
            && $download->metadata === ['warehouse_id' => $task->warehouse_id] && Str::isUuid($download->correlation_id)
            && $download->occurred_at >= $take->created_at && $download->occurred_at < $task->assignment_expires_at;

        return $checks;
    }

    private function documentHash(OperationalTask $task): ?string
    {
        $receipt = GoodsReceipt::query()->findOrFail($task->source_id);
        $bytes = app(GoodsReceiptDocumentStorage::class)->readPrivatePdf($receipt);

        return $bytes === null ? null : hash('sha256', $bytes);
    }

    private function releaseChecks(OperationalTask $task, OperationalTaskStep $step, User $operator, Collection $events, Collection $ledger): array
    {
        [, $take, $release, $retake] = $events;
        $audit = $ledger[2];
        $nextOperator = $this->actor('almacen2', Role::ALMACEN);

        return [
            'liberacion.toma_original' => (int) $take->actor_id === $operator->id && (int) $take->new_assignee_id === $operator->id
                && $take->previous_assignee_id === null && $take->new_status === OperationalTask::PENDING,
            'liberacion.acuse_original' => (int) $release->actor_id === $operator->id && $release->reason === self::RELEASE_REASON
                && (int) $release->previous_assignee_id === $operator->id && $release->new_assignee_id === null
                && $release->previous_status === OperationalTask::PENDING && $release->new_status === OperationalTask::PENDING
                && ($release->result['status'] ?? null) === OperationalTask::PENDING && array_key_exists('assignee_id', $release->result)
                && $release->result['assignee_id'] === null && ($release->result['next_step_id'] ?? null) === $step->id,
            'liberacion.auditoria_mobile' => $audit->source === 'mobile' && (int) $audit->user_id === $operator->id
                && $audit->correlation_id === $release->operation_key && $release->correlation_id === $release->operation_key
                && ($audit->metadata['task_event_id'] ?? null) === $release->id && ($audit->metadata['warehouse_id'] ?? null) === $task->warehouse_id
                && ($audit->old_values['version'] ?? null) === 2 && ($audit->new_values['version'] ?? null) === 3,
            'liberacion.toma_nueva' => (int) $retake->actor_id === $nextOperator->id && (int) $retake->new_assignee_id === $nextOperator->id
                && $retake->previous_assignee_id === null && $retake->new_status === OperationalTask::PENDING
                && (int) $task->assignee_id === $nextOperator->id && $task->assignment_id === $retake->operation_key
                && $task->assignment_session_hash !== null && $task->assignment_expires_at !== null && $retake->operation_key !== $take->operation_key,
            'liberacion.tareas_y_versiones' => $events->pluck('result.version')->all() === [1, 2, 3, 4] && $task->version === 4
                && $task->status === OperationalTask::PENDING && $task->started_at === null && $task->closed_at === null && $task->closed_by === null,
            'liberacion.paso_inmutable' => $step->status === OperationalTask::PENDING && $step->started_at === null && $step->confirmed_at === null && $step->confirmed_by === null,
        ];
    }

    private function incidentChecks(OperationalTask $task, OperationalTaskStep $step, User $operator, Collection $events, Collection $ledger): array
    {
        [, $take, $start, $incident] = $events;
        $proof = $incident->result['documentary_incident'] ?? [];

        return [
            'incidencia.toma_vigente' => $take->previous_assignee_id === null && $take->new_status === OperationalTask::PENDING
                && (int) $task->assignee_id === $operator->id && $task->assignment_id === $take->operation_key
                && $task->assignment_session_hash !== null && $task->assignment_expires_at !== null,
            'incidencia.transiciones' => $events->pluck('result.version')->all() === [1, 2, 3, 4]
                && $start->previous_status === OperationalTask::PENDING && $start->new_status === OperationalTask::IN_PROGRESS
                && $incident->previous_status === OperationalTask::IN_PROGRESS && $incident->new_status === OperationalTask::INCIDENT
                && $task->status === OperationalTask::INCIDENT && $task->version === 4 && $task->started_at !== null
                && $task->closed_by === null && $task->closed_at === null,
            'incidencia.acuse' => $incident->reason === self::INCIDENT_REASON && $incident->operational_task_step_id === null
                && ($proof['previous_status'] ?? null) === OperationalTask::PENDING && ($proof['previous_version'] ?? null) === 2
                && ($proof['start_key'] ?? null) === $start->operation_key && (int) ($proof['step_id'] ?? 0) === $step->id
                && preg_match('/\A[0-9a-f]{64}\z/', (string) ($proof['fingerprint'] ?? '')) === 1,
            'incidencia.actor' => $events->slice(1)->every(fn ($event) => (int) $event->actor_id === $operator->id
                && (int) $event->new_assignee_id === $operator->id && $event->correlation_id === $event->operation_key),
            'incidencia.auditoria_mobile' => $ledger->slice(2)->every(fn (AuditLog $entry, int $index) => $entry->source === 'mobile'
                && (int) $entry->user_id === $operator->id && $entry->correlation_id === $events[$index]->operation_key
                && ($entry->metadata['task_event_id'] ?? null) === $events[$index]->id
                && ($entry->metadata['warehouse_id'] ?? null) === $task->warehouse_id
                && ($entry->old_values['version'] ?? null) === $index && ($entry->new_values['version'] ?? null) === $index + 1),
            'incidencia.paso_intacto' => $step->status === OperationalTask::PENDING && $step->started_at === null
                && $step->confirmed_at === null && $step->confirmed_by === null,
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

        if ($this->document) {
            $unchanged['documento.huella'] = $this->documentHash($primary);
            $unchanged['documento.paso_inmutable'] = $primary->steps()->sole()->getAttributes();
        }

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
