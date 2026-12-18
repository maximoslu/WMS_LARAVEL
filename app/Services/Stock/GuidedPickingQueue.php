<?php

namespace App\Services\Stock;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class GuidedPickingQueue
{
    /** Attach the current instruction for each task before sorting and paginating. */
    public function withNextLocation(Builder $query, int $clientId, int $warehouseId, string $taskTable): Builder
    {
        $positions = DB::table('operational_task_steps as step')
            ->join('operational_tasks as task', 'task.id', '=', 'step.operational_task_id')
            ->where('task.client_id', $clientId)->where('task.warehouse_id', $warehouseId)
            ->where('task.source_type', GuidedPicking::SOURCE)->where('task.status', '<>', OperationalTask::CLOSED)
            ->where('step.status', '<>', OperationalTaskStep::CONFIRMED)
            ->where(fn (Query $steps) => $steps->where('step.required', true)->orWhere('step.status', OperationalTask::IN_PROGRESS))
            ->groupBy('step.operational_task_id')->selectRaw('step.operational_task_id, MIN(step.position) AS position');

        return $query->leftJoinSub($positions, 'next_position', 'next_position.operational_task_id', '=', "$taskTable.id")
            ->leftJoin('operational_task_steps as next_step', fn (JoinClause $join) => $join
                ->on('next_step.operational_task_id', '=', 'next_position.operational_task_id')
                ->on('next_step.position', '=', 'next_position.position'))
            ->leftJoin('guided_picking_lines as next_pick', 'next_pick.operational_task_step_id', '=', 'next_step.id')
            ->leftJoin('locations as next_location', fn (JoinClause $join) => $join
                ->on('next_location.id', '=', 'next_pick.plan->location_id')
                ->on('next_location.warehouse_id', '=', "$taskTable.warehouse_id"))
            ->addSelect(['next_location.zone as picking_zone', 'next_location.code as picking_location']);
    }

    public function byLocation(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN next_location.id IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw("CASE WHEN next_location.zone IS NULL OR next_location.zone = '' THEN 1 ELSE 0 END")
            ->orderBy('next_location.zone')->orderBy('next_location.code');
    }

    /** Metrics include the whole client and warehouse, independent of the page or operator filter. */
    public function workload(int $clientId, int $warehouseId, ?int $operatorId = null): Collection
    {
        $remaining = DB::table('guided_picking_lines')->whereNull('picked_units')->groupBy('guided_picking_id')
            ->selectRaw('guided_picking_id, SUM(planned_units) AS units');
        [$due, $values] = $this->dueCondition('demand');

        return DB::table('guided_pickings as preparation')
            ->join('operational_tasks as task', 'task.id', '=', 'preparation.operational_task_id')
            ->join('merchandise_requests as demand', 'demand.id', '=', 'preparation.merchandise_request_id')
            ->leftJoinSub($remaining, 'remaining', 'remaining.guided_picking_id', '=', 'preparation.id')
            ->where('task.client_id', $clientId)->where('task.warehouse_id', $warehouseId)
            ->where('task.status', '<>', OperationalTask::CLOSED)->whereNull('preparation.cancelled_at')
            ->when($operatorId !== null, fn (Query $query) => $query->where('task.assignee_id', $operatorId))
            ->groupBy('task.assignee_id')->selectRaw("task.assignee_id, COUNT(*) AS tasks, COALESCE(SUM(remaining.units), 0) AS units,
                SUM(CASE WHEN ($due) OR task.status = ? THEN 1 ELSE 0 END) AS at_risk", [...$values, OperationalTask::INCIDENT])
            ->get()->mapWithKeys(fn (object $row) => [(int) $row->assignee_id => [
                'tasks' => (int) $row->tasks, 'units' => (int) $row->units, 'at_risk' => (int) $row->at_risk,
            ]]);
    }

    public function dueCondition(string $orderTable): array
    {
        return [
            "$orderTable.requested_date < ? OR ($orderTable.requested_date IS NULL AND $orderTable.service_level = ?)",
            [today()->addDay()->toDateString(), MerchandiseRequestServiceLevel::SAME_DAY->value],
        ];
    }
}
