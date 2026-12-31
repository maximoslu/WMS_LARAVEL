<?php

namespace App\Services\OperationalTasks;

use App\Models\GoodsReceipt;
use App\Models\OperationalTask;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class ReceiptTaskOrigins
{
    public function pending(bool $currentRead = false, ?int $existingTaskId = null): Builder
    {
        return DB::table('goods_receipts as receipt')
            ->join('inbound_notices as notice', fn (JoinClause $join) => $join
                ->on('notice.id', '=', 'receipt.inbound_notice_id')->on('notice.client_id', '=', 'receipt.client_id'))
            ->whereIn('receipt.status', [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW])
            ->whereNull('receipt.stock_applied_at')
            ->whereExists(fn (Builder $lines) => $lines->selectRaw('1')->from('goods_receipt_lines')
                ->whereColumn('goods_receipt_id', 'receipt.id')->when($currentRead, fn (Builder $lines) => $lines->sharedLock()))
            ->whereNotExists(fn (Builder $tasks) => $tasks->selectRaw('1')->from('operational_tasks as task')
                ->where('task.source_type', 'receipt')->whereColumn('task.source_id', 'receipt.id')
                ->whereColumn('task.client_id', 'receipt.client_id')->whereColumn('task.warehouse_id', 'notice.warehouse_id')
                ->where('task.status', '<>', OperationalTask::CLOSED)
                ->when($existingTaskId !== null, fn (Builder $tasks) => $tasks->where('task.id', '<>', $existingTaskId))
                ->when($currentRead, fn (Builder $tasks) => $tasks->sharedLock()));
    }

    public function documentary(int $clientId, int $warehouseId, bool $currentRead = false, ?int $existingTaskId = null): Builder
    {
        return $this->pending($currentRead, $existingTaskId)
            ->where('receipt.client_id', $clientId)->where('notice.warehouse_id', $warehouseId)
            ->whereNotExists(fn (Builder $lines) => $lines->selectRaw('1')->from('goods_receipt_lines as line')
                ->leftJoin('locations as destination', fn (JoinClause $join) => $join->on('destination.id', '=', 'line.location_id'))
                ->whereColumn('line.goods_receipt_id', 'receipt.id')
                ->where(fn (Builder $outside) => $outside->where('line.unlocated_warehouse_id', '<>', $warehouseId)
                    ->orWhere('destination.warehouse_id', '<>', $warehouseId))
                ->when($currentRead, fn (Builder $lines) => $lines->sharedLock()));
    }
}
