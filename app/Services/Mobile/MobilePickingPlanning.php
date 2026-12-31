<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\GuidedPickingLine;
use App\Models\GuidedPickingRun;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\GuidedPickingQueue;
use App\Support\Stock\LotNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MobilePickingPlanning
{
    public function __construct(private readonly TaskAccess $access, private readonly GuidedPickingQueue $queue) {}

    public function enabled(): bool
    {
        return config('mobile.picking_planning') === true && GuidedPicking::enabled();
    }

    public function detailEnabled(): bool
    {
        return config('mobile.picking_detail') === true && $this->enabled();
    }

    public function multiExecutionEnabled(): bool
    {
        return config('mobile.picking_confirm') === true && config('mobile.picking_multi') === true && $this->detailEnabled();
    }

    public function releaseEnabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.picking_release') === true
            && config('mobile.picking_confirm') === true && $this->detailEnabled();
    }

    public function scopes(User $actor, bool $multi = false): array
    {
        return $this->visible($actor)->when($multi, fn (Builder $runs) => $runs->has('lines', '=', 2))
            ->join('clients as picking_client', 'picking_client.id', '=', 'task_sort.client_id')
            ->join('warehouses as picking_warehouse', 'picking_warehouse.id', '=', 'task_sort.warehouse_id')
            ->whereNotNull('picking_client.stock_reservations_enabled_at')
            ->select([
                'picking_client.id as client_id', 'picking_client.name as client_name', 'picking_client.code as client_code',
                'picking_client.allow_unit_stock_deficit as client_deficit', 'picking_warehouse.id as warehouse_id',
                'picking_warehouse.name as warehouse_name',
            ])->distinct()->orderBy('picking_client.id')->orderBy('picking_warehouse.id')->limit(100)->get()
            ->filter(fn (GuidedPickingRun $scope): bool => ! (new Client)->forceFill([
                'id' => $scope->client_id, 'code' => $scope->client_code, 'allow_unit_stock_deficit' => $scope->client_deficit,
            ])->allowsUnitStockDeficit())->map(fn (GuidedPickingRun $scope): array => [
                'clientId' => (string) $scope->client_id, 'clientName' => $scope->client_name,
                'warehouseId' => (string) $scope->warehouse_id, 'warehouseName' => $scope->warehouse_name,
            ])->values()->all();
    }

    public function receiptScopes(User $actor, bool $multi = false): array
    {
        $tasks = $this->access->withinScopes(OperationalTask::query(), $actor, 'operational_tasks');

        return $tasks->where('operational_tasks.source_type', GuidedPicking::SOURCE)
            ->when($multi, fn (Builder $tasks) => $tasks->whereIn('operational_tasks.id', GuidedPickingRun::query()
                ->has('lines', '=', 2)->select('operational_task_id')))
            ->whereHas('events', fn (Builder $events) => $events->where('actor_id', $actor->id)
                ->whereIn('action', ['acquire', 'start', 'start_step', 'confirm_step', 'close']))
            ->join('clients', 'clients.id', '=', 'operational_tasks.client_id')
            ->join('warehouses', 'warehouses.id', '=', 'operational_tasks.warehouse_id')
            ->distinct()->orderBy('clients.id')->orderBy('warehouses.id')->limit(100)
            ->get(['clients.id as client_id', 'clients.name as client_name', 'warehouses.id as warehouse_id', 'warehouses.name as warehouse_name'])
            ->map(fn (OperationalTask $task): array => [
                'clientId' => (string) $task->client_id, 'clientName' => $task->client_name,
                'warehouseId' => (string) $task->warehouse_id, 'warehouseName' => $task->warehouse_name,
            ])->all();
    }

    public function page(User $actor, int $clientId, int $warehouseId, int $page, int $limit): array
    {
        abort_unless($this->access->allows($actor, $clientId, $warehouseId), 404);
        $this->requireEligibleClient($clientId);

        $runs = $this->visible($actor)->where('task_sort.client_id', $clientId)->where('task_sort.warehouse_id', $warehouseId)
            ->join('merchandise_requests as order_sort', 'order_sort.id', '=', 'guided_pickings.merchandise_request_id')
            ->select([
                'guided_pickings.id', 'guided_pickings.merchandise_request_id',
                'task_sort.status as task_status', 'task_sort.priority as task_priority',
            ])->with('order:id,status,requested_date');
        [$due, $values] = $this->queue->dueCondition('order_sort');
        $runs->selectRaw("CASE WHEN ($due) OR task_sort.status = ? THEN 1 ELSE 0 END AS at_risk", [...$values, OperationalTask::INCIDENT]);
        $rows = $this->queue->byLocation($this->queue->withNextLocation($runs, $clientId, $warehouseId, 'task_sort')
            ->orderBy('task_sort.priority'))->orderBy('order_sort.requested_date')->orderBy('guided_pickings.id')
            ->simplePaginate($limit, page: $page);
        $load = $this->queue->workload($clientId, $warehouseId, $actor->hasRole(Role::ALMACEN) ? $actor->id : null);

        return [
            'items' => $rows->getCollection()->map(fn (GuidedPickingRun $run): array => [
                'id' => (string) $run->id,
                'orderReference' => $run->order->referenceCode(),
                'status' => $run->task_status,
                'priority' => (int) $run->task_priority,
                'requestedDate' => $run->order->requested_date?->toDateString(),
                'nextLocation' => $run->picking_location,
                'zone' => $run->picking_zone,
                'atRisk' => (bool) $run->at_risk,
            ])->all(),
            'page' => $page,
            'nextPage' => $rows->hasMorePages() && $page < 1000 ? $page + 1 : null,
            'workload' => ['tasks' => $load->sum('tasks'), 'remainingUnits' => $load->sum('units'), 'atRisk' => $load->sum('at_risk')],
        ];
    }

    public function detail(User $actor, string $runId, int $page, int $limit): array
    {
        $run = $this->visible($actor)->whereColumn('task_sort.source_id', 'guided_pickings.merchandise_request_id')
            ->select('guided_pickings.*')->with(['task:id,client_id,warehouse_id,status,version', 'order:id,client_id,status'])
            ->findOrFail($runId);
        $task = $run->task;
        abort_unless($run->order !== null && (int) $run->order->client_id === (int) $task->client_id, 404);
        $this->requireEligibleClient($task->client_id);

        $steps = $run->lines()->getQuery()->join('operational_task_steps as detail_step', 'detail_step.id', '=', 'guided_picking_lines.operational_task_step_id')
            ->where('detail_step.operational_task_id', $task->id);
        $totals = (clone $steps)->selectRaw('COUNT(*) AS total_steps, COALESCE(SUM(planned_units), 0) AS planned_units,
            COALESCE(SUM(picked_units), 0) AS picked_units, COALESCE(SUM(CASE WHEN detail_step.status = ? THEN 1 ELSE 0 END), 0) AS confirmed_steps',
            [OperationalTaskStep::CONFIRMED])->firstOrFail();
        $next = (clone $steps)->where('detail_step.status', '<>', OperationalTaskStep::CONFIRMED)
            ->where(fn (Builder $step) => $step->where('detail_step.required', true)->orWhere('detail_step.status', OperationalTask::IN_PROGRESS))
            ->orderBy('detail_step.position')->value('detail_step.id');
        $rows = $steps->select('guided_picking_lines.*')
            ->addSelect(['detail_step.position as step_position', 'detail_step.status as step_status',
                'detail_step.required as step_required', 'detail_step.kind as step_kind'])
            ->with(['reservation' => fn (BelongsTo $reservations) => $reservations
                ->where('client_id', $task->client_id)->where('merchandise_request_id', $run->merchandise_request_id)
                ->whereHas('batch', fn (Builder $stock) => $stock->where('client_id', $task->client_id)
                    ->whereHas('location', fn (Builder $location) => $location->where('warehouse_id', $task->warehouse_id)->where('active', true)))])
            ->orderBy('detail_step.position')->orderBy('guided_picking_lines.id')->simplePaginate($limit, page: $page);

        return [
            'id' => (string) $run->id, 'taskId' => (string) $task->id, 'orderReference' => $run->order->referenceCode(),
            'clientId' => (string) $task->client_id, 'warehouseId' => (string) $task->warehouse_id,
            'status' => $task->status, 'version' => $task->version, 'nextStepId' => $next === null ? null : (string) $next,
            'progress' => [
                'totalSteps' => (int) $totals->total_steps, 'confirmedSteps' => (int) $totals->confirmed_steps,
                'plannedUnits' => (int) $totals->planned_units, 'pickedUnits' => (int) $totals->picked_units,
            ],
            'steps' => $rows->getCollection()->map($this->step(...))->all(),
            'page' => $page, 'nextPage' => $rows->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    private function step(GuidedPickingLine $line): array
    {
        $plan = $line->plan;
        $reservation = $line->reservation;
        $active = $reservation !== null && (int) $reservation->stock_pallet_id === (int) $line->stock_pallet_id
            && (int) $reservation->merchandise_request_line_id === (int) $line->merchandise_request_line_id
            && $reservation->remaining_units > 0;
        $state = match (true) {
            $line->stock_reservation_id === null => 'not_planned',
            $active => 'active',
            default => 'unavailable',
        };

        return [
            'id' => (string) $line->operational_task_step_id, 'lineId' => (string) $line->id,
            'position' => (int) $line->step_position, 'status' => $line->step_status, 'kind' => $line->step_kind,
            'required' => (bool) $line->step_required,
            'sku' => $plan['sku'] ?? null, 'description' => $plan['description'] ?? null,
            'location' => isset($plan['location']) ? ['code' => $plan['location'], 'label' => $plan['location_label'] ?? $plan['location']] : null,
            'lot' => isset($plan['lot']) && $plan['lot'] !== LotNormalizer::NO_LOT ? $plan['lot'] : null,
            'mode' => $plan['mode'], 'unitsPerPick' => (int) $plan['size'],
            'plannedUnits' => $line->planned_units, 'pickedUnits' => $line->picked_units,
            'reservation' => [
                'status' => $state, 'id' => $active ? (string) $reservation->id : null,
                'remainingUnits' => $active ? $reservation->remaining_units : null,
            ],
            'logisticUnit' => $plan['logistic_unit'] ?? null,
            'requiresSerials' => ! empty($plan['serials']), 'canConfirmByLabel' => $line->canConfirmByLabel(),
        ];
    }

    private function requireEligibleClient(int $clientId): void
    {
        $client = Client::query()->whereKey($clientId)->where('active', true)->whereNotNull('stock_reservations_enabled_at')->first();
        abort_unless($client !== null && ! $client->allowsUnitStockDeficit(), 404);
    }

    private function visible(User $actor): Builder
    {
        $runs = GuidedPickingRun::query()->whereNull('guided_pickings.cancelled_at')
            ->join('operational_tasks as task_sort', 'task_sort.id', '=', 'guided_pickings.operational_task_id')
            ->where('task_sort.source_type', GuidedPicking::SOURCE)->where('task_sort.status', '<>', OperationalTask::CLOSED)
            ->when($actor->hasRole(Role::ALMACEN), fn (Builder $query) => $query->where('task_sort.assignee_id', $actor->id));

        return $this->access->withinScopes($runs, $actor, 'task_sort');
    }
}
