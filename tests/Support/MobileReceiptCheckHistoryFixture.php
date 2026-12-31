<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileReceiptCheckCompletion;
use App\Services\Mobile\MobileReceiptCheckIncidentResolution;
use App\Services\Mobile\MobileReceiptCheckResume;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobileReceiptCheckHistoryFixture
{
    private const EVENTS = ['create', 'acquire', 'start', 'incident', 'resolve', 'resume', 'confirm_step', 'close'];

    private readonly MobileReceiptCheckIncidentResolutionFixture $resolution;

    private readonly MobileReceiptTaskCreationFixture $origins;

    public function __construct(private readonly string $cohort)
    {
        $this->resolution = new MobileReceiptCheckIncidentResolutionFixture($cohort);
        $this->origins = new MobileReceiptTaskCreationFixture($cohort);
    }

    public function queueName(): string
    {
        return 'mobile-receipt-check-history-'.strtolower($this->cohort);
    }

    public function seed(#[\SensitiveParameter] string $operatorPassword): array
    {
        return DB::transaction(function () use ($operatorPassword): array {
            $manifest = $this->resolution->seed($operatorPassword);
            $task = OperationalTask::query()->lockForUpdate()->findOrFail($manifest['taskId']);
            $admin = $this->actor($manifest['adminLogin'], Role::ADMINISTRACION, lock: true);
            $operator = $this->actor($manifest['operatorLogin'], Role::ALMACEN, lock: true);
            $other = $this->actor('almacen2@mobile-lab.test', Role::ALMACEN, lock: true);
            $family = $task->assignment_session_hash;
            abort_unless(is_string($family) && $task->hasActiveAssignment(), 409);

            $resolutions = app(MobileReceiptCheckIncidentResolution::class);
            $context = $resolutions->context($admin, $task->id);
            $resolutions->resolve($admin, $task->id, [
                'version' => $context['version'], 'precondition' => $context['precondition'], 'reason' => $manifest['reason'],
            ], (string) Str::uuid());
            $this->resolution->audit($manifest['baseline'], true);

            $fields = array_flip(['assignmentId', 'version', 'stepId', 'precondition']);
            $resumption = app(MobileReceiptCheckResume::class);
            $resumeContext = $resumption->context($operator, $task->id, $family);
            $resumption->resume($operator, $task->id, $family, array_intersect_key($resumeContext, $fields), (string) Str::uuid());

            $completion = app(MobileReceiptCheckCompletion::class);
            $closeContext = $completion->context($operator, $task->id, $family);
            $completion->complete($operator, $task->id, $family, array_intersect_key($closeContext, $fields), (string) Str::uuid());

            OperationalTaskScope::query()->create([
                'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id, 'user_id' => $other->id, 'enabled' => true,
            ]);

            $baseline = $this->snapshot($operator);
            $this->audit($baseline);

            return array_intersect_key($manifest, array_flip([
                'taskId', 'reference', 'clientId', 'warehouseId', 'otherTaskId', 'operatorLogin', 'adminLogin',
            ])) + [
                'otherOperatorLogin' => $other->email, 'queue' => $this->queueName(), 'baseline' => $baseline,
            ];
        }, 3);
    }

    public function audit(array $expected): array
    {
        $task = $this->task();
        $operator = $this->actor('almacen@mobile-lab.test', Role::ALMACEN);
        $snapshot = $this->snapshot($operator);
        $events = $task->events()->orderBy('id')->get();
        $step = $task->steps()->sole();
        $checks = [
            'base.campos' => count($expected) === count($snapshot),
            'historial.eventos_canonicos' => $events->pluck('action')->all() === self::EVENTS
                && $events->pluck('result.version')->all() === range(1, count(self::EVENTS)),
            'tarea.cerrada_y_responsable' => $task->status === OperationalTask::CLOSED && $task->version === 8
                && (int) $task->assignee_id === $operator->id && (int) $task->closed_by === $operator->id
                && $task->assignment_id === null && $task->assignment_expires_at === null && $task->assignment_session_hash === null
                && $step->status === 'confirmed' && (int) $step->confirmed_by === $operator->id,
        ];
        foreach ($snapshot as $label => $hash) {
            $checks[$label] = is_string($expected[$label] ?? null) && hash_equals($expected[$label], $hash);
        }
        foreach (['inventario.partidas', 'inventario.movimientos', 'inventario.reservas', 'avisos', 'cola'] as $label) {
            $checks['vacio.'.$label] = $snapshot[$label] === hash('sha256', '[]');
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileReceiptTaskCreationAuditException($failed);
        }

        return [
            'receiptCheckHistoryEvents' => $events->count(), 'receiptCheckHistoryStatus' => $task->status,
            'receiptCheckHistoryVersion' => $task->version, 'receiptCheckHistoryChanges' => 0,
            'receiptCheckHistoryMovements' => 0, 'receiptCheckHistoryNotices' => 0, 'receiptCheckHistoryJobs' => 0,
        ];
    }

    public function close(): array
    {
        return $this->resolution->close();
    }

    private function snapshot(User $operator): array
    {
        $clients = DB::table('clients')->whereIn('code', [
            'MOB-'.$this->cohort.'-DOC-A', 'MOB-'.$this->cohort.'-DOC-B',
        ])->select('id');
        $tasks = OperationalTask::query()->whereIn('client_id', $clients)->select('id');
        $accounts = DB::table('operational_task_scopes')->whereIn('client_id', $clients)->select('user_id');
        $state = [
            'tarea.identidades' => DB::table('operational_tasks')->whereIn('id', $tasks)->orderBy('id')->get(),
            'tarea.pasos' => DB::table('operational_task_steps')->whereIn('operational_task_id', $tasks)->orderBy('id')->get(),
            'tarea.historial' => DB::table('operational_task_events')->whereIn('operational_task_id', $tasks)->orderBy('id')->get(),
            'tarea.auditoria' => DB::table('audit_logs')->whereIn('client_id', $clients)->where('module', 'operational_tasks')->orderBy('id')->get(),
            'avisos' => DB::table('notifications')->where('notifiable_type', $operator->getMorphClass())->whereIn('notifiable_id', $accounts)->orderBy('id')->get(),
            'cola' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
        ];

        return $this->origins->originSnapshot() + array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $state);
    }

    private function task(): OperationalTask
    {
        $receipt = GoodsReceipt::query()->where('receipt_number', 'MOB-'.$this->cohort.'-DOC-A1')->sole();

        return OperationalTask::query()->where('client_id', $receipt->client_id)->where('source_type', 'receipt')
            ->where('source_id', $receipt->id)->where('occurrence', 'comprobacion')->sole();
    }

    private function actor(string $email, string $role, bool $lock = false): User
    {
        return User::query()->where('email', $email)->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', $role))->when($lock, fn ($query) => $query->lockForUpdate())->sole();
    }
}
