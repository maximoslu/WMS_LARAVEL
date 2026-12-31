<?php

namespace App\Services\Mobile;

use App\Models\GoodsReceipt;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Stock\LotNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class MobileReceiptQuarantineReader
{
    public function __construct(private readonly TaskAccess $access) {}

    public function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.receipt_quarantine_read') === true;
    }

    /** @param Builder<GoodsReceipt> $receipts */
    public function scopes(User $actor, Builder $receipts): array
    {
        return $this->visible($actor, $receipts)
            ->join('clients as company', 'company.id', '=', 'holds.client_id')
            ->join('warehouses as site', 'site.id', '=', 'holds.warehouse_id')
            ->select(['holds.client_id', 'holds.warehouse_id', 'company.name as client_name', 'site.name as warehouse_name'])
            ->distinct()->orderBy('holds.client_id')->orderBy('holds.warehouse_id')->limit(100)->get()
            ->map(fn (object $scope): array => [
                'clientId' => (string) $scope->client_id, 'clientName' => $scope->client_name,
                'warehouseId' => (string) $scope->warehouse_id, 'warehouseName' => $scope->warehouse_name,
            ])->all();
    }

    /** @param Builder<GoodsReceipt> $receipts */
    public function heldCases(User $actor, Builder $receipts): Query
    {
        return $this->visible($actor, $receipts)->where('holds.status', ReceiptQuarantineCase::HELD);
    }

    /** @param Builder<GoodsReceipt> $receipts */
    public function page(User $actor, Builder $receipts, int $clientId, int $warehouseId, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $receipts, $clientId, $warehouseId, $page, $limit): array {
            abort_unless($this->access->allows($actor, $clientId, $warehouseId), 404);
            $visible = $this->visible($actor, $receipts)->where('holds.client_id', $clientId)->where('holds.warehouse_id', $warehouseId);
            $totals = (clone $visible)->select('status')->selectRaw('COUNT(*) as cases, SUM(quantity_units) as units')
                ->groupBy('status')->get()->keyBy('status');
            $rows = $visible->orderByDesc('recorded_at')->orderByDesc('id')->simplePaginate($limit, page: $page);
            $pending = $totals->get(ReceiptQuarantineCase::PENDING);
            $held = $totals->get(ReceiptQuarantineCase::HELD);

            return [
                'clientId' => (string) $clientId, 'warehouseId' => (string) $warehouseId,
                'totals' => [
                    'pendingCases' => (int) ($pending->cases ?? 0), 'pendingUnits' => (int) ($pending->units ?? 0),
                    'heldCases' => (int) ($held->cases ?? 0), 'heldUnits' => (int) ($held->units ?? 0),
                ],
                'items' => $rows->getCollection()->map(fn (object $row): array => [
                    'id' => (string) $row->id, 'receiptId' => 'entrada-'.$row->receipt_id, 'receiptReference' => $row->receipt_reference,
                    'lineId' => (string) $row->line_id, 'sku' => $row->sku, 'lot' => $row->lot === LotNormalizer::NO_LOT ? null : $row->lot,
                    'location' => $row->location, 'units' => (int) $row->quantity_units, 'state' => $row->status,
                    'recordedAt' => CarbonImmutable::parse($row->recorded_at, 'UTC')->toIso8601ZuluString(),
                    'heldAt' => $row->held_at === null ? null : CarbonImmutable::parse($row->held_at, 'UTC')->toIso8601ZuluString(),
                ])->all(),
                'page' => $page, 'nextPage' => $rows->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    /** @param Builder<GoodsReceipt> $receipts */
    private function visible(User $actor, Builder $receipts): Query
    {
        $open = DB::table('receipt_quarantine_cases as quarantine')
            ->join('goods_receipts as receipt', 'receipt.id', '=', 'quarantine.goods_receipt_id')
            ->join('goods_receipt_lines as line', function (JoinClause $join): void {
                $join->on('line.id', '=', 'quarantine.goods_receipt_line_id')->on('line.goods_receipt_id', '=', 'receipt.id');
            })
            ->leftJoin('inbound_notices as notice', 'notice.id', '=', 'receipt.inbound_notice_id')
            ->leftJoin('items as article', 'article.id', '=', 'line.item_id')
            ->leftJoin('locations as expected_location', 'expected_location.id', '=', 'line.location_id')
            ->leftJoin('stock_pallets as batch', 'batch.id', '=', 'quarantine.stock_pallet_id')
            ->leftJoin('locations as booked_location', 'booked_location.id', '=', 'batch.location_id')
            ->whereIn('receipt.id', $receipts->whereDoesntHave('returnLine')->select('goods_receipts.id'))
            ->where(fn (Query $row) => $row->whereNull('line.item_id')->orWhereColumn('article.client_id', 'receipt.client_id'))
            ->where(fn (Query $row) => $row
                ->where(fn (Query $legacy) => $legacy->whereNull('receipt.inbound_notice_id')
                    ->whereColumn('expected_location.warehouse_id', 'quarantine.warehouse_id'))
                ->orWhere(fn (Query $linked) => $linked->whereColumn('notice.client_id', 'receipt.client_id')
                    ->whereColumn('notice.warehouse_id', 'quarantine.warehouse_id')))
            ->where('quarantine.quantity_units', '>', 0)->whereColumn('quarantine.quantity_units', 'line.quantity_units')
            ->whereNotNull('quarantine.created_at')
            ->where(fn (Query $case) => $case->where($this->pending(...))->orWhere($this->held(...)))
            ->select([
                'quarantine.id', 'quarantine.status', 'quarantine.warehouse_id', 'quarantine.quantity_units',
                'quarantine.created_at as recorded_at', 'quarantine.held_at', 'receipt.client_id', 'receipt.id as receipt_id',
                'receipt.receipt_number as receipt_reference', 'line.id as line_id',
            ])
            ->selectRaw('COALESCE(article.sku, line.sku) as sku')
            ->selectRaw('CASE WHEN quarantine.status = ? THEN batch.lot ELSE line.lot END as lot', [ReceiptQuarantineCase::HELD])
            ->selectRaw('CASE WHEN quarantine.status = ? THEN booked_location.code ELSE expected_location.code END as location', [ReceiptQuarantineCase::HELD]);

        return $this->access->withinScopes(DB::query()->fromSub($open, 'holds'), $actor, 'holds');
    }

    private function pending(Query $row): void
    {
        $row->where('quarantine.status', ReceiptQuarantineCase::PENDING)->whereIn('receipt.status', ReceiptQuarantine::PENDING_RECEIPT_STATES)
            ->whereNull('receipt.stock_applied_at')->whereNull('quarantine.stock_pallet_id')->whereNull('quarantine.held_at')
            ->where(fn (Query $location) => $location->whereNull('line.location_id')
                ->orWhereColumn('expected_location.warehouse_id', 'quarantine.warehouse_id'))
            ->where(fn (Query $unlocated) => $unlocated->whereNull('line.unlocated_warehouse_id')
                ->orWhereColumn('line.unlocated_warehouse_id', 'quarantine.warehouse_id'));
    }

    private function held(Query $row): void
    {
        $caseMarker = DB::getDriverName() === 'sqlite' ? '? || quarantine.id' : 'concat(?, quarantine.id)';
        $row->where('quarantine.status', ReceiptQuarantineCase::HELD)->where('receipt.status', GoodsReceipt::STATUS_CONFIRMED)
            ->whereNotNull('receipt.stock_applied_at')->whereNotNull('quarantine.held_at')
            ->where('batch.active', true)->where('batch.status', StockPallet::STATUS_BLOCKED)
            ->whereColumn('batch.goods_receipt_id', 'receipt.id')->whereColumn('batch.client_id', 'receipt.client_id')
            ->whereColumn('batch.item_id', 'line.item_id')->whereColumn('batch.quantity_units', 'quarantine.quantity_units')
            ->whereRaw('batch.blocked_reason = ('.$caseMarker.')', [ReceiptQuarantineCase::BATCH_MARKER])
            ->where(fn (Query $location) => $location->whereColumn('booked_location.warehouse_id', 'quarantine.warehouse_id')
                ->orWhere(fn (Query $unlocated) => $unlocated->whereNull('batch.location_id')
                    ->where(fn (Query $warehouse) => $warehouse->whereNull('batch.unlocated_warehouse_id')
                        ->orWhereColumn('batch.unlocated_warehouse_id', 'quarantine.warehouse_id'))));
    }
}
