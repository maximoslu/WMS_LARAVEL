<?php

namespace App\Services\ShiftBoard;

use App\Models\GoodsDispatch;
use App\Models\Item;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\Stock\GuidedPicking;
use App\Support\Stock\ShelfLife;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class PreparationProposals
{
    public function query(): Builder
    {
        $reservations = StockReservation::query()->active()
            ->where(fn ($holds) => $holds->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        $heldInBatch = StockReservation::query()->active()->whereColumn('stock_pallet_id', 'batch.id')
            ->selectRaw('SUM(remaining_units)');

        $located = DB::query()->fromSub($reservations, 'hold')
            ->join('merchandise_requests as request', 'request.id', '=', 'hold.merchandise_request_id')
            ->join('clients as owner', 'owner.id', '=', 'request.client_id')
            ->whereNotNull('owner.stock_reservations_enabled_at')->where('owner.allow_unit_stock_deficit', false)
            ->whereNull('request.remainder_closed_at')
            ->where(fn (Builder $states) => $states
                ->where(fn (Builder $initial) => $initial->whereIn('request.status', GuidedPicking::pendingStates())
                    ->whereNotExists($this->dispatches()->where('dispatch.status', '<>', GoodsDispatch::STATUS_CANCELLED)))
                ->orWhere(fn (Builder $partial) => $partial->where('request.status', MerchandiseRequest::STATUS_PARTIALLY_FULFILLED)
                    ->whereExists($this->dispatches()->whereColumn('dispatch.client_id', 'request.client_id')
                        ->whereIn('dispatch.status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
                        ->whereNotNull('dispatch.stock_applied_at'))
                    ->whereNotExists($this->dispatches()->whereIn('dispatch.status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING]))))
            ->whereNotExists(fn (Builder $run) => $run->selectRaw('1')->from('guided_pickings')
                ->whereColumn('merchandise_request_id', 'request.id')->whereNull('cancelled_at'))
            ->whereNotExists(fn (Builder $process) => $process->selectRaw('1')->from('order_process_assignments')
                ->whereColumn('merchandise_request_id', 'request.id'))
            ->leftJoin('merchandise_request_lines as line', fn (JoinClause $join) => $join
                ->on('line.id', '=', 'hold.merchandise_request_line_id')->on('line.merchandise_request_id', '=', 'request.id'))
            ->leftJoin('stock_pallets as batch', fn (JoinClause $join) => $join
                ->on('batch.id', '=', 'hold.stock_pallet_id')->on('batch.client_id', '=', 'request.client_id')
                ->on('hold.client_id', '=', 'request.client_id')->on('batch.item_id', '=', 'line.item_id')
                ->where(fn (JoinClause $pinned) => $pinned->whereNull('line.stock_pallet_id')->orWhereColumn('line.stock_pallet_id', 'batch.id'))
                ->where('batch.active', true)->where('batch.status', StockPallet::STATUS_AVAILABLE)
                ->whereNotIn('batch.stock_category', [StockPallet::CATEGORY_BLOCKED, StockPallet::CATEGORY_OBSOLETE])
                ->where('batch.quantity_units', '>=', $heldInBatch)
                ->where(fn (JoinClause $expiry) => $expiry->whereNull('batch.shelf_life->expiry')
                    ->orWhere('batch.shelf_life->expiry', ShelfLife::UNKNOWN)->orWhere('batch.shelf_life->expiry', '>=', today()->toDateString())))
            ->leftJoin('items as item', fn (JoinClause $join) => $join
                ->on('item.id', '=', 'batch.item_id')->on('item.client_id', '=', 'request.client_id')
                ->where('item.active', true)->where('item.status', Item::STATUS_ACTIVE)
                ->whereNotIn('item.stock_category', [Item::CATEGORY_BLOCKED, Item::CATEGORY_OBSOLETE]))
            ->leftJoin('logistic_units as unit', fn (JoinClause $join) => $join
                ->on('unit.id', '=', 'hold.logistic_unit_id')->on('unit.stock_pallet_id', '=', 'batch.id')
                ->on('unit.client_id', '=', 'request.client_id')->where('unit.status', LogisticUnit::ACTIVE))
            ->leftJoin('locations as location', fn (JoinClause $join) => $join
                ->on('location.id', '=', 'batch.location_id')->where('location.active', true)->whereNotNull('item.id')
                ->where(fn (JoinClause $identified) => $identified->whereNull('hold.logistic_unit_id')->orWhereNotNull('unit.id'))
                ->whereNotIn('location.id', DB::table('pilot_location_write_guards')->select('location_id'))
                ->whereNotExists($this->dispatches()->join('goods_dispatch_lines as served', 'served.goods_dispatch_id', '=', 'dispatch.id')
                    ->whereColumn('served.source_request_line_id', 'line.id')->whereColumn('dispatch.client_id', 'request.client_id')
                    ->where('dispatch.status', '<>', GoodsDispatch::STATUS_CANCELLED)->whereNotNull('dispatch.stock_applied_at')))
            ->leftJoin('warehouses as site', fn (JoinClause $join) => $join
                ->on('site.id', '=', 'location.warehouse_id')->where('site.active', true)
                ->where(fn (JoinClause $compatible) => $compatible->whereNull('site.client_id')->orWhereColumn('site.client_id', 'request.client_id')))
            ->groupBy('request.id', 'request.client_id', 'request.requested_date')
            ->havingRaw('COUNT(site.id) = COUNT(*) AND COUNT(DISTINCT site.id) = 1')
            ->select('request.id as source_id', 'request.client_id', 'request.requested_date as reference_date')
            ->selectRaw('MIN(site.id) as warehouse_id, SUM(hold.remaining_units) as quantity_units');

        return DB::query()->fromSub($located, 'reserved')
            ->whereNotExists(fn (Builder $tasks) => $tasks->selectRaw('1')->from('operational_tasks as task')
                ->where('task.kind', 'preparacion')->where('task.source_type', GuidedPicking::SOURCE)
                ->whereColumn('task.source_id', 'reserved.source_id')->whereColumn('task.client_id', 'reserved.client_id')
                ->whereColumn('task.warehouse_id', 'reserved.warehouse_id')->where('task.status', '<>', OperationalTask::CLOSED))
            ->select('reserved.source_id', 'reserved.client_id', 'reserved.warehouse_id')
            ->selectRaw("NULL as reference, 'preparacion' as type, reserved.reference_date, NULL as item_id, NULL as lot, reserved.quantity_units");
    }

    private function dispatches(): Builder
    {
        return DB::table('goods_dispatches as dispatch')->selectRaw('1')->whereColumn('dispatch.merchandise_request_id', 'request.id');
    }
}
