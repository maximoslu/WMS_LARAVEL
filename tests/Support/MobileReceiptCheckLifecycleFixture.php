<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Services\Mobile\MobileReceiptCheckIncidentResolution;
use App\Services\Mobile\MobileReceiptTaskCreation;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class MobileReceiptCheckLifecycleFixture
{
    private const INCIDENT_REASON = 'Falta el albarán para cotejar la entrada.';

    private const RESOLUTION_REASON = 'Administración cotejó el albarán original de la entrada sintética.';

    private const ACTIONS = ['create', 'acquire', 'start', 'incident', 'resolve', 'resume', 'confirm_step', 'close'];

    private readonly MobileReceiptTaskCreationFixture $origins;

    public function __construct(private readonly string $cohort)
    {
        $this->origins = new MobileReceiptTaskCreationFixture($cohort);
    }

    public function seed(): array
    {
        $storedPath = null;
        try {
            return DB::transaction(function () use (&$storedPath): array {
                $manifest = $this->origins->seed();
                $admin = $this->actor('administracion', Role::ADMINISTRACION, lock: true);
                $operator = $this->actor('almacen', Role::ALMACEN);
                $primary = $this->receipt('A1');
                $outside = $this->receipt('B1');
                $webControl = $this->create($admin, (int) $manifest['clientId'], (int) $manifest['warehouseId'], $this->receipt('A2'));
                app(TaskCommands::class)->acquire($operator, $webControl->id, [
                    'operation_key' => (string) Str::uuid(), 'version' => 1,
                ], hash('sha256', (string) Str::uuid()));

                $outsideScope = OperationalTaskScope::query()->where('user_id', $admin->id)->where('client_id', $outside->client_id)
                    ->where('warehouse_id', $manifest['otherWarehouseId'])->lockForUpdate()->sole();
                $outsideScope->update(['enabled' => true]);
                try {
                    $otherControl = $this->create($admin, $outside->client_id, (int) $manifest['otherWarehouseId'], $outside);
                } finally {
                    $outsideScope->update(['enabled' => false]);
                }

                $document = $this->storePdf();
                $storedPath = $document['document_path'];
                $primary->forceFill($document)->save();
                $baseline = $this->snapshot($primary, $outside);
                $this->audit($baseline, false);

                return array_replace($manifest, [
                    'receiptReference' => $manifest['reference'], 'webTaskId' => (string) $webControl->id, 'webReference' => 'Tarea #'.$webControl->id,
                    'otherTaskId' => (string) $otherControl->id, 'operatorLogin' => $operator->email, 'adminLogin' => $admin->email,
                    'fileBytes' => MobileReturnEvidenceFixture::SIZE, 'fileSha256' => MobileReturnEvidenceFixture::SHA256,
                    'incidentReason' => self::INCIDENT_REASON, 'resolutionReason' => self::RESOLUTION_REASON, 'baseline' => $baseline,
                ]);
            });
        } catch (Throwable $failure) {
            if (is_string($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $failure;
        }
    }

    public function audit(array $expected, bool $consumerStarted): array
    {
        $receipt = $this->receipt('A1');
        $outside = $this->receipt('B1');
        $tasks = $this->primaryTasks($receipt)->get();
        $downloads = $this->audits($receipt, $outside)->where('event', 'goods_receipt_document_downloaded')->orderBy('id')->get();
        $count = (int) $consumerStarted;
        $snapshot = $this->snapshot($receipt, $outside);
        $bytes = app(GoodsReceiptDocumentStorage::class)->readPrivatePdf($receipt);
        $checks = [
            'base.campos' => count($expected) === count($snapshot),
            'tarea.alta_unica' => $tasks->count() === $count,
            'documento.descarga_unica' => $downloads->count() === $count,
            'documento.integridad_privada' => $bytes !== null && strlen($bytes) === MobileReturnEvidenceFixture::SIZE
                && hash('sha256', $bytes) === MobileReturnEvidenceFixture::SHA256,
        ];
        foreach ($snapshot as $label => $hash) {
            $checks[$label] = is_string($expected[$label] ?? null) && hash_equals($expected[$label], $hash);
        }
        foreach (['inventario.partidas', 'inventario.movimientos', 'inventario.reservas', 'movil.recibos_adicionales'] as $label) {
            $checks[$label.'.vacio'] = $snapshot[$label] === hash('sha256', '[]');
        }

        $task = $tasks->first();
        if ($consumerStarted && $task !== null) {
            $checks += $this->checkLifecycle($task, $receipt, $outside, $downloads->first());
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileReceiptTaskCreationAuditException($failed);
        }

        return [
            'receiptCheckLifecycleTasks' => $tasks->count(), 'receiptCheckLifecycleEvents' => $task?->events()->count() ?? 0,
            'receiptCheckLifecycleDownloads' => $downloads->count(), 'receiptCheckLifecycleStatus' => $task?->status,
            'receiptCheckLifecycleVersion' => $task?->version, 'receiptCheckLifecycleStep' => $task?->steps()->sole()->status,
            'receiptCheckLifecycleMovements' => 0,
        ];
    }

    public function close(): array
    {
        return $this->origins->close();
    }

    private function checkLifecycle(OperationalTask $task, GoodsReceipt $receipt, GoodsReceipt $outside, ?AuditLog $download): array
    {
        $events = $task->events()->orderBy('id')->get();
        $steps = $task->steps()->get();
        if ($events->pluck('action')->all() !== self::ACTIONS || $steps->count() !== 1) {
            return ['tarea.eventos_y_paso' => false];
        }
        [$create, $take, $start, $incident, $resolve, $resume, $confirm, $close] = $events;
        $step = $steps->sole();
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $operator = $this->actor('almacen', Role::ALMACEN);
        $ledger = $this->audits($receipt, $outside)->where('module', 'operational_tasks')->where('auditable_type', $task->getMorphClass())
            ->where('auditable_id', $task->id)->orderBy('id')->get();
        $status = [null, 'pending', 'pending', 'in_progress', 'incident', 'paused', 'in_progress', 'in_progress', 'closed'];
        $confirmation = $confirm->result['confirmation'] ?? [];

        return [
            'tarea.alta_mobile' => $task->creation_key === $create->operation_key && (int) $task->created_by === $admin->id
                && $task->priority === OperationalTask::PRIORITIES['urgent'] && ($create->result['creation_source'] ?? null) === 'mobile'
                && ($create->result['next_step_id'] ?? null) === $step->id && (int) $task->warehouse_id === (int) $receipt->inboundNotice->warehouse_id,
            'tarea.v8_y_una_toma' => $task->status === OperationalTask::CLOSED && $task->version === 8 && (int) $task->assignee_id === $operator->id
                && (int) $task->closed_by === $operator->id && $task->started_at !== null && $task->closed_at !== null && $take->previous_assignee_id === null
                && $task->assignment_id === null && $task->assignment_session_hash === null && $task->assignment_expires_at === null
                && $events->slice(1)->every(fn ($event) => (int) $event->new_assignee_id === $operator->id),
            'eventos.versiones_y_transiciones' => $events->pluck('result.version')->all() === range(1, 8)
                && $events->pluck('previous_status')->all() === array_slice($status, 0, 8)
                && $events->pluck('new_status')->all() === array_slice($status, 1),
            'eventos.actores' => $events->every(fn ($event, int $index) => (int) $event->actor_id === (in_array($index, [0, 4], true) ? $admin->id : $operator->id)),
            'incidencia.y_resolucion' => $incident->reason === self::INCIDENT_REASON && $resolve->reason === self::RESOLUTION_REASON
                && ($incident->result['documentary_incident']['start_key'] ?? null) === $start->operation_key
                && app(MobileReceiptCheckIncidentResolution::class)->recognizes($task, $step, $resolve),
            'reanudacion.enlazada' => ($resume->result['documentary_resume']['resolution_key'] ?? null) === $resolve->operation_key
                && ($resume->result['documentary_resume']['previous_version'] ?? null) === 5
                && ($resume->result['next_step_id'] ?? null) === $step->id && $resume->operational_task_step_id === null,
            'paso.confirmado_sin_evidencia' => $step->required && $step->kind === 'check' && $step->status === 'confirmed' && $step->source_ref === null
                && $step->started_at !== null && $step->confirmed_at !== null && (int) $step->confirmed_by === $operator->id
                && $step->evidence_id === null && $step->evidence_type === null && $step->evidence === null
                && (int) $confirm->operational_task_step_id === $step->id && ($confirmation['mode'] ?? null) === 'receipt_documentary'
                && ($confirmation['closure_key'] ?? null) === $close->operation_key && ($close->result['status'] ?? null) === OperationalTask::CLOSED,
            'auditoria.ocho_eventos' => $ledger->count() === 8 && $events->every(fn ($event, int $index) => $this->matchesAudit($ledger[$index], $event, $task)),
            'documento.descarga_entre_reanudacion_y_cierre' => $download !== null && $ledger->count() === 8 && $download->id > $ledger[5]->id
                && $download->id < $ledger[6]->id && $download->source === 'mobile_lab' && $download->module === 'goods_receipts'
                && (int) $download->user_id === $operator->id && (int) $download->client_id === $receipt->client_id
                && $download->auditable_type === $receipt->getMorphClass() && (int) $download->auditable_id === $receipt->id
                && $download->subject_type === $task->getMorphClass() && (int) $download->subject_id === $task->id
                && $download->metadata === ['warehouse_id' => $task->warehouse_id] && Str::isUuid($download->correlation_id),
        ];
    }

    private function matchesAudit(AuditLog $entry, OperationalTaskEvent $event, OperationalTask $task): bool
    {
        $mobile = $event->action !== 'acquire';

        return $entry->event === 'operational_task_'.$event->action && $entry->correlation_id === $event->operation_key
            && (int) $entry->user_id === (int) $event->actor_id && (int) $entry->client_id === $task->client_id
            && (int) ($entry->metadata['task_event_id'] ?? 0) === $event->id
            && ($entry->new_values['version'] ?? null) === $event->result['version']
            && ($entry->source === ($mobile ? 'mobile' : 'web'))
            && (! $mobile || (int) ($entry->metadata['warehouse_id'] ?? 0) === $task->warehouse_id);
    }

    private function primaryTasks(GoodsReceipt $receipt): Builder
    {
        return OperationalTask::query()->where('source_type', 'receipt')->where('source_id', $receipt->id)
            ->where('client_id', $receipt->client_id)->where('kind', MobileReceiptTaskCreation::KIND)->where('occurrence', MobileReceiptTaskCreation::OCCURRENCE);
    }

    private function create(User $admin, int $clientId, int $warehouseId, GoodsReceipt $receipt): OperationalTask
    {
        $result = app(MobileReceiptTaskCreation::class)->create($admin, $clientId, $warehouseId, $receipt->id, 'urgent', (string) Str::uuid());

        return OperationalTask::query()->findOrFail($result['taskId']);
    }

    private function storePdf(): array
    {
        $temporary = tmpfile();
        if ($temporary === false) {
            throw new RuntimeException('Falta el temporal del PDF sintético.');
        }
        try {
            if (fwrite($temporary, MobileReturnEvidenceFixture::bytes()) !== MobileReturnEvidenceFixture::SIZE) {
                throw new RuntimeException('No se completó el PDF sintético.');
            }
            fflush($temporary);
            $file = new UploadedFile(stream_get_meta_data($temporary)['uri'], 'albaran-sintetico-original.pdf', 'application/pdf', test: true);

            return app(GoodsReceiptDocumentStorage::class)->store($file);
        } finally {
            fclose($temporary);
        }
    }

    private function snapshot(GoodsReceipt $receipt, GoodsReceipt $outside): array
    {
        $clients = [$receipt->client_id, $outside->client_id];
        $primary = $this->primaryTasks($receipt)->select('id');
        $control = OperationalTask::query()->whereIn('client_id', $clients)->whereNotIn('id', $primary);
        $state = [
            'tareas.control' => (clone $control)->orderBy('id')->get(),
            'pasos.control' => DB::table('operational_task_steps')->whereIn('operational_task_id', (clone $control)->select('id'))->orderBy('id')->get(),
            'eventos.control' => DB::table('operational_task_events')->whereIn('operational_task_id', (clone $control)->select('id'))->orderBy('id')->get(),
            'auditoria.control' => $this->audits($receipt, $outside)->whereNot('event', 'goods_receipt_document_downloaded')
                ->where(fn ($audits) => $audits->whereNot('module', 'operational_tasks')->orWhereNotIn('auditable_id', $primary))->orderBy('id')->get(),
            'avisos.internos' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id',
                User::query()->select('id')->whereIn('email', ['almacen@mobile-lab.test', 'administracion@mobile-lab.test']))->orderBy('id')->get(),
        ];

        return $this->origins->originSnapshot() + array_map(static fn ($value): string => hash('sha256', $value->toJson(JSON_THROW_ON_ERROR)), $state);
    }

    private function audits(GoodsReceipt $receipt, GoodsReceipt $outside): Builder
    {
        return AuditLog::query()->whereIn('client_id', [$receipt->client_id, $outside->client_id]);
    }

    private function receipt(string $suffix): GoodsReceipt
    {
        return GoodsReceipt::query()->where('receipt_number', 'MOB-'.$this->cohort.'-DOC-'.$suffix)->sole();
    }

    private function actor(string $name, string $role, bool $lock = false): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', $role))
            ->when($lock, fn ($query) => $query->lockForUpdate())->sole();
    }
}
