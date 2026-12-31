<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\MobileSession;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileReceiptCheckIncident;
use App\Services\Mobile\MobileReceiptCheckIncidentResolution;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileReceiptCheckIncidentResolutionFixture
{
    private const REASON = 'Administración cotejó el albarán original de la entrada sintética.';

    private readonly MobileReceiptCheckCompletionFixture $documents;

    private readonly MobileReceiptTaskCreationFixture $origins;

    public function __construct(private readonly string $cohort)
    {
        $this->documents = new MobileReceiptCheckCompletionFixture($cohort, incident: true);
        $this->origins = new MobileReceiptTaskCreationFixture($cohort);
    }

    /** Prepare the canonical Mobile incident with a real synthetic session and its original live assignment. */
    public function seed(#[\SensitiveParameter] string $operatorPassword): array
    {
        return DB::transaction(function () use ($operatorPassword): array {
            $manifest = $this->documents->seed();
            $task = OperationalTask::query()->findOrFail($manifest['taskId']);
            $operator = $this->actor($manifest['operatorLogin'], Role::ALMACEN);
            $admin = $this->actor($manifest['adminLogin'], Role::ADMINISTRACION);
            $peer = User::query()->create([
                'name' => 'Administración de control', 'email' => $this->peerLogin(),
                'role_id' => $admin->role_id, 'client_id' => $task->client_id, 'active' => true,
                'password' => $admin->getAuthPassword(),
            ]);
            OperationalTaskScope::query()->create([
                'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id, 'user_id' => $peer->id, 'enabled' => true,
            ]);

            $sessions = app(MobileSessionService::class);
            $request = Request::create('https://localhost:18191');
            $session = $sessions->signIn($request, $operator->email, $operatorPassword, ['id' => $this->installation(), 'platform' => 'web']);
            if (! is_string($session['accessToken'] ?? null)) {
                throw new RuntimeException('La cuenta sintética de Almacén no obtuvo una sesión para preparar la incidencia.');
            }

            $request->headers->set('Authorization', 'Bearer '.$session['accessToken']);
            $sessions->withLockedAssignmentContext($request, function (User $actor, string $family) use ($task, $manifest): void {
                $lease = (string) Str::uuid();
                app(TaskCommands::class)->acquire($actor, $task->id, ['version' => 1, 'operation_key' => $lease], $family);
                $incidents = app(MobileReceiptCheckIncident::class);
                $context = $incidents->context($actor, $task->id, $family);
                $input = array_intersect_key($context, array_flip(['assignmentId', 'version', 'stepId', 'precondition']));
                $incidents->report($actor, $task->id, $family, $input + ['reason' => $manifest['reason']], (string) Str::uuid());
            });

            $task->refresh();
            $outside = OperationalTask::query()->findOrFail($manifest['otherTaskId']);
            $baseline = $this->snapshot($task, $outside);
            $this->audit($baseline, false);

            return array_replace($manifest, [
                'reason' => self::REASON, 'peerAdminLogin' => $peer->email, 'otherReference' => 'Tarea #'.$outside->id,
                'leaseExpiresAt' => $task->assignment_expires_at->utc()->toIso8601ZuluString(), 'baseline' => $baseline,
            ]);
        }, 3);
    }

    public function audit(array $expected, bool $consumerStarted): array
    {
        [$task, $outside] = [$this->task('A1'), $this->task('B1')];
        $events = $task->events()->orderBy('id')->get();
        $actions = ['create', 'acquire', 'start', 'incident'];
        if ($consumerStarted) {
            $actions[] = 'resolve';
        }
        $step = $task->steps()->sole();
        $admin = $this->actor('administracion@mobile-lab.test', Role::ADMINISTRACION);
        $operator = $this->actor('almacen@mobile-lab.test', Role::ALMACEN);
        $resolution = $events->get(4);
        $entries = AuditLog::query()->where('event', 'operational_task_resolve')
            ->whereIn('client_id', [$task->client_id, $outside->client_id])->orderBy('id')->get();
        $snapshot = $this->snapshot($task, $outside);
        $checks = [
            'base.campos' => count($expected) === count($snapshot),
            'eventos.orden' => $events->pluck('action')->all() === $actions,
            'estado.y.version' => $task->status === ($consumerStarted ? OperationalTask::PAUSED : OperationalTask::INCIDENT)
                && $task->version === ($consumerStarted ? 5 : 4),
            'toma.previa' => (int) $task->assignee_id === $operator->id && $task->assignment_id === $events->get(1)?->operation_key
                && filled($task->assignment_session_hash) && $task->assignment_expires_at !== null,
            'operacion.unica' => $entries->count() === (int) $consumerStarted,
            'paso.pendiente' => $step->status === OperationalTask::PENDING && $step->confirmed_at === null
                && $step->evidence_id === null && $task->closed_at === null,
        ];
        foreach ($snapshot as $label => $hash) {
            $checks[$label] = is_string($expected[$label] ?? null) && hash_equals($expected[$label], $hash);
        }
        if ($consumerStarted) {
            $audit = $entries->first();
            $checks['resolucion.canonica'] = $resolution !== null && (int) $resolution->actor_id === $admin->id
                && $resolution->reason === self::REASON && (int) $resolution->previous_assignee_id === $operator->id
                && (int) $resolution->new_assignee_id === $operator->id
                && $task->assignment_expires_at !== null && $resolution->created_at < $task->assignment_expires_at
                && app(MobileReceiptCheckIncidentResolution::class)->recognizes($task, $step, $resolution);
            $checks['resolucion.auditoria'] = $resolution !== null && $audit !== null && $audit->source === 'mobile'
                && (int) $audit->user_id === $admin->id && (int) $audit->client_id === $task->client_id
                && (int) $audit->auditable_id === $task->id && $audit->correlation_id === $resolution->operation_key
                && ($audit->metadata['task_event_id'] ?? null) === $resolution->id
                && ($audit->old_values['version'] ?? null) === 4 && ($audit->new_values['version'] ?? null) === 5;
        }

        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileReceiptTaskCreationAuditException($failed);
        }

        return [
            'receiptCheckIncidentResolutions' => $entries->count(), 'receiptCheckIncidentResolutionEvents' => $events->count() - 4,
            'receiptCheckIncidentResolutionStatus' => $task->status, 'receiptCheckIncidentResolutionVersion' => $task->version,
            'receiptCheckIncidentResolutionStep' => $step->status, 'receiptCheckIncidentResolutionMovements' => 0,
        ];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $operator = $this->actor('almacen@mobile-lab.test', Role::ALMACEN);
            $sessions = MobileSession::query()->where('user_id', $operator->id)->where('installation_id', $this->installation())
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $accounts = User::query()->where('email', $this->peerLogin())->where('active', true)->update(['active' => false]);

            return $this->origins->close() + [
                'receiptCheckIncidentResolutionSeedSessionsRevoked' => $sessions, 'receiptCheckIncidentResolutionPeerAccountsRetired' => $accounts,
            ];
        }, 3);
    }

    private function snapshot(OperationalTask $task, OperationalTask $outside): array
    {
        $clients = [$task->client_id, $outside->client_id];
        $controls = OperationalTask::query()->whereIn('client_id', $clients)->whereKeyNot($task->id);
        $snapshot = [
            'tarea.identidad_y_toma' => $task->getAttributes(),
            'tareas.control' => $controls->orderBy('id')->get(),
            'pasos.control_e_identidad' => DB::table('operational_task_steps')->whereIn('operational_task_id', OperationalTask::query()->select('id')->whereIn('client_id', $clients))->orderBy('id')->get(),
            'eventos.previos_y_ajenos' => DB::table('operational_task_events')->whereIn('operational_task_id', OperationalTask::query()->select('id')->whereIn('client_id', $clients))
                ->where(fn ($events) => $events->where('operational_task_id', '<>', $task->id)->orWhere('action', '<>', 'resolve'))->orderBy('id')->get(),
            'auditoria.previa_y_ajena' => AuditLog::query()->whereIn('client_id', $clients)->where('module', 'operational_tasks')
                ->where(fn ($entries) => $entries->where('auditable_id', '<>', $task->id)->orWhere('event', '<>', 'operational_task_resolve'))
                ->orderBy('id')->get(),
            'avisos.internos' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', User::query()->select('id')->whereIn('email', ['almacen@mobile-lab.test', 'administracion@mobile-lab.test', $this->peerLogin()]))
                ->orderBy('id')->get(),
        ];
        unset($snapshot['tarea.identidad_y_toma']['status'], $snapshot['tarea.identidad_y_toma']['version'], $snapshot['tarea.identidad_y_toma']['updated_at']);

        return $this->origins->originSnapshot()
            + array_map(static fn ($value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)), $snapshot);
    }

    private function task(string $suffix): OperationalTask
    {
        $receipt = GoodsReceipt::query()->where('receipt_number', 'MOB-'.$this->cohort.'-DOC-'.$suffix)->sole();

        return OperationalTask::query()->where('client_id', $receipt->client_id)->where('source_type', 'receipt')
            ->where('source_id', $receipt->id)->where('occurrence', 'comprobacion')->sole();
    }

    private function actor(string $email, string $role): User
    {
        return User::query()->where('email', $email)->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
    }

    private function installation(): string
    {
        return 'fixture-receipt-check-incident-'.$this->cohort;
    }

    private function peerLogin(): string
    {
        return 'control-documental-'.strtolower($this->cohort).'@mobile-lab.test';
    }
}
