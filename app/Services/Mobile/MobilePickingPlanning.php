<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\GuidedPickingRun;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\GuidedPickingQueue;
use Illuminate\Database\Eloquent\Builder;

final class MobilePickingPlanning
{
    public function __construct(private readonly TaskAccess $access, private readonly GuidedPickingQueue $queue) {}

    public function enabled(): bool
    {
        return config('mobile.picking_planning') === true && GuidedPicking::enabled();
    }

    public function scopes(User $actor): array
    {
        return $this->visible($actor)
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

    public function page(User $actor, int $clientId, int $warehouseId, int $page, int $limit): array
    {
        abort_unless($this->access->allows($actor, $clientId, $warehouseId), 404);
        $client = Client::query()->whereKey($clientId)->whereNotNull('stock_reservations_enabled_at')->first();
        abort_unless($client !== null && ! $client->allowsUnitStockDeficit(), 404);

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

    private function visible(User $actor): Builder
    {
        $runs = GuidedPickingRun::query()->whereNull('guided_pickings.cancelled_at')
            ->join('operational_tasks as task_sort', 'task_sort.id', '=', 'guided_pickings.operational_task_id')
            ->where('task_sort.source_type', GuidedPicking::SOURCE)->where('task_sort.status', '<>', OperationalTask::CLOSED)
            ->when($actor->hasRole(Role::ALMACEN), fn (Builder $query) => $query->where('task_sort.assignee_id', $actor->id));

        return $this->access->withinScopes($runs, $actor, 'task_sort');
    }
}
