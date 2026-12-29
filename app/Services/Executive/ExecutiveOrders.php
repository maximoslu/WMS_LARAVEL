<?php

namespace App\Services\Executive;

use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Support\WmsStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ExecutiveOrders
{
    public function summary(ExecutiveScope $scope): array
    {
        $at = CarbonImmutable::now(ExecutiveScope::TIMEZONE);
        $states = WmsStatus::merchandiseRequestLabels();
        $empty = array_fill_keys(array_keys($states), 0);
        $counts = $empty;
        $clients = [];
        $unattributed = 0;
        $groups = $this->orders($scope)->select('o.client_id', 'c.name as client_name', 'o.status', 'w.id as warehouse_id')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('o.client_id', 'c.name', 'o.status', 'w.id')->orderBy('c.name')->orderBy('o.client_id')->get();

        foreach ($groups as $group) {
            $count = (int) $group->total;
            if ($group->warehouse_id === null) {
                $unattributed += $count;
            }
            if ($scope->warehouseId !== null && (int) $group->warehouse_id !== $scope->warehouseId) {
                continue;
            }

            $clientId = (int) $group->client_id;
            $clients[$clientId] ??= ['id' => $clientId, 'name' => $group->client_name, 'counts' => $empty, 'total' => 0];
            $clients[$clientId]['counts'][$group->status] += $count;
            $clients[$clientId]['total'] += $count;
            $counts[$group->status] += $count;
        }

        $total = array_sum($counts);
        $available = $scope->warehouseId === null || $total > 0;

        return ['at' => $at, 'states' => $states, 'counts' => $available ? $counts : null,
            'total' => $available ? $total : null, 'clients' => array_values($clients), 'unattributed' => $unattributed];
    }

    public function detail(ExecutiveScope $scope, ?string $state, bool $unattributed): LengthAwarePaginator
    {
        $query = $this->orders($scope)
            ->when($scope->warehouseId !== null, fn (Builder $orders) => $orders->where('w.id', $scope->warehouseId))
            ->when($state !== null, fn (Builder $orders) => $orders->where('o.status', $state))
            ->when($unattributed, fn (Builder $orders) => $orders->whereNull('w.id'))
            ->select('o.id', 'o.status', 'o.created_at', 'c.name as client_name', 'w.name as warehouse_name')
            ->when(Schema::hasColumn('merchandise_requests', 'request_code'), fn (Builder $orders) => $orders->addSelect('o.request_code'));

        return MerchandiseRequest::query()->fromSub($query, 'merchandise_requests')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(40, pageName: 'orders_page')->withQueryString()->fragment('detalle');
    }

    private function orders(ExecutiveScope $scope): Builder
    {
        return $scope->client(DB::table('merchandise_requests as o'), 'o.client_id')
            ->join('clients as c', 'c.id', '=', 'o.client_id')
            ->leftJoinSub($this->warehouseAttribution($scope), 'origin', fn (JoinClause $join) => $join
                ->on('origin.merchandise_request_id', '=', 'o.id')->on('origin.client_id', '=', 'o.client_id'))
            ->leftJoin('warehouses as w', fn (JoinClause $join) => $join
                ->on('w.id', '=', 'origin.warehouse_id')->where('origin.warehouse_count', 1)
                ->on('origin.dispatch_count', '=', 'origin.covered_dispatch_count'))
            ->whereIn('o.status', array_keys(WmsStatus::merchandiseRequestLabels()));
    }

    private function warehouseAttribution(ExecutiveScope $scope): Builder
    {
        return $scope->client(DB::table('goods_dispatches as d'), 'd.client_id')
            ->whereNotNull('d.merchandise_request_id')
            ->whereIn('d.status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING, GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
            ->leftJoin('dispatch_manifest_shipments as s', 's.goods_dispatch_id', '=', 'd.id')
            ->leftJoin('dispatch_manifests as m', fn (JoinClause $join) => $join
                ->on('m.id', '=', 's.dispatch_manifest_id')->on('m.client_id', '=', 'd.client_id'))
            ->leftJoin('warehouses as site', fn (JoinClause $join) => $join
                ->on('site.id', '=', 'm.warehouse_id')
                ->where(fn (JoinClause $compatible) => $compatible->whereNull('site.client_id')->orWhereColumn('site.client_id', 'd.client_id')))
            ->groupBy('d.merchandise_request_id', 'd.client_id')
            ->select('d.merchandise_request_id', 'd.client_id')
            ->selectRaw('MIN(site.id) as warehouse_id, COUNT(DISTINCT site.id) as warehouse_count, COUNT(DISTINCT d.id) as dispatch_count,
                COUNT(DISTINCT CASE WHEN site.id IS NOT NULL THEN d.id END) as covered_dispatch_count');
    }
}
