<?php

namespace App\Services\GoodsDispatches;

use App\Models\DecaDocument;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class TransportDispatchLookup
{
    public function pending(int $clientId, int $warehouseId): Builder
    {
        $positive = fn (Builder $allocation) => $allocation->where(fn (Builder $quantity) => $quantity
            ->where('loaded_pallets', '>', 0)->orWhere('loaded_partial_units', '>', 0));
        $sameOrigin = fn (Builder $stock) => $stock->where('client_id', $clientId)
            ->whereHas('location', fn (Builder $location) => $location->where('warehouse_id', $warehouseId));

        return GoodsDispatch::query()->where('client_id', $clientId)->where('status', GoodsDispatch::STATUS_PREPARING)
            ->whereNull('stock_applied_at')->whereNull('deca_document_id')
            ->whereDoesntHave('manifestShipment')->with('lines.allocations.stockPallet')
            ->whereDoesntHave('lines', fn (Builder $line) => $line->whereNull('confirmed_at'))
            ->whereHas('lines.allocations', fn (Builder $allocation) => $positive($allocation)->whereHas('stockPallet', $sameOrigin))
            ->whereDoesntHave('lines.allocations', fn (Builder $allocation) => $positive($allocation)->whereDoesntHave('stockPallet', $sameOrigin))
            ->latest('id');
    }

    public function search(int $clientId, int $warehouseId, string $reference): Builder
    {
        $dispatchId = $this->referenceId($reference, 'SAL');
        $orderId = $this->referenceId($reference, 'SOL');
        $hasStoredOrderCode = Schema::hasColumn('merchandise_requests', 'request_code');

        return GoodsDispatch::query()
            ->where('client_id', $clientId)
            ->where(fn (Builder $match) => $match
                ->where('dispatch_number', $reference)
                ->when($dispatchId !== null, fn (Builder $dispatch) => $dispatch->orWhere(
                    fn (Builder $historic) => $historic->whereKey($dispatchId)->whereNull('dispatch_number')
                ))
                ->when($orderId !== null || $hasStoredOrderCode, fn (Builder $dispatch) => $dispatch->orWhereHas(
                    'merchandiseRequest',
                    fn (Builder $order) => $order->where('client_id', $clientId)->where(
                        fn (Builder $code) => $code->when($orderId !== null, fn (Builder $id) => $id->whereKey($orderId))
                            ->when($hasStoredOrderCode, fn (Builder $stored) => $stored->orWhereRaw('UPPER(request_code) = ?', [$reference]))
                    )
                )))
            ->where(fn (Builder $visible) => $visible
                ->whereIn('goods_dispatches.id', $this->pending($clientId, $warehouseId)->select('goods_dispatches.id')->reorder())
                ->orWhereIn('goods_dispatches.id', $this->transported($clientId, $warehouseId)->select('goods_dispatches.id')))
            ->with([
                'merchandiseRequest' => fn ($order) => $order->where('client_id', $clientId),
                'manifestShipment.manifest', 'manifestShipment.units', 'lines.allocations', 'decaDocument',
            ])
            ->orderBy('shipment_sequence')->orderBy('id');
    }

    public function issued(int $clientId, int $warehouseId, int $dispatchId): GoodsDispatch
    {
        return $this->issuedQuery($clientId, $warehouseId)->findOrFail($dispatchId);
    }

    public function issuedByReference(int $clientId, int $warehouseId, string $reference): GoodsDispatch
    {
        $historicId = $this->referenceId($reference, 'SAL');
        $matches = $this->issuedQuery($clientId, $warehouseId)
            ->where(fn (Builder $query) => $query->where('dispatch_number', $reference)
                ->when($historicId !== null, fn (Builder $reference) => $reference->orWhere(
                    fn (Builder $historic) => $historic->whereKey($historicId)->where(
                        fn (Builder $fallback) => $fallback->whereNull('dispatch_number')->orWhere('dispatch_number', '')
                    )
                )))
            ->orderBy('id')->limit(2)->get();
        $dispatch = $matches->count() === 1 ? $matches->first() : null;
        abort_unless($dispatch !== null && $dispatch->dispatchNumber() === $reference, 404);

        return $dispatch;
    }

    public function prepareDeliveryNoteRelations(GoodsDispatch $dispatch): void
    {
        abort_if($dispatch->merchandise_request_id !== null
            && ! $dispatch->merchandiseRequest()->where('client_id', $dispatch->client_id)->exists(), 404);
        $dispatch->setRelation('decaDocument', self::linkedDeca($dispatch));
    }

    private function issuedQuery(int $clientId, int $warehouseId): Builder
    {
        return $this->transported($clientId, $warehouseId)
            ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED]);
    }

    public static function linkedDeca(GoodsDispatch $dispatch): ?DecaDocument
    {
        $document = $dispatch->decaDocument;
        $snapshot = $document?->snapshot;

        return ($snapshot['access_channel'] ?? null) === 'goods_dispatch'
            && (int) ($snapshot['client_id'] ?? 0) === (int) $dispatch->client_id
            && ($snapshot['dispatch_number'] ?? null) === $dispatch->dispatchNumber()
            ? $document
            : null;
    }

    private function transported(int $clientId, int $warehouseId): Builder
    {
        $dispatches = GoodsDispatch::query()->where('client_id', $clientId);
        $movement = InventoryMovement::query()->selectRaw('1')
            ->whereColumn('source_id', 'goods_dispatches.id')->where('source_type', $dispatches->getModel()->getMorphClass())
            ->where('client_id', $clientId)->where('movement_type', InventoryMovement::DISPATCH)->where('units_delta', '<', 0)
            ->whereNotExists(InventoryMovement::query()->from('inventory_movements as reversal')->selectRaw('1')
                ->whereColumn('reversal.reversal_of_id', 'inventory_movements.id')->where('reversal.movement_type', InventoryMovement::REVERSAL));
        $origin = DB::raw('COALESCE(from_warehouse_id, warehouse_id)');

        return $dispatches->where(fn (Builder $visible) => $visible
            ->whereHas('manifestShipment.manifest', fn (Builder $manifest) => $manifest->where('client_id', $clientId)
                ->where('warehouse_id', $warehouseId))
            ->orWhere(fn (Builder $classic) => $classic->whereDoesntHave('manifestShipment')->whereNotNull('stock_applied_at')
                ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
                ->whereExists((clone $movement)->where($origin, $warehouseId))
                ->whereNotExists((clone $movement)->where(fn (Builder $outside) => $outside
                    ->whereNull($origin)->orWhere($origin, '<>', $warehouseId)))))
            ->whereNotIn('status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_CANCELLED]);
    }

    private function referenceId(string $reference, string $prefix): ?int
    {
        return preg_match('/^'.$prefix.'-(\d{6,18})$/D', $reference, $match) === 1 ? (int) $match[1] : null;
    }
}
