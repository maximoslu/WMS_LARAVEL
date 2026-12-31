<?php

namespace App\Services\ShiftBoard;

use App\Models\GoodsDispatch;
use App\Models\Item;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\OperationalTasks\ReceiptTaskOrigins;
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
        private readonly ReceiptTaskOrigins $receiptOrigins,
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
        $type = $filters['type'] ?? null;
        $replenishments = in_array($type, [null, 'reposicion'], true) ? $this->replenishments->read($actor) : collect();
        $visible = $this->visible($actor, $replenishments->keys()->all())
            ->join('clients', 'clients.id', '=', 'proposal.client_id')
            ->join('warehouses', 'warehouses.id', '=', 'proposal.warehouse_id');
        $scopes = (clone $visible)->select('proposal.client_id', 'clients.name as client_name',
            'proposal.warehouse_id', 'warehouses.name as warehouse_name')->distinct()->get();
        $types = self::TYPES;
        if (! PickingReplenishments::enabled()) {
            unset($types['reposicion']);
        }

        $matching = $visible->where(collect($filters)->mapWithKeys(fn ($value, $key) => ["proposal.$key" => $value])->all())
            ->select('proposal.*', 'clients.name as client_name', 'warehouses.name as warehouse_name');

        return [
            'filters' => $filters,
            'types' => $types,
            'canOpenStockRelocation' => $actor->isSuperAdmin() && $actor->client_id === null,
            'clients' => $scopes->sortBy('client_name', SORT_NATURAL | SORT_FLAG_CASE)->pluck('client_name', 'client_id'),
            'warehouses' => $scopes->sortBy('warehouse_name', SORT_NATURAL | SORT_FLAG_CASE)->pluck('warehouse_name', 'warehouse_id'),
            'proposals' => $this->ordered($matching)->simplePaginate(30)->withQueryString()->through(function ($proposal) use ($replenishments) {
                if ($proposal->type === 'reposicion') {
                    $proposal->replenishment = $replenishments->get($proposal->source_id);
                }

                return $proposal;
            }),
        ];
    }

    public function readPair(User $actor, int $clientId, int $warehouseId, ?string $type, int $page, int $limit): array
    {
        $rules = in_array($type, [null, 'reposicion'], true)
            ? $this->replenishments->read($actor, $clientId, $warehouseId)->keys()->all() : [];
        $matching = $this->visible($actor, $rules)->where('proposal.client_id', $clientId)->where('proposal.warehouse_id', $warehouseId)
            ->when($type !== null, fn (Builder $query) => $query->where('proposal.type', $type))
            ->select('proposal.type', 'proposal.reference', 'proposal.reference_date', 'proposal.source_id');
        $rows = $this->ordered($matching)->simplePaginate($limit, page: $page);

        return [
            'clientId' => (string) $clientId,
            'warehouseId' => (string) $warehouseId,
            'items' => $rows->getCollection()->map(fn (object $proposal): array => [
                'type' => $proposal->type,
                'reference' => filled($proposal->reference) || in_array($proposal->type, ['preparacion', 'recuento'], true)
                    ? self::label($proposal) : null,
                'referenceDate' => $this->referenceDate($proposal->reference_date),
            ])->all(),
            'page' => $page,
            'nextPage' => $rows->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    public static function label(object $proposal): string
    {
        return match ($proposal->type) {
            'ubicacion' => $proposal->reference.' · Partida #'.$proposal->source_id,
            'preparacion' => 'Pedido #'.$proposal->source_id,
            'reposicion' => $proposal->reference.' · Regla #'.$proposal->source_id,
            default => $proposal->reference ?? 'Recuento #'.$proposal->source_id,
        };
    }

    private function referenceDate(?string $value): ?string
    {
        if ($value === null || preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})(?: [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?)?\z/', $value, $date) !== 1
            || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            return null;
        }

        return substr($value, 0, 10);
    }

    /** @param  list<int>  $replenishmentRules */
    private function visible(User $actor, array $replenishmentRules): Builder
    {
        $sources = $this->receipts()->unionAll($this->manifests())->unionAll($this->counts())->unionAll($this->unlocatedStock())
            ->unionAll($this->preparations->query());
        if ($replenishmentRules !== []) {
            $sources->unionAll($this->replenishments->query($replenishmentRules));
        }

        return $this->access->withinScopes(DB::query()->fromSub($sources, 'proposal'), $actor, 'proposal');
    }

    private function ordered(Builder $query): Builder
    {
        $priorityCases = implode(' ', array_fill(0, count(self::TYPES), 'WHEN ? THEN ?'));
        $priorityOrder = [];
        foreach (array_keys(self::TYPES) as $type) {
            $priority = config("shift_board.proposal_priorities.$type", 0);
            $priorityOrder[] = $type;
            $priorityOrder[] = is_int($priority) ? $priority : 0;
        }

        return $query->orderByRaw("CASE proposal.type $priorityCases ELSE 0 END", $priorityOrder)
            ->orderByRaw('CASE WHEN proposal.reference_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('proposal.reference_date')->orderBy('proposal.type')->orderBy('proposal.source_id')
            ->orderBy('proposal.warehouse_id');
    }

    private function receipts(): Builder
    {
        return $this->receiptOrigins->pending()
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
