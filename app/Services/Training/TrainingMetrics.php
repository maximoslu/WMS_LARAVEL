<?php

namespace App\Services\Training;

use App\Models\AuditLog;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\TrainingWorkspace;
use App\Models\User;
use App\Services\Stock\PackingStation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class TrainingMetrics
{
    private const SOURCE_MODULES = [
        'receipt' => 'recepcion', 'putaway' => 'ubicacion', 'picking' => 'picking', 'dispatch' => 'expedicion',
    ];

    private const INCIDENT_HELP = [
        'recepcion' => 'Separa la mercancía afectada y verifica aviso, cantidad y lote antes de reanudar.',
        'ubicacion' => 'Mantén la unidad bajo custodia hasta confirmar un destino apto.',
        'picking' => 'Recuenta lo preparado y conserva el faltante como pendiente de conciliación.',
        'expedicion' => 'Verifica bultos y vehículo antes de reanudar la firma.',
    ];

    public function __construct(private readonly TrainingAccess $access, private readonly PackingStation $packing, private readonly TrainingCurriculum $curriculum) {}

    public function read(User $actor, TrainingWorkspace $workspace, bool $supervisor = false): array
    {
        $this->access->authorize($actor, $workspace, $supervisor);
        abort_unless($actor->canAccessRole(Role::ALMACEN), 403);

        $now = CarbonImmutable::now(config('training.timezone'));
        $weekStart = $now->startOfWeek()->setTimezone(config('app.timezone'));
        $closed = $this->closedTasks($workspace, $supervisor ? null : $actor->id, $weekStart);
        $counts = [];
        foreach ($this->curriculum->effectiveModules($workspace) as $module) {
            $counts[$module] = ['completed' => 0, 'verified' => 0, 'corrected' => 0];
        }
        foreach ($closed->lazyById(100) as $task) {
            $module = self::SOURCE_MODULES[$task->source_type];
            $verified = $task->physical_count > 0 && $task->physical_count === $task->verified_count;
            $this->count($counts[$module], $verified, $task->corrected);
        }
        if (isset($counts['packing'])) {
            $this->packingClosures($workspace, $supervisor ? null : $actor->id, $weekStart, $counts['packing']);
        }

        $recognitions = [];
        if ($workspace->recognitions_enabled) {
            $goals = $workspace->goals()->pluck('target', 'activity');
            foreach ($counts as $module => $row) {
                $target = $supervisor ? $goals->get($module) : null;
                if ($row['verified'] > 0 || $target !== null) {
                    $recognitions[$module] = [
                        'verified' => $row['verified'], 'corrected' => $row['corrected'],
                        'target' => $target, 'achieved' => $target !== null && $row['verified'] >= $target,
                    ];
                }
            }
        }

        [$shiftStart, $shiftEnd] = $this->shift($now);

        return [
            'counts' => $counts, 'recognitions' => $recognitions,
            'week_start' => $weekStart->setTimezone(config('training.timezone')),
            'shift_start' => $shiftStart, 'shift_end' => $shiftEnd,
            'incidents' => $this->incidents($workspace, $supervisor ? null : $actor->id, $shiftStart, $shiftEnd),
        ];
    }

    private function closedTasks(TrainingWorkspace $workspace, ?int $actorId, CarbonImmutable $since): Builder
    {
        $physical = fn (Builder $step) => $step->where('required', true)->whereIn('kind', ['physical', 'reservation']);
        $sources = $this->sources($workspace);

        return OperationalTask::query()->where('client_id', $workspace->client_id)->where('warehouse_id', $workspace->warehouse_id)
            ->whereIn('source_type', $sources)->where('status', OperationalTask::CLOSED)->where('closed_at', '>=', $since)
            ->whereNotNull('closed_by')->when($actorId !== null, fn (Builder $query) => $query->where('closed_by', $actorId))
            ->whereHas('events', fn (Builder $event) => $event->whereIn('action', ['close', 'close_putaway'])
                ->where('new_status', OperationalTask::CLOSED)->whereColumn('actor_id', 'operational_tasks.closed_by'))
            ->withCount(['steps as physical_count' => $physical,
                'steps as verified_count' => fn (Builder $steps) => $physical($steps)->where('status', OperationalTaskStep::CONFIRMED)
                    ->whereNotNull('evidence_type')->whereNotNull('evidence_id'),
            ])->withExists(['events as corrected' => fn (Builder $event) => $event->whereIn('action', ['reconcile_step', 'redirect_putaway'])]);
    }

    private function packingClosures(TrainingWorkspace $workspace, ?int $actorId, CarbonImmutable $since, array &$row): void
    {
        $jobs = DB::table('packing_jobs')->where('client_id', $workspace->client_id)->where('warehouse_id', $workspace->warehouse_id)
            ->where('state', 'handed')->whereNotNull('packed_at')->whereNotNull('packed_by')->where('handed_at', '>=', $since)
            ->when($actorId !== null, fn ($query) => $query->where('packed_by', $actorId));
        foreach ($jobs->lazyById(100) as $job) {
            $voided = DB::table('packing_parcels')->where('packing_job_id', $job->id)->whereNotNull('voided_at')->exists();
            $reopened = AuditLog::query()->where('client_id', $workspace->client_id)->where('event', 'packing.reopened')
                ->where('auditable_id', $job->merchandise_request_id)->where('metadata->packing_job_id', $job->id)->exists();
            $verified = $this->packing->parcels($job->id) !== [] && array_filter($this->packing->remaining($job)) === [];
            $this->count($row, $verified, $voided || $reopened);
        }
    }

    private function count(array &$row, bool $verified, bool $corrected): void
    {
        $row['completed']++;
        $row['verified'] += (int) $verified;
        $row['corrected'] += (int) $corrected;
    }

    private function sources(TrainingWorkspace $workspace): array
    {
        return array_keys(array_intersect(self::SOURCE_MODULES, $this->curriculum->effectiveModules($workspace)));
    }

    private function shift(CarbonImmutable $now): array
    {
        $start = match (true) {
            $now->hour < 6 => $now->subDay()->setTime(22, 0),
            $now->hour < 14 => $now->setTime(6, 0),
            $now->hour < 22 => $now->setTime(14, 0),
            default => $now->setTime(22, 0),
        };
        $end = $start->hour === 22 ? $start->addDay()->setTime(6, 0) : $start->addHours(8);

        return [$start, $end];
    }

    private function incidents(TrainingWorkspace $workspace, ?int $actorId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $timezone = config('app.timezone');
        $latest = DB::table('operational_task_events')->where('action', 'incident')
            ->where('created_at', '>=', $start->setTimezone($timezone))->where('created_at', '<', $end->setTimezone($timezone))
            ->select('operational_task_id')->selectRaw('MAX(id) as event_id')->groupBy('operational_task_id');
        $records = DB::table('operational_tasks as task')->joinSub($latest, 'inc', 'inc.operational_task_id', '=', 'task.id')
            ->join('operational_task_events as event', 'event.id', '=', 'inc.event_id')
            ->where('task.client_id', $workspace->client_id)->where('task.warehouse_id', $workspace->warehouse_id)
            ->whereIn('task.source_type', $this->sources($workspace))
            ->when($actorId !== null, fn ($query) => $query->where('task.assignee_id', $actorId))
            ->select(['task.source_type', 'task.status', 'event.created_at'])->latest('event.id')->limit(20)->get();

        return $records->map(function ($record): array {
            $module = self::SOURCE_MODULES[$record->source_type];

            return ['module' => $module, 'open' => $record->status === OperationalTask::INCIDENT,
                'time' => CarbonImmutable::parse($record->created_at, config('app.timezone'))->setTimezone(config('training.timezone')),
                'help' => self::INCIDENT_HELP[$module]];
        })->all();
    }
}
