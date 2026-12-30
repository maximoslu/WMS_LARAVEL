<?php

namespace App\Services\Stock;

use App\Models\InventoryMovement;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PickingExceptions
{
    public const FILTERS = [
        'all' => 'Todas',
        'shortage' => 'Faltantes',
        'blocked' => 'Bloqueos de preparación',
        'receipt' => 'Entradas por vincular',
        'origin' => 'Origen ambiguo',
    ];

    public function forScope(int $client, int $warehouse, string $kind): Paginator
    {
        $sources = [
            'shortage' => $this->shortages($client, $warehouse),
            'blocked' => $this->blockedRuns($client, $warehouse),
        ];
        if (OrderProcesses::enabled()) {
            $sources['receipt'] = $this->awaitingEntry($client, $warehouse);
            $sources['origin'] = $this->ambiguousOrigins($client, $warehouse);
        }

        if ($kind !== 'all') {
            $sources = array_intersect_key($sources, [$kind => true]);
        }
        $query = array_shift($sources);
        if ($query === null) {
            $query = $this->shortages($client, $warehouse)->whereRaw('1 = 0');
        }
        foreach ($sources as $source) {
            $query->unionAll($source);
        }

        return DB::query()->fromSub($query, 'picking_exceptions')
            ->orderByDesc('reported_at')->orderBy('kind')->orderByDesc('entry_id')
            ->simplePaginate(25)->withQueryString();
    }

    private function shortages(int $client, int $warehouse): Builder
    {
        return $this->shortageRows()
            ->where('shortage.client_id', $client)->where('shortage.warehouse_id', $warehouse)
            ->whereNull('shortage.reconciled_at')
            ->selectRaw('? as kind, shortage.id as entry_id, demand.id as order_id, task.id as task_id,
                shortage.created_at as reported_at, shortage.reason as reason, item.sku as sku,
                shortage.missing_units as units, shortage.reference as evidence, null as task_status, null as physical', ['shortage']);
    }

    public function shortageRows(): Builder
    {
        return DB::table('guided_picking_shortages as shortage')
            ->join('guided_picking_lines as pick', 'pick.id', '=', 'shortage.guided_picking_line_id')
            ->join('guided_pickings as run', 'run.id', '=', 'pick.guided_picking_id')
            ->join('operational_tasks as task', 'task.id', '=', 'run.operational_task_id')
            ->join('merchandise_requests as demand', 'demand.id', '=', 'run.merchandise_request_id')
            ->join('merchandise_request_lines as line', 'line.id', '=', 'shortage.order_line_id')
            ->join('items as item', 'item.id', '=', 'line.item_id')
            ->where('task.source_type', GuidedPicking::SOURCE)
            ->whereColumn('task.client_id', 'shortage.client_id')->whereColumn('task.warehouse_id', 'shortage.warehouse_id')
            ->whereColumn('demand.client_id', 'shortage.client_id')->whereColumn('item.client_id', 'shortage.client_id')
            ->whereColumn('demand.id', 'shortage.order_id')->whereColumn('line.merchandise_request_id', 'demand.id')
            ->whereColumn('line.id', 'pick.merchandise_request_line_id')->where('shortage.missing_units', '>', 0);
    }

    private function blockedRuns(int $client, int $warehouse): Builder
    {
        $physical = DB::table('operational_task_steps as step')->selectRaw('1')
            ->whereColumn('step.operational_task_id', 'task.id')->where('step.kind', 'physical')
            ->where('step.status', OperationalTask::IN_PROGRESS)->limit(1);
        $reason = DB::table('operational_task_events as event')->select('event.reason')
            ->whereColumn('event.operational_task_id', 'task.id')->whereColumn('event.new_status', 'task.status')
            ->whereIn('event.action', ['pause', 'incident', 'resolve', 'reassign', 'reconcile_step'])->whereNotNull('event.reason')
            ->latest('event.id')->limit(1);

        return DB::table('operational_tasks as task')
            ->join('guided_pickings as run', 'run.operational_task_id', '=', 'task.id')
            ->join('merchandise_requests as demand', 'demand.id', '=', 'run.merchandise_request_id')
            ->where('task.client_id', $client)->where('task.warehouse_id', $warehouse)->where('task.source_type', GuidedPicking::SOURCE)
            ->where('demand.client_id', $client)->whereNull('run.cancelled_at')
            ->where(fn (Builder $states) => $states->whereIn('task.status', [OperationalTask::PAUSED, OperationalTask::INCIDENT])
                ->orWhere(fn (Builder $interrupted) => $interrupted->where('task.status', OperationalTask::IN_PROGRESS)
                    ->where(fn (Builder $lease) => $lease->whereNull('task.assignment_id')->orWhereNull('task.assignment_expires_at')
                        ->orWhere('task.assignment_expires_at', '<=', now()))
                    ->whereExists(clone $physical)))
            ->selectRaw('? as kind, task.id as entry_id, demand.id as order_id, task.id as task_id, task.updated_at as reported_at', ['blocked'])
            ->selectSub($reason, 'reason')
            ->selectRaw('null as sku, null as units, null as evidence, task.status as task_status')
            ->selectSub($physical, 'physical');
    }

    private function awaitingEntry(int $client, int $warehouse): Builder
    {
        return $this->crossDockOrders($client, $warehouse)
            ->whereIn('demand.status', [MerchandiseRequest::STATUS_PENDING, MerchandiseRequest::STATUS_PARTIALLY_FULFILLED])
            ->whereExists(fn (Builder $lines) => $lines->from('merchandise_request_lines as line')->selectRaw('1')
                ->whereColumn('line.merchandise_request_id', 'demand.id'))
            ->whereNotExists(fn (Builder $runs) => $runs->from('guided_pickings as run')
                ->join('operational_tasks as task', 'task.id', '=', 'run.operational_task_id')->selectRaw('1')
                ->whereColumn('run.merchandise_request_id', 'demand.id')->whereNull('run.cancelled_at')
                ->where('task.client_id', $client)->where('task.warehouse_id', $warehouse)->where('task.source_type', GuidedPicking::SOURCE)
                ->where(fn (Builder $working) => $working->whereNull('run.handed_off_at')
                    ->orWhere(fn (Builder $shipping) => $shipping
                        ->whereExists(fn (Builder $picked) => $picked->from('guided_picking_lines as pick')->selectRaw('1')
                            ->whereColumn('pick.guided_picking_id', 'run.id')->where('pick.picked_units', '>', 0))
                        ->whereNotExists(fn (Builder $shipped) => $shipped->from('goods_dispatches as dispatch')->selectRaw('1')
                            ->whereColumn('dispatch.id', 'run.goods_dispatch_id')->whereNotNull('dispatch.stock_applied_at')))))
            ->whereNotExists(fn (Builder $links) => $links->from('cross_dock_links as link')->selectRaw('1')
                ->join('stock_reservations as reserve', 'reserve.id', '=', 'link.stock_reservation_id')
                ->join('inventory_movements as entry', 'entry.id', '=', 'link.receipt_movement_id')
                ->whereColumn('reserve.merchandise_request_id', 'demand.id')->where('reserve.client_id', $client)
                ->where('entry.client_id', $client)->where('entry.to_warehouse_id', $warehouse)->where('reserve.remaining_units', '>', 0))
            ->selectRaw('? as kind, demand.id as entry_id, demand.id as order_id, null as task_id, demand.updated_at as reported_at,
                null as reason, null as sku, null as units, null as evidence, null as task_status, null as physical', ['receipt']);
    }

    private function ambiguousOrigins(int $client, int $warehouse): Builder
    {
        return $this->crossDockOrders($client, $warehouse)
            ->join('merchandise_request_lines as line', 'line.merchandise_request_id', '=', 'demand.id')
            ->join('items as item', 'item.id', '=', 'line.item_id')
            ->join('cross_dock_links as link', 'link.merchandise_request_line_id', '=', 'line.id')
            ->join('stock_reservations as reserve', 'reserve.id', '=', 'link.stock_reservation_id')
            ->join('inventory_movements as entry', 'entry.id', '=', 'link.receipt_movement_id')
            ->join('logistic_units as unit', 'unit.id', '=', 'reserve.logistic_unit_id')
            ->join('stock_pallets as batch', 'batch.id', '=', 'reserve.stock_pallet_id')
            ->join('locations as location', 'location.id', '=', 'batch.location_id')
            ->whereColumn('reserve.merchandise_request_id', 'demand.id')->whereColumn('reserve.merchandise_request_line_id', 'line.id')
            ->where('reserve.client_id', $client)->where('reserve.remaining_units', '>', 0)
            ->where('entry.client_id', $client)->where('entry.to_warehouse_id', $warehouse)->where('entry.movement_type', InventoryMovement::RECEIPT)
            ->where('unit.client_id', $client)->whereColumn('unit.stock_pallet_id', 'reserve.stock_pallet_id')->where('unit.status', LogisticUnit::ACTIVE)
            ->where('batch.client_id', $client)->where('item.client_id', $client)->where('location.warehouse_id', $warehouse)
            // Only a recorded serial origin can prove that a linked label mixes receipts.
            ->whereExists(fn (Builder $history) => $history->from('logistic_unit_events as event')->selectRaw('1')
                ->whereColumn('event.logistic_unit_id', 'unit.id')->where('event.event', 'registrada')
                ->where('event.detail->receipt_scope', 'serials')->whereJsonLength('event.detail->receipt_ids', '>', 1))
            ->selectRaw('? as kind, link.id as entry_id, demand.id as order_id', ['origin'])
            ->selectSub(DB::table('guided_picking_lines as pick')->select('task.id')
                ->join('guided_pickings as run', 'run.id', '=', 'pick.guided_picking_id')
                ->join('operational_tasks as task', 'task.id', '=', 'run.operational_task_id')
                ->whereColumn('pick.stock_reservation_id', 'reserve.id')->whereColumn('run.merchandise_request_id', 'demand.id')
                ->where('task.client_id', $client)->where('task.warehouse_id', $warehouse)->where('task.source_type', GuidedPicking::SOURCE)
                ->whereNull('run.cancelled_at')->latest('run.id')->limit(1), 'task_id')
            ->selectRaw('link.created_at as reported_at, null as reason, item.sku as sku,
                reserve.remaining_units as units, unit.code as evidence, null as task_status, null as physical');
    }

    private function crossDockOrders(int $client, int $warehouse): Builder
    {
        return DB::table('merchandise_requests as demand')
            ->join('order_process_assignments as assignment', 'assignment.merchandise_request_id', '=', 'demand.id')
            ->join('order_process_versions as process', 'process.id', '=', 'assignment.order_process_version_id')
            ->where('demand.client_id', $client)->where('process.client_id', $client)->where('process.warehouse_id', $warehouse)
            ->where('process.template', 'crossdock')->whereNull('demand.remainder_closed_at')
            ->whereNotIn('demand.status', [MerchandiseRequest::STATUS_DRAFT, MerchandiseRequest::STATUS_CANCELLED, MerchandiseRequest::STATUS_SENT]);
    }
}
