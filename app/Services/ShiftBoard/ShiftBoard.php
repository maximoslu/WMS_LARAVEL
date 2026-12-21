<?php

namespace App\Services\ShiftBoard;

use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ShiftBoard
{
    public const STATES = [
        'pending' => 'Pendientes',
        'assigned' => 'Asignadas',
        'active' => 'Activas',
        'paused' => 'Pausadas',
        'blocked' => 'Bloqueadas',
        'closed' => 'Finalizadas',
        'cancelled' => 'Canceladas',
    ];

    public const PRIORITIES = ['urgent' => 'Urgente', 'high' => 'Alta', 'normal' => 'Normal', 'low' => 'Baja'];

    public const ASSIGNMENTS = ['current' => 'Vigente', 'expired' => 'Vencida', 'none' => 'Sin toma'];

    public const QUEUES = ['open' => 'Pendientes', 'exceptions' => 'Excepciones', 'all' => 'Todas'];

    private const PER_PAGE = 30;

    public function __construct(private readonly TaskAccess $access) {}

    /** @param array<string, int|string> $filters */
    public function read(User $actor, array $filters): array
    {
        $at = now()->toImmutable()->startOfSecond();

        return DB::transaction(function () use ($actor, $filters, $at): array {
            $visible = $this->access->visible($actor, supervision: true);
            $filtered = $this->filtered($visible, $filters, $at);
            $counts = array_fill_keys(array_keys(self::STATES), 0);
            $assignmentCounts = array_fill_keys(array_keys(self::ASSIGNMENTS), 0);

            foreach ((clone $filtered)->select('state', 'assignment')->selectRaw('count(*) as total')
                ->groupBy('state', 'assignment')->get() as $row) {
                $counts[$row->state] += (int) $row->total;
                $assignmentCounts[$row->assignment] += (int) $row->total;
            }

            return [
                'filters' => $filters,
                'options' => [
                    'client_id' => $this->options($visible, 'clients', 'client_id'),
                    'warehouse_id' => $this->options($visible, 'warehouses', 'warehouse_id'),
                    'assignee_id' => $this->options($visible, 'users', 'assignee_id'),
                    'state' => self::STATES,
                    'priority' => self::PRIORITIES,
                    'assignment' => self::ASSIGNMENTS,
                ],
                'counts' => $counts,
                'assignmentCounts' => $assignmentCounts,
                'generatedAt' => $at->setTimezone('Europe/Madrid'),
                'tasks' => $this->tasks($filtered, $at, array_sum($counts), $filters),
                'workload' => $this->workload($filtered, $filters),
                'activeOperators' => $this->activeOperators($actor, $filters),
            ];
        });
    }

    private function activeOperators(User $actor, array $filters): array
    {
        return DB::table('operational_task_scopes as eligible')->where('eligible.enabled', true)
            ->join('users', 'users.id', '=', 'eligible.user_id')->join('roles', 'roles.id', '=', 'users.role_id')
            ->join('clients', 'clients.id', '=', 'eligible.client_id')->join('warehouses', 'warehouses.id', '=', 'eligible.warehouse_id')
            ->where('users.active', true)->whereIn('roles.slug', Role::PDA_WORKERS)
            ->where('clients.active', true)->where('warehouses.active', true)
            ->where(fn (Query $scope) => $scope->whereNull('warehouses.client_id')->orWhereColumn('warehouses.client_id', 'eligible.client_id'))
            ->where(fn (Query $scope) => $scope->whereNull('users.client_id')->orWhereColumn('users.client_id', 'eligible.client_id'))
            ->when($actor->client_id !== null, fn (Query $query) => $query->where('eligible.client_id', $actor->client_id))
            ->unless($actor->isSuperAdmin(), fn (Query $query) => $query->whereExists(fn (Query $allowed) => $allowed
                ->from('operational_task_scopes as supervisor')->selectRaw('1')->where('supervisor.enabled', true)
                ->where('supervisor.user_id', $actor->id)->whereColumn('supervisor.client_id', 'eligible.client_id')
                ->whereColumn('supervisor.warehouse_id', 'eligible.warehouse_id')))
            ->when(isset($filters['client_id']), fn (Query $query) => $query->where('eligible.client_id', $filters['client_id']))
            ->when(isset($filters['warehouse_id']), fn (Query $query) => $query->where('eligible.warehouse_id', $filters['warehouse_id']))
            ->when(isset($filters['assignee_id']), fn (Query $query) => $query->where('eligible.user_id', $filters['assignee_id']))
            ->distinct()->orderBy('users.name')->orderBy('users.id')->limit(25)->get(['users.id', 'users.name'])->pluck('name')->all();
    }

    private function filtered(Builder $visible, array $filters, CarbonImmutable $at): Query
    {
        $tasks = (clone $visible)->select([
            'id', 'kind', 'source_type', 'source_id', 'client_id', 'warehouse_id', 'assignee_id',
            'priority', 'created_at', 'started_at', 'closed_at', 'assignment_expires_at',
        ])->whereIn('status', [
            OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED,
            OperationalTask::INCIDENT, ...OperationalTask::TERMINAL_STATES,
        ])->selectRaw(
            "CASE
                WHEN status = ? AND assignee_id IS NULL THEN 'pending'
                WHEN status = ? THEN 'assigned'
                WHEN status = ? THEN 'active'
                WHEN status = ? THEN 'paused'
                WHEN status = ? THEN 'blocked'
                WHEN status = ? THEN 'cancelled'
                ELSE 'closed'
            END as state",
            [OperationalTask::PENDING, OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED, OperationalTask::INCIDENT, OperationalTask::CANCELLED],
        )->selectRaw(
            "CASE
                WHEN status in (?, ?) OR assignment_id IS NULL OR assignment_expires_at IS NULL THEN 'none'
                WHEN assignment_expires_at > ? THEN 'current'
                ELSE 'expired'
            END as assignment",
            [...OperationalTask::TERMINAL_STATES, $at],
        )->selectRaw('CASE WHEN assignment_id IS NOT NULL AND assignment_expires_at IS NULL THEN 1 ELSE 0 END as lease_incomplete');

        $query = DB::query()->fromSub($tasks->toBase(), 'board_tasks');
        $queue = $filters['queue'] ?? 'all';
        if ($queue !== 'all') {
            $query->whereNotIn('board_tasks.state', ['closed', 'cancelled']);
        }
        if ($queue === 'exceptions') {
            $query->where(fn (Query $exceptions) => $exceptions->where('board_tasks.state', 'blocked')
                ->orWhere('board_tasks.assignment', 'expired'));
        }

        if (isset($filters['shift_date'])) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $filters['shift_date'], 'Europe/Madrid');
            $query->where('board_tasks.created_at', '<', $start->addDay()->setTimezone(config('app.timezone')))
                ->where(fn (Query $overlap) => $overlap->whereNull('board_tasks.closed_at')
                    ->orWhere('board_tasks.closed_at', '>=', $start->setTimezone(config('app.timezone'))));
        }

        unset($filters['queue'], $filters['shift_date']);
        foreach ($filters as $field => $value) {
            $query->where('board_tasks.'.$field, $field === 'priority' ? OperationalTask::PRIORITIES[$value] : $value);
        }

        return $query;
    }

    private function options(Builder $visible, string $table, string $foreignKey): array
    {
        return DB::table($table)->whereIn('id', (clone $visible)->select($foreignKey))
            ->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
    }

    private function tasks(Query $filtered, CarbonImmutable $at, int $total, array $filters): LengthAwarePaginator
    {
        $incident = DB::table('operational_task_events')->select('reason')
            ->whereColumn('operational_task_id', 'board_tasks.id')
            ->where('board_tasks.state', 'blocked')->where('new_status', OperationalTask::INCIDENT)
            ->where(fn (Query $reason) => $reason->where('action', 'incident')
                ->orWhere(fn (Query $count) => $count->where('action', 'confirm_step')->where('result->confirmation->inventory_difference', true)))
            ->orderByDesc('id')->limit(1);
        $uncertain = DB::table('operational_task_steps')->select('id')
            ->whereColumn('operational_task_id', 'board_tasks.id')
            ->where('kind', 'physical')->where('status', OperationalTask::IN_PROGRESS)->limit(1);
        $steps = DB::table('operational_task_steps')->whereColumn('operational_task_id', 'board_tasks.id');
        $confirmation = DB::table('operational_task_events')->whereColumn('operational_task_id', 'board_tasks.id')
            ->where('action', 'confirm_step')->latest('id')->limit(1);

        return (clone $filtered)
            ->join('clients', 'clients.id', '=', 'board_tasks.client_id')
            ->join('warehouses', 'warehouses.id', '=', 'board_tasks.warehouse_id')
            ->leftJoin('users', 'users.id', '=', 'board_tasks.assignee_id')
            ->select([
                'board_tasks.*', 'clients.name as client', 'warehouses.name as warehouse', 'users.name as assignee',
            ])->selectSub($incident, 'incident')->selectSub($uncertain, 'uncertain_step')
            ->selectSub((clone $steps)->selectRaw('count(*)'), 'steps_total')
            ->selectSub($steps->where('status', 'confirmed')->selectRaw('count(*)'), 'steps_confirmed')
            ->selectSub((clone $confirmation)->select('result'), 'last_confirmation')
            ->selectSub($confirmation->select('created_at'), 'last_confirmed_at')
            ->orderBy('board_tasks.priority')->orderBy('board_tasks.created_at')->orderBy('board_tasks.id')
            ->paginate(self::PER_PAGE, total: $total)
            ->appends($filters + ['workload_page' => request()->integer('workload_page', 1)])
            ->through(function (object $row) use ($at): array {
                $started = $row->started_at === null ? null : CarbonImmutable::parse($row->started_at);
                $end = $row->closed_at === null ? $at : CarbonImmutable::parse($row->closed_at);
                $proof = json_decode($row->last_confirmation ?? '{}', true)['confirmation'] ?? [];
                $location = $proof['location'] ?? $proof['observations']['location'] ?? null;

                return [
                    'id' => (int) $row->id,
                    'kind' => $row->kind,
                    'source_type' => $row->source_type,
                    'source_id' => (int) $row->source_id,
                    'client' => $row->client,
                    'warehouse' => $row->warehouse,
                    'assignee' => $row->assignee,
                    'state' => $row->state,
                    'priority' => array_search((int) $row->priority, OperationalTask::PRIORITIES, true) ?: 'normal',
                    'assignment' => $row->assignment,
                    'expires_at' => $row->assignment === 'none' ? null : CarbonImmutable::parse($row->assignment_expires_at)->setTimezone('Europe/Madrid'),
                    'elapsed_minutes' => $started?->lte($end) ? (int) $started->diffInMinutes($end) : null,
                    'incident' => $row->incident,
                    'confirmed_steps' => (int) $row->steps_confirmed,
                    'total_steps' => (int) $row->steps_total,
                    'last_location' => $location,
                    'last_location_at' => $location !== null && $row->last_confirmed_at ? CarbonImmutable::parse($row->last_confirmed_at)->setTimezone('Europe/Madrid') : null,
                    'can_assign' => $row->uncertain_step === null && ! $row->lease_incomplete && $row->assignment !== 'current'
                        && (in_array($row->state, ['pending', 'assigned'], true) || ($row->assignee_id !== null
                            && ($row->state === 'paused' || ($row->state === 'active' && $row->assignment === 'expired')))),
                ];
            });
    }

    private function workload(Query $filtered, array $filters): LengthAwarePaginator
    {
        $operators = (clone $filtered)
            ->join('users', 'users.id', '=', 'board_tasks.assignee_id')
            ->whereNotIn('board_tasks.state', ['closed', 'cancelled'])
            ->select('users.id', 'users.name', 'users.active as operator_active')
            ->selectRaw("COUNT(*) as total,
                SUM(CASE WHEN board_tasks.state = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN board_tasks.state = 'blocked' THEN 1 ELSE 0 END) as blocked,
                SUM(CASE WHEN board_tasks.assignment = 'current' THEN 1 ELSE 0 END) as current_assignments,
                SUM(CASE WHEN board_tasks.assignment = 'expired' THEN 1 ELSE 0 END) as expired")
            ->groupBy('users.id', 'users.name', 'users.active');

        return DB::query()->fromSub($operators, 'workload')->orderByDesc('total')->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE, pageName: 'workload_page')
            ->appends($filters + ['page' => request()->integer('page', 1)])
            ->through(fn (object $row) => [
                'name' => $row->name,
                'operator_active' => (bool) $row->operator_active,
                'total' => (int) $row->total,
                'active' => (int) $row->active,
                'blocked' => (int) $row->blocked,
                'current' => (int) $row->current_assignments,
                'expired' => (int) $row->expired,
            ]);
    }
}
