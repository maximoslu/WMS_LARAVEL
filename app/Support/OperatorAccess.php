<?php

namespace App\Support;

use App\Models\GoodsReceipt;
use App\Models\StockPallet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

final class OperatorAccess
{
    private const WEB_ROUTES = [
        'stock.index', 'stock.relocations.create', 'stock.relocations.store', 'locations.index',
        'ajax.items', 'ajax.locations', 'ajax.lots', 'ajax.suppliers',
        'goods-receipts.index', 'goods-receipts.create', 'goods-receipts.store',
        'goods-receipts.show', 'goods-receipts.edit', 'goods-receipts.update',
        'goods-receipts.confirm', 'goods-receipts.document', 'operational-tasks.index', 'operational-tasks.show',
        'pda.terminal', 'pda.login', 'pda.logout', 'pda.academy', 'pda.academy.image',
        'operator.password.edit', 'operator.password.update', 'logout',
    ];

    public static function allowsRoute(?string $name): bool
    {
        return in_array($name, self::WEB_ROUTES, true);
    }

    public static function warehouses(User $actor): Query
    {
        return DB::table('warehouse_operator')->join('warehouses', 'warehouses.id', '=', 'warehouse_operator.warehouse_id')
            ->where('warehouse_operator.user_id', $actor->id)->where('warehouses.active', true)
            ->select('warehouse_operator.warehouse_id');
    }

    public static function pairs(User $actor): Query
    {
        return DB::table('operational_task_scopes as allowed_scope')
            ->join('warehouses as allowed_warehouse', 'allowed_warehouse.id', '=', 'allowed_scope.warehouse_id')
            ->join('clients as allowed_client', 'allowed_client.id', '=', 'allowed_scope.client_id')
            ->where('allowed_scope.user_id', $actor->id)->where('allowed_scope.enabled', true)
            ->where('allowed_client.active', true)->where('allowed_warehouse.active', true)
            ->where(fn (Query $warehouse) => $warehouse->whereNull('allowed_warehouse.client_id')
                ->orWhereColumn('allowed_warehouse.client_id', 'allowed_scope.client_id'))
            ->when($actor->client_id !== null, fn (Query $pairs) => $pairs->where('allowed_scope.client_id', $actor->client_id))
            ->whereIn('allowed_scope.warehouse_id', self::warehouses($actor));
    }

    public static function clients(User $actor): Query
    {
        return self::pairs($actor)->select('allowed_scope.client_id')->distinct();
    }

    public static function canUse(User $actor, int $clientId, int $warehouseId): bool
    {
        return $actor->active && self::pairs($actor)->where('allowed_scope.client_id', $clientId)
            ->where('allowed_scope.warehouse_id', $warehouseId)->exists();
    }

    public static function stock(Builder $stock, User $actor): Builder
    {
        $allowed = self::pairs($actor)->selectRaw('1')->whereColumn('allowed_scope.client_id', 'stock_pallets.client_id');

        return $stock->where(fn (Builder $origin) => $origin
            ->whereHas('location', fn (Builder $location) => $location->whereExists(
                (clone $allowed)->whereColumn('allowed_scope.warehouse_id', 'locations.warehouse_id')
            ))
            ->orWhere(fn (Builder $unlocated) => $unlocated->whereNull('stock_pallets.location_id')->whereExists(
                (clone $allowed)->whereColumn('allowed_scope.warehouse_id', 'stock_pallets.unlocated_warehouse_id')
            )));
    }

    public static function authorizeStock(User $actor, StockPallet $batch, ?int $destinationWarehouseId = null): void
    {
        if ($actor->isWarehouseOperator()) {
            $warehouseId = $batch->location_id === null ? $batch->unlocated_warehouse_id : $batch->location?->warehouse_id;
            abort_unless(self::canUse($actor, (int) $batch->client_id, (int) $warehouseId)
                && ($destinationWarehouseId === null || self::canUse($actor, (int) $batch->client_id, $destinationWarehouseId)), 403);
        }
    }

    private static function invalidReceiptLines(User $actor, bool $requireDestination): Query
    {
        $allowed = self::pairs($actor)->selectRaw('1')->whereColumn('allowed_scope.client_id', 'goods_receipts.client_id');

        return DB::table('goods_receipt_lines as scope_line')->whereColumn('scope_line.goods_receipt_id', 'goods_receipts.id')
            ->leftJoin('locations as scope_location', 'scope_location.id', '=', 'scope_line.location_id')
            ->unless($requireDestination, fn (Query $lines) => $lines->where(fn (Query $destination) => $destination
                ->whereNotNull('scope_line.location_id')->orWhereNotNull('scope_line.unlocated_warehouse_id')))
            ->whereNotExists((clone $allowed)->where(fn (Query $warehouse) => $warehouse
                ->whereColumn('allowed_scope.warehouse_id', 'scope_location.warehouse_id')
                ->orWhere(fn (Query $unlocated) => $unlocated->whereNull('scope_line.location_id')
                    ->whereColumn('allowed_scope.warehouse_id', 'scope_line.unlocated_warehouse_id'))));
    }

    public static function receipts(Builder $receipts, User $actor): Builder
    {
        return $receipts->whereIn('goods_receipts.client_id', self::clients($actor))
            ->where(fn (Builder $visibility) => $visibility
                ->where(function (Builder $confirmed) use ($actor): void {
                    $confirmed->where('goods_receipts.status', GoodsReceipt::STATUS_CONFIRMED)->whereHas('lines')
                        ->whereNotExists(self::invalidReceiptLines($actor, requireDestination: true));
                })
                ->orWhere(fn (Builder $own) => $own->where('goods_receipts.created_by', $actor->id)
                    ->where('goods_receipts.status', '<>', GoodsReceipt::STATUS_CONFIRMED)
                    ->whereNotExists(self::invalidReceiptLines($actor, requireDestination: false))));
    }

    public static function authorizeReceipt(User $actor, GoodsReceipt $receipt): void
    {
        if ($actor->isWarehouseOperator()) {
            abort_unless(self::receipts(GoodsReceipt::query()->whereKey($receipt->id), $actor)->exists(), 404);
        }
    }
}
