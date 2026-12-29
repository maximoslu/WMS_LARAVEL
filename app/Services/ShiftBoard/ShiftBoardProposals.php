<?php

namespace App\Services\ShiftBoard;

use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\OperationalTask;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\PickingReplenishments;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class ShiftBoardProposals
{
    public const TYPES = [
        'recepcion' => 'Recepción',
        'preparacion' => 'Preparación pendiente',
        'carga' => 'Carga',
        'expedicion' => 'Expedición',
        'recuento' => 'Recuento',
        'ubicacion' => 'Ubicación pendiente',
        'reposicion' => 'Reposición necesaria',
    ];

    public function __construct(
        private readonly TaskAccess $access,
        private readonly PreparationProposals $preparations,
        private readonly ReplenishmentProposals $replenishments,
    ) {}

    /** @param  array<string, int|string>  $filters */
    public function read(User $actor, array $filters): array
    {
        foreach (['client_id', 'warehouse_id'] as $scope) {
            if (isset($filters[$scope])) {
                $filters[$scope] = (int) $filters[$scope];
            }
        }
        $sources = $this->receipts()->unionAll($this->manifests())->unionAll($this->counts())->unionAll($this->unlocatedStock())
            ->unionAll($this->preparations->query());
        $types = self::TYPES;
        if (! PickingReplenishments::enabled()) {
            unset($types['reposicion']);
        }
        $replenishments = in_array($filters['type'] ?? null, [null, 'reposicion'], true) ? $this->replenishments->read($actor) : collect();
        if ($replenishments->isNotEmpty()) {
            $sources->unionAll($this->replenishments->query($replenishments->keys()->all()));
        }
        $visible = $this->access->withinScopes(DB::query()->fromSub($sources, 'proposal'), $actor, 'proposal')
            ->join('clients', 'clients.id', '=', 'proposal.client_id')
            ->join('warehouses', 'warehouses.id', '=', 'proposal.warehouse_id');
        $scopes = (clone $visible)->select('proposal.client_id', 'clients.name as client_name',
            'proposal.warehouse_id', 'warehouses.name as warehouse_name')->distinct()->get();
        $priorityCases = implode(' ', array_fill(0, count(self::TYPES), 'WHEN ? THEN ?'));
        $priorityOrder = [];
        foreach (array_keys(self::TYPES) as $type) {
            $priority = config("shift_board.proposal_priorities.$type", 0);
            $priorityOrder[] = $type;
            $priorityOrder[] = is_int($priority) ? $priority : 0;
        }

        return [
            'filters' => $filters,
            'types' => $types,
            'canOpenStockRelocation' => $actor->isSuperAdmin() && $actor->client_id === null,
            'clients' => $scopes->sortBy('client_name', SORT_NATURAL | SORT_FLAG_CASE)->pluck('client_name', 'client_id'),
            'warehouses' => $scopes->sortBy('warehouse_name', SORT_NATURAL | SORT_FLAG_CASE)->pluck('warehouse_name', 'warehouse_id'),
            'proposals' => $visible->where(collect($filters)->mapWithKeys(fn ($value, $key) => ["proposal.$key" => $value])->all())
                ->select('proposal.*', 'clients.name as client_name', 'warehouses.name as warehouse_name')
                ->orderByRaw("CASE proposal.type $priorityCases ELSE 0 END", $priorityOrder)
                ->orderByRaw('CASE WHEN proposal.reference_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('proposal.reference_date')->orderBy('proposal.type')->orderBy('proposal.source_id')
                ->orderBy('proposal.warehouse_id')->simplePaginate(30)->withQueryString()->through(function ($proposal) use ($replenishments) {
                    if ($proposal->type === 'reposicion') {
                        $proposal->replenishment = $replenishments->get($proposal->source_id);
                    }

                    return $proposal;
                }),
        ];
    }

    private function receipts(): Builder
    {
        return DB::table('goods_receipts as receipt')
            ->join('inbound_notices as notice', fn (JoinClause $join) => $join
                ->on('notice.id', '=', 'receipt.inbound_notice_id')->on('notice.client_id', '=', 'receipt.client_id'))
            ->whereIn('receipt.status', [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW])
            ->whereNull('receipt.stock_applied_at')
            ->whereExists(fn (Builder $lines) => $lines->selectRaw('1')->from('goods_receipt_lines')
                ->whereColumn('goods_receipt_id', 'receipt.id'))
            ->whereNotExists(fn (Builder $tasks) => $tasks->selectRaw('1')->from('operational_tasks as task')
                ->where('task.source_type', 'receipt')->whereColumn('task.source_id', 'receipt.id')
                ->whereColumn('task.client_id', 'receipt.client_id')->whereColumn('task.warehouse_id', 'notice.warehouse_id')
                ->where('task.status', '<>', OperationalTask::CLOSED))
            ->select('receipt.id as source_id', 'receipt.client_id', 'notice.warehouse_id', 'receipt.receipt_number as reference')
            ->selectRaw("'recepcion' as type, COALESCE(notice.expected_on, receipt.received_at) as reference_date, NULL as item_id, NULL as lot, NULL as quantity_units");
    }

    private function manifests(): Builder
    {
        return DB::table('dispatch_manifests as manifest')
            ->whereExists(fn (Builder $shipments) => $shipments->selectRaw('1')->from('dispatch_manifest_shipments as shipment')
                ->join('goods_dispatches as dispatch', 'dispatch.id', '=', 'shipment.goods_dispatch_id')
                ->whereColumn('shipment.dispatch_manifest_id', 'manifest.id')
                ->whereColumn('dispatch.client_id', 'manifest.client_id')
                ->where('dispatch.status', GoodsDispatch::STATUS_PREPARING))
            ->select('manifest.id as source_id', 'manifest.client_id', 'manifest.warehouse_id', 'manifest.vehicle_plate as reference')
            ->selectRaw("CASE WHEN manifest.signed_at IS NULL THEN 'carga' ELSE 'expedicion' END as type, manifest.departure_date as reference_date, NULL as item_id, NULL as lot, NULL as quantity_units");
    }

    private function counts(): Builder
    {
        return DB::table('stock_inventory_sessions as inventory')
            ->join('stock_inventory_locations as counted', fn (JoinClause $join) => $join
                ->on('counted.stock_inventory_session_id', '=', 'inventory.id')->on('counted.client_id', '=', 'inventory.client_id'))
            ->where('inventory.mode', StockInventorySession::MODE_BLIND)
            ->where('inventory.status', StockInventorySession::STATUS_IN_PROGRESS)
            ->whereNotNull('counted.warehouse_id')
            ->whereNotExists(fn (Builder $locations) => $locations->selectRaw('1')->from('stock_inventory_locations as other')
                ->whereColumn('other.stock_inventory_session_id', 'inventory.id')
                ->where(fn (Builder $outside) => $outside->whereNull('other.warehouse_id')->orWhereNull('other.client_id')
                    ->orWhereColumn('other.client_id', '<>', 'inventory.client_id')
                    ->orWhereColumn('other.warehouse_id', '<>', 'counted.warehouse_id')))
            ->whereExists(fn (Builder $lines) => $lines->selectRaw('1')->from('stock_inventory_count_lines as line')
                ->whereColumn('line.stock_inventory_session_id', 'inventory.id')
                ->whereColumn('line.stock_inventory_location_id', 'counted.id')
                ->whereIn('line.state', ['first', 'second', 'review', 'stale']))
            ->select('inventory.id as source_id', 'inventory.client_id', 'counted.warehouse_id')
            ->selectRaw("NULL as reference, 'recuento' as type, NULL as reference_date, NULL as item_id, NULL as lot, NULL as quantity_units")
            ->distinct();
    }

    private function unlocatedStock(): Builder
    {
        $batches = StockPallet::query()->withPhysicalStock()->withoutLocation()
            ->whereNotNull('unlocated_warehouse_id')
            ->where('status', StockPallet::STATUS_AVAILABLE)
            ->where('quantity_units', '>=', 0)
            ->whereNotIn('stock_category', [StockPallet::CATEGORY_BLOCKED, StockPallet::CATEGORY_OBSOLETE])
            ->select('id', 'client_id', 'unlocated_warehouse_id', 'item_id', 'lot', 'quantity_units');

        return DB::query()->fromSub($batches, 'batch')
            ->join('items as item', fn (JoinClause $join) => $join
                ->on('item.id', '=', 'batch.item_id')->on('item.client_id', '=', 'batch.client_id'))
            ->where('item.active', true)->where('item.status', Item::STATUS_ACTIVE)
            ->whereNotIn('item.stock_category', [Item::CATEGORY_BLOCKED, Item::CATEGORY_OBSOLETE])
            ->select('batch.id as source_id', 'batch.client_id', 'batch.unlocated_warehouse_id as warehouse_id', 'item.sku as reference')
            ->selectRaw("'ubicacion' as type, NULL as reference_date")
            ->addSelect('batch.item_id', 'batch.lot', 'batch.quantity_units');
    }
}
