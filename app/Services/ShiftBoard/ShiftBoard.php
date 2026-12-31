<?php

namespace App\Services\ShiftBoard;

use App\Models\OperationalTask;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskOrigin;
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
    ];

    public const PRIORITIES = ['urgent' => 'Urgente', 'high' => 'Alta', 'normal' => 'Normal', 'low' => 'Baja'];

    public const ASSIGNMENTS = ['current' => 'Vigente', 'expired' => 'Vencida', 'none' => 'Sin toma'];

    public const QUEUES = ['open' => 'Pendientes', 'exceptions' => 'Excepciones', 'all' => 'Todas'];

    public const OPEN_QUEUES = ['open', 'exceptions'];

    private const PER_PAGE = 30;

    public function __construct(private readonly TaskAccess $access) {}

    /** @param array<string, int|string> $filters */
    public function read(User $actor, array $filters): array
    {
        $at = now()->toImmutable()->startOfSecond();

        return DB::transaction(function () use ($actor, $filters, $at): array {
            $visible = $this->access->visible($actor);
            $filtered = $this->filtered($visible, $filters, $at);
            [$counts, $assignmentCounts] = $this->counts($filtered);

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
            ];
        });
    }

    /** Read one authorized pair without selecting Web workload, people or incident text. */
    public function readPair(User $actor, int $clientId, int $warehouseId, string $queue, array $filters, int $page): array
    {
        $at = now()->toImmutable()->startOfSecond();

        return DB::transaction(function () use ($actor, $clientId, $warehouseId, $queue, $filters, $page, $at): array {
            $visible = $this->access->visible($actor)->where('operational_tasks.client_id', $clientId)
                ->where('operational_tasks.warehouse_id', $warehouseId);
            $filtered = $this->filtered($visible, ['queue' => $queue] + $filters, $at);
            [$counts, $assignmentCounts] = $this->counts($filtered);
            $total = array_sum($counts);
            unset($counts['closed']);
            $tasks = $this->inBoardOrder($filtered)->paginate(self::PER_PAGE, ['id', 'source_type', 'state', 'priority', 'assignment'],
                page: $page, total: $total);

            return [
                'clientId' => (string) $clientId, 'warehouseId' => (string) $warehouseId, 'queue' => $queue,
                'observedAt' => $at->utc()->toIso8601ZuluString(), 'stateCounts' => $counts, 'assignmentCounts' => $assignmentCounts,
                'total' => $total, 'page' => $page, 'nextPage' => $tasks->hasMorePages() && $page < 1000 ? $page + 1 : null,
                'items' => $tasks->getCollection()->map(fn (object $row): array => [
                    'id' => (string) $row->id, 'sourceType' => isset(TaskOrigin::SOURCES[$row->source_type]) ? $row->source_type : 'other',
                    'state' => $row->state, 'priority' => $this->priority((int) $row->priority), 'assignment' => $row->assignment,
                ])->all(),
            ];
        });
    }

    private function counts(Query $filtered): array
    {
        $counts = array_fill_keys(array_keys(self::STATES), 0);
        $assignmentCounts = array_fill_keys(array_keys(self::ASSIGNMENTS), 0);
        foreach ((clone $filtered)->select('state', 'assignment')->selectRaw('count(*) as total')->groupBy('state', 'assignment')->get() as $row) {
            $counts[$row->state] += (int) $row->total;
            $assignmentCounts[$row->assignment] += (int) $row->total;
        }

        return [$counts, $assignmentCounts];
    }

    private function filtered(Builder $visible, array $filters, CarbonImmutable $at): Query
    {
        $tasks = (clone $visible)->select([
            'id', 'kind', 'source_type', 'client_id', 'warehouse_id', 'assignee_id',
            'priority', 'created_at', 'started_at', 'closed_at', 'assignment_expires_at',
        ])->whereIn('status', [
            OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED,
            OperationalTask::INCIDENT, OperationalTask::CLOSED,
        ])->selectRaw(
            "CASE
                WHEN status = ? AND assignee_id IS NULL THEN 'pending'
                WHEN status = ? THEN 'assigned'
                WHEN status = ? THEN 'active'
                WHEN status = ? THEN 'paused'
                WHEN status = ? THEN 'blocked'
                ELSE 'closed'
            END as state",
            [OperationalTask::PENDING, OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED, OperationalTask::INCIDENT],
        )->selectRaw(
            "CASE
                WHEN status = ? OR assignment_id IS NULL OR assignment_expires_at IS NULL THEN 'none'
                WHEN assignment_expires_at > ? THEN 'current'
                ELSE 'expired'
            END as assignment",
            [OperationalTask::CLOSED, $at],
        )->selectRaw('CASE WHEN assignment_id IS NOT NULL AND assignment_expires_at IS NULL THEN 1 ELSE 0 END as lease_incomplete');

        $query = DB::query()->fromSub($tasks->toBase(), 'board_tasks');
        $queue = $filters['queue'] ?? 'all';
        if ($queue !== 'all') {
            $query->where('board_tasks.state', '<>', 'closed');
        }
        if ($queue === 'exceptions') {
            $query->where(fn (Query $exceptions) => $exceptions->where('board_tasks.state', 'blocked')
                ->orWhere('board_tasks.assignment', 'expired'));
        }

        unset($filters['queue']);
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
            ->where('board_tasks.state', 'blocked')->where('action', 'incident')->orderByDesc('id')->limit(1);
        $uncertain = DB::table('operational_task_steps')->select('id')
            ->whereColumn('operational_task_id', 'board_tasks.id')
            ->where('kind', 'physical')->where('status', OperationalTask::IN_PROGRESS)->limit(1);

        return $this->inBoardOrder($filtered)
            ->join('clients', 'clients.id', '=', 'board_tasks.client_id')
            ->join('warehouses', 'warehouses.id', '=', 'board_tasks.warehouse_id')
            ->leftJoin('users', 'users.id', '=', 'board_tasks.assignee_id')
            ->select([
                'board_tasks.*', 'clients.name as client', 'warehouses.name as warehouse', 'users.name as assignee',
            ])->selectSub($incident, 'incident')->selectSub($uncertain, 'uncertain_step')
            ->paginate(self::PER_PAGE, total: $total)
            ->appends($filters + ['workload_page' => request()->integer('workload_page', 1)])
            ->through(function (object $row) use ($at): array {
                $started = $row->started_at === null ? null : CarbonImmutable::parse($row->started_at);
                $end = $row->closed_at === null ? $at : CarbonImmutable::parse($row->closed_at);

                return [
                    'id' => (int) $row->id,
                    'kind' => $row->kind,
                    'source_type' => $row->source_type,
                    'client' => $row->client,
                    'warehouse' => $row->warehouse,
                    'assignee' => $row->assignee,
                    'state' => $row->state,
                    'priority' => $this->priority((int) $row->priority),
                    'assignment' => $row->assignment,
                    'expires_at' => $row->assignment === 'none' ? null : CarbonImmutable::parse($row->assignment_expires_at)->setTimezone('Europe/Madrid'),
                    'elapsed_minutes' => $started?->lte($end) ? (int) $started->diffInMinutes($end) : null,
                    'incident' => $row->incident,
                    'can_assign' => $row->uncertain_step === null && ! $row->lease_incomplete && $row->assignment !== 'current'
                        && (in_array($row->state, ['pending', 'assigned'], true) || ($row->assignee_id !== null
                            && ($row->state === 'paused' || ($row->state === 'active' && $row->assignment === 'expired')))),
                ];
            });
    }

    private function inBoardOrder(Query $filtered): Query
    {
        return (clone $filtered)->orderBy('board_tasks.priority')->orderBy('board_tasks.created_at')->orderBy('board_tasks.id');
    }

    private function priority(int $priority): string
    {
        return array_search($priority, OperationalTask::PRIORITIES, true) ?: 'normal';
    }

    private function workload(Query $filtered, array $filters): LengthAwarePaginator
    {
        $operators = (clone $filtered)
            ->join('users', 'users.id', '=', 'board_tasks.assignee_id')
            ->where('board_tasks.state', '<>', 'closed')
            ->select('users.id', 'users.name')
            ->selectRaw("COUNT(*) as total,
                SUM(CASE WHEN board_tasks.state = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN board_tasks.state = 'blocked' THEN 1 ELSE 0 END) as blocked,
                SUM(CASE WHEN board_tasks.assignment = 'current' THEN 1 ELSE 0 END) as current_assignments,
                SUM(CASE WHEN board_tasks.assignment = 'expired' THEN 1 ELSE 0 END) as expired")
            ->groupBy('users.id', 'users.name');

        return DB::query()->fromSub($operators, 'workload')->orderByDesc('total')->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE, pageName: 'workload_page')
            ->appends($filters + ['page' => request()->integer('page', 1)])
            ->through(fn (object $row) => [
                'name' => $row->name,
                'total' => (int) $row->total,
                'active' => (int) $row->active,
                'blocked' => (int) $row->blocked,
                'current' => (int) $row->current_assignments,
                'expired' => (int) $row->expired,
            ]);
    }
}
