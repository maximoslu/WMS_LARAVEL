<?php

namespace App\Services\Executive;

use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ExecutiveOperations
{
    public const SHIPMENT_OUTCOMES = [
        'on_time' => 'En plazo',
        'late' => 'Fuera de plazo',
        'overdue' => 'Corte vencido sin salida',
        'pending' => 'Pendiente',
        'missing_cutoff' => 'Sin hora de corte',
    ];

    public const TASK_QUEUE_STATES = [
        OperationalTask::PENDING => 'Sin asignar',
        'assigned' => 'Asignadas',
        OperationalTask::IN_PROGRESS => 'En curso',
        OperationalTask::PAUSED => 'Pausadas',
        OperationalTask::INCIDENT => 'Con incidencia',
    ];

    public function report(ExecutiveScope $scope): array
    {
        $ledger = $this->movements($scope);
        $totals = $this->volumes($ledger);
        $sites = (clone $ledger)
            ->leftJoin('clients as c', 'c.id', '=', 'm.client_id')->leftJoin('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->groupBy('m.client_id', 'm.warehouse_id', 'c.name', 'w.name')->orderBy('c.name')->orderBy('w.name')
            ->select(['m.client_id', 'm.warehouse_id', 'c.name as client_name', 'w.name as warehouse_name'])
            ->selectRaw($this->volumeSql(), $this->movementSources())->get();
        $trend = collect($scope->months())->map(function (string $month) use ($scope): array {
            $start = CarbonImmutable::parse($month.'-01', ExecutiveScope::TIMEZONE);
            $window = new ExecutiveScope($scope->clientId, $scope->warehouseId, $start, $start->addMonth());

            return ['month' => $month] + $this->volumes($this->movements($window, $scope->until));
        })->all();
        $tasks = $this->tasks($scope);
        $shipments = $this->shipments($scope);
        $incidents = $this->incidents($scope);
        $occupancy = $this->occupancy($scope);

        return compact('totals', 'sites', 'trend', 'tasks', 'shipments', 'incidents', 'occupancy');
    }

    /** Effective, externally sourced movement rows at the end of the selected window. */
    public function movements(ExecutiveScope $scope, ?CarbonImmutable $reversalUntil = null): Builder
    {
        $query = $scope->operation(DB::table('inventory_movements as m'), 'm.client_id', 'm.warehouse_id')
            ->whereIn('m.movement_type', [InventoryMovement::RECEIPT, InventoryMovement::DISPATCH])
            ->where('m.reconstruction_confidence', 'exact')
            ->whereNotExists(fn (Builder $reversal) => $reversal->selectRaw('1')->from('inventory_movements as r')
                ->whereColumn('r.reversal_of_id', 'm.id')->whereColumn('r.client_id', 'm.client_id')
                ->where('r.effective_at', '<', ($reversalUntil ?? $scope->until)->utc()->toDateTimeString()));

        return $scope->timestamps($query, 'm.effective_at');
    }

    private function volumeSql(): string
    {
        return "COALESCE(SUM(CASE WHEN m.movement_type = 'receipt' THEN m.units_delta ELSE 0 END), 0) as received_units,
            COALESCE(SUM(CASE WHEN m.movement_type = 'dispatch' THEN -m.units_delta ELSE 0 END), 0) as shipped_units,
            COUNT(DISTINCT CASE WHEN m.movement_type = 'receipt' AND m.source_type IN (?, 'goods_receipt') THEN m.source_id END) as receipts,
            COUNT(DISTINCT CASE WHEN m.movement_type = 'dispatch' AND m.source_type IN (?, 'goods_dispatch') THEN m.source_id END) as dispatches";
    }

    public function closedTasks(ExecutiveScope $scope): Builder
    {
        return $scope->timestamps(
            $scope->operation(DB::table('operational_tasks as t'), 't.client_id', 't.warehouse_id')
                ->where('t.status', OperationalTask::CLOSED),
            't.closed_at',
        );
    }

    public function openTasks(ExecutiveScope $scope): Builder
    {
        $tasks = $scope->operation(DB::table('operational_tasks as t'), 't.client_id', 't.warehouse_id')
            ->join('clients as c', 'c.id', '=', 't.client_id')
            ->join('warehouses as w', 'w.id', '=', 't.warehouse_id')
            ->where('c.active', true)->where('w.active', true)
            ->where(fn (Builder $compatible) => $compatible->whereNull('w.client_id')->orWhereColumn('w.client_id', 't.client_id'))
            ->whereIn('t.status', [OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED, OperationalTask::INCIDENT])
            ->select(['t.id', 't.kind', 't.created_at', 't.client_id', 't.warehouse_id', 'c.name as client_name', 'w.name as warehouse_name'])
            ->selectRaw("CASE WHEN t.status = ? AND t.assignee_id IS NOT NULL THEN 'assigned' ELSE t.status END as queue_state",
                [OperationalTask::PENDING]);

        return DB::query()->fromSub($tasks, 'q');
    }

    public function taskQueue(ExecutiveScope $scope): array
    {
        $at = CarbonImmutable::now(ExecutiveScope::TIMEZONE);
        $rows = $this->openTasks($scope)->select(['client_id', 'warehouse_id', 'client_name', 'warehouse_name', 'queue_state'])
            ->selectRaw('COUNT(*) as total')
            ->groupBy('client_id', 'warehouse_id', 'client_name', 'warehouse_name', 'queue_state')
            ->orderBy('client_name')->orderBy('warehouse_name')->orderBy('client_id')->orderBy('warehouse_id')->get();
        $empty = array_fill_keys(array_keys(self::TASK_QUEUE_STATES), 0);
        $counts = $empty;
        $sites = [];

        foreach ($rows as $row) {
            $key = $row->client_id.':'.$row->warehouse_id;
            $sites[$key] ??= [
                'client_id' => (int) $row->client_id, 'warehouse_id' => (int) $row->warehouse_id,
                'client_name' => $row->client_name, 'warehouse_name' => $row->warehouse_name, 'counts' => $empty, 'total' => 0,
            ];

            $count = (int) $row->total;
            $sites[$key]['counts'][$row->queue_state] = $count;
            $sites[$key]['total'] += $count;
            $counts[$row->queue_state] += $count;
        }

        return ['at' => $at, 'states' => self::TASK_QUEUE_STATES, 'counts' => $counts, 'total' => array_sum($counts), 'sites' => array_values($sites)];
    }

    public function shipmentOutcomes(ExecutiveScope $scope): Builder
    {
        $observedUntil = CarbonImmutable::now('UTC')->startOfSecond()->addSecond()->min($scope->until->utc())->toDateTimeString();

        return $scope->dates($this->manifestShipments($scope)->where('d.status', '<>', GoodsDispatch::STATUS_CANCELLED), 'm.departure_date')
            ->select(['m.id as reference', 'm.departure_date as date', 'm.cutoff_at as type'])
            ->selectRaw("CASE WHEN d.sent_at < ? THEN d.sent_at END as concept,
                CASE
                    WHEN m.cutoff_at IS NULL THEN 'missing_cutoff'
                    WHEN d.sent_at < ? AND d.sent_at <= m.cutoff_at THEN 'on_time'
                    WHEN d.sent_at < ? THEN 'late'
                    WHEN m.cutoff_at < ? THEN 'overdue'
                    ELSE 'pending'
                END as outcome", array_fill(0, 4, $observedUntil));
    }

    public function taskIncidents(ExecutiveScope $scope): Builder
    {
        return $scope->timestamps(
            $scope->operation(DB::table('operational_task_events as e')->join('operational_tasks as t', 't.id', '=', 'e.operational_task_id'),
                't.client_id', 't.warehouse_id')->where('e.action', 'incident'),
            'e.created_at',
        );
    }

    public function deliveryIncidents(ExecutiveScope $scope): Builder
    {
        return $scope->timestamps(
            $this->manifestShipments($scope)->join('dispatch_delivery_incidents as e', 'e.dispatch_manifest_shipment_id', '=', 's.id'),
            'e.created_at',
        );
    }

    private function manifestShipments(ExecutiveScope $scope): Builder
    {
        return $scope->operation(DB::table('dispatch_manifests as m')->join('dispatch_manifest_shipments as s', 's.dispatch_manifest_id', '=', 'm.id')
            ->join('goods_dispatches as d', fn ($join) => $join->on('d.id', '=', 's.goods_dispatch_id')->on('d.client_id', '=', 'm.client_id')),
            'm.client_id', 'm.warehouse_id');
    }

    public function movementTotals(ExecutiveScope $scope): array
    {
        return $this->volumes($this->movements($scope));
    }

    private function volumes(Builder $query): array
    {
        return array_map('intval', (array) (clone $query)->selectRaw($this->volumeSql(), $this->movementSources())->first());
    }

    private function movementSources(): array
    {
        return [(new GoodsReceipt)->getMorphClass(), (new GoodsDispatch)->getMorphClass()];
    }

    private function tasks(ExecutiveScope $scope): array
    {
        $rows = $this->closedTasks($scope)->select(['t.kind', 't.started_at', 't.closed_at'])->orderBy('t.id')->cursor();
        $groups = [];
        foreach ($rows as $task) {
            $kind = $task->kind;
            $groups[$kind] ??= ['kind' => $kind, 'count' => 0, 'measured' => 0, 'seconds' => 0];
            $groups[$kind]['count']++;
            if ($task->started_at !== null && $task->started_at <= $task->closed_at) {
                $groups[$kind]['measured']++;
                $groups[$kind]['seconds'] += CarbonImmutable::parse($task->closed_at, 'UTC')->getTimestamp()
                    - CarbonImmutable::parse($task->started_at, 'UTC')->getTimestamp();
            }
        }
        ksort($groups);

        return ['count' => array_sum(array_column($groups, 'count')), 'by_kind' => array_values($groups)];
    }

    private function shipments(ExecutiveScope $scope): array
    {
        $stats = DB::query()->fromSub($this->shipmentOutcomes($scope), 'shipments')
            ->selectRaw("COUNT(*) as scheduled,
                SUM(CASE WHEN outcome IN ('on_time', 'late') THEN 1 ELSE 0 END) as measured,
                SUM(CASE WHEN outcome = 'on_time' THEN 1 ELSE 0 END) as on_time,
                SUM(CASE WHEN outcome = 'overdue' THEN 1 ELSE 0 END) as overdue")->first();

        return array_map('intval', (array) $stats);
    }

    private function incidents(ExecutiveScope $scope): array
    {
        $taskIncidents = $this->taskIncidents($scope)->count();
        $deliveryIncidents = $this->deliveryIncidents($scope)->count();
        $discard = $scope->timestamps(
            $scope->operation(DB::table('return_lines as l')->join('return_cases as r', 'r.id', '=', 'l.return_case_id'), 'r.client_id', 'r.warehouse_id')
                ->where('r.state', 'closed')->where('l.classification', 'discard'),
            'r.closed_at',
        );
        $rows = $discard->count();

        return ['tasks' => $taskIncidents, 'delivery' => $deliveryIncidents,
            'discard_units' => $rows > 0 ? (int) $discard->sum('l.received_units') : null, 'discard_lines' => $rows];
    }

    public function locatedStock(ExecutiveScope $scope): Builder
    {
        return $scope->operation(DB::table('stock_pallets as p')->join('locations as l', 'l.id', '=', 'p.location_id'),
            'p.client_id', 'l.warehouse_id')->where('p.active', true)->where('p.quantity_units', '>', 0);
    }

    private function occupancy(ExecutiveScope $scope): array
    {
        $now = $this->locatedStock($scope)->selectRaw('COUNT(DISTINCT l.id) as locations,
                COALESCE(SUM(p.quantity_units), 0) as units')->first();
        $history = $scope->warehouseId === null
            ? $scope->dates($scope->client(DB::table('daily_operation_days as o'), 'o.client_id'), 'o.operation_date')->orderBy('o.operation_date')
                ->whereNotNull('o.expected_pallets_tomorrow')->groupBy('o.operation_date')
                ->selectRaw('o.operation_date as date, SUM(o.expected_pallets_tomorrow) as pallets, COUNT(DISTINCT o.client_id) as clients')->get()
            : collect();
        $monthEnd = $history->groupBy(fn ($day) => substr($day->date, 0, 7))->map(fn (Collection $days) => $days->last());

        return ['locations' => (int) $now->locations, 'units' => (int) $now->units, 'history' => $monthEnd->all()];
    }
}
