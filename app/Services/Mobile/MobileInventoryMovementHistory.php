<?php

namespace App\Services\Mobile;

use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

final class MobileInventoryMovementHistory
{
    private const WAREHOUSE_FIELDS = ['warehouse_id', 'from_warehouse_id', 'to_warehouse_id'];

    public function scopes(User $actor): array
    {
        return $this->activePairs($actor)
            ->join('clients', 'clients.id', '=', 'pairs.client_id')->join('warehouses', 'warehouses.id', '=', 'pairs.warehouse_id')
            ->orderBy('pairs.client_id')->orderBy('pairs.warehouse_id')->limit(100)
            ->get(['pairs.client_id', 'pairs.warehouse_id', 'clients.name as client_name', 'warehouses.name as warehouse_name'])
            ->map(fn (object $scope): array => [
                'clientId' => (string) $scope->client_id, 'clientName' => $scope->client_name,
                'warehouseId' => (string) $scope->warehouse_id, 'warehouseName' => $scope->warehouse_name,
            ])->all();
    }

    public function page(User $actor, int $clientId, int $warehouseId, CarbonImmutable $from, CarbonImmutable $to, ?string $type, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $clientId, $warehouseId, $from, $to, $type, $page, $limit): array {
            $eligible = $this->activePairs($actor)->where('pairs.client_id', $clientId)->select('pairs.warehouse_id');
            abort_unless((clone $eligible)->where('pairs.warehouse_id', $warehouseId)->exists(), 404);

            $query = InventoryMovement::query()->where('client_id', $clientId)
                ->where(fn (Builder $pair) => $pair->where('warehouse_id', $warehouseId)
                    ->orWhere('from_warehouse_id', $warehouseId)->orWhere('to_warehouse_id', $warehouseId))
                ->where('effective_at', '>=', $from)->where('effective_at', '<', $to->addDay())
                ->whereIn('movement_type', $type === null ? InventoryMovement::types() : [$type]);
            foreach (self::WAREHOUSE_FIELDS as $field) {
                $query->where(fn (Builder $location) => $location->whereNull($field)->orWhereIn($field, clone $eligible));
            }
            $result = $query->select(['uuid', 'movement_type', 'effective_at', 'units_delta', 'reconstruction_confidence', 'from_warehouse_id', 'to_warehouse_id'])
                ->addSelect(['visible_item_id' => Item::query()->select('id')->whereColumn('id', 'inventory_movements.item_id')
                    ->whereColumn('client_id', 'inventory_movements.client_id')])
                ->latest('effective_at')->latest('id')->simplePaginate($limit, page: $page);

            return [
                'items' => $result->getCollection()->map(fn (InventoryMovement $row): array => [
                    'id' => $row->uuid, 'type' => $row->movement_type, 'effectiveAt' => $row->effective_at->utc()->toIso8601ZuluString(),
                    'itemId' => $row->visible_item_id === null ? null : (string) $row->visible_item_id,
                    'unitsDelta' => (string) $row->units_delta,
                    'confidence' => $row->reconstruction_confidence === 'exact' ? 'exact' : 'reconstructed',
                    'fromWarehouseId' => $row->from_warehouse_id === null ? null : (string) $row->from_warehouse_id,
                    'toWarehouseId' => $row->to_warehouse_id === null ? null : (string) $row->to_warehouse_id,
                ])->all(),
                'page' => $page, 'nextPage' => $result->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    private function activePairs(User $actor): Query
    {
        $explicit = DB::table('operational_task_scopes as scope')
            ->join('warehouses as site', 'site.id', '=', 'scope.warehouse_id')->join('clients as company', 'company.id', '=', 'scope.client_id')
            ->where('scope.enabled', true)->where('site.active', true)->where('company.active', true)
            ->where(fn (Query $owner) => $owner->whereNull('site.client_id')->orWhereColumn('site.client_id', 'scope.client_id'))
            ->select(['scope.client_id', 'scope.warehouse_id']);
        if (! $actor->isSuperAdmin() || $actor->client_id !== null) {
            return DB::query()->fromSub($explicit->where('scope.user_id', $actor->id)
                ->when($actor->client_id !== null, fn (Query $query) => $query->where('scope.client_id', $actor->client_id)), 'pairs');
        }

        $owned = DB::table('warehouses as site')->join('clients as company', 'company.id', '=', 'site.client_id')
            ->where('site.active', true)->where('company.active', true)->select(['site.client_id', 'site.id as warehouse_id']);
        $shared = $explicit->whereNull('site.client_id')->join('users as member', 'member.id', '=', 'scope.user_id')
            ->join('roles as member_role', 'member_role.id', '=', 'member.role_id')
            ->where('member.active', true)->whereNull('member.portal_permissions')
            ->whereIn('member_role.slug', [Role::ALMACEN, Role::ADMINISTRACION, Role::SUPERADMIN])
            ->where(fn (Query $membership) => $membership->whereNull('member.client_id')->orWhereColumn('member.client_id', 'scope.client_id'));

        return DB::query()->fromSub($owned->union($shared), 'pairs');
    }
}
