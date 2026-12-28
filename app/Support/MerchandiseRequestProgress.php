<?php

namespace App\Support;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\StockReservation;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Support\Collection;

final class MerchandiseRequestProgress
{
    /** @param iterable<MerchandiseRequest> $orders */
    public function forOrders(iterable $orders): Collection
    {
        $orders = new ModelCollection($orders);
        if ($orders->isEmpty()) {
            return collect();
        }

        $orders->loadMissing(['lines', 'goodsDispatches.lines.allocations.stockPallet', 'goodsDispatches.lines.allocations.line', 'goodsDispatches.manifestShipment.manifest']);

        $reservations = StockReservation::query()->active()
            ->whereIn('merchandise_request_id', $orders->modelKeys())
            ->whereIn('client_id', $orders->pluck('client_id')->unique())
            ->select('merchandise_request_id', 'client_id', 'merchandise_request_line_id')
            ->selectRaw('SUM(remaining_units) AS units')
            ->groupBy('merchandise_request_id', 'client_id', 'merchandise_request_line_id')
            ->get()->groupBy(['merchandise_request_id', 'client_id']);

        return collect($orders)->mapWithKeys(fn (MerchandiseRequest $order): array => [
            $order->id => $this->summarize($order, $reservations->get($order->id)?->get($order->client_id, collect()) ?? collect()),
        ]);
    }

    private function summarize(MerchandiseRequest $order, Collection $reservations): array
    {
        $dispatches = $order->goodsDispatches->where('client_id', $order->client_id);
        $sent = $dispatches->filter(self::isSent(...));
        $served = MerchandiseRequestFulfillmentService::servedLinesByRequestLine($sent);
        $prepared = $dispatches->flatMap(self::preparedLines(...))->groupBy('source_request_line_id');
        $reserved = $reservations->pluck('units', 'merchandise_request_line_id');
        $closed = $order->remainder_closed_at !== null
            || in_array($order->status, [MerchandiseRequest::STATUS_CANCELLED, MerchandiseRequest::STATUS_COMPLETED], true);

        $lines = $order->lines->mapWithKeys(function (MerchandiseRequestLine $line) use ($served, $prepared, $reserved, $closed): array {
            $loaded = $prepared->get($line->id);
            $sentUnits = $served->get($line->id, collect())->sum(fn (GoodsDispatchLine $row): int => $row->loadedUnitsTotal());
            $target = $line->fulfillmentTargetUnits();
            $remaining = max(0, $target - $sentUnits);

            return [$line->id => [
                'requested_units' => $line->requestedUnitsTotal(),
                'target_units' => $target,
                'reserved_units' => (int) $reserved->get($line->id, 0),
                'prepared_units' => $loaded?->sum(fn (GoodsDispatchLine $row): int => $row->loadedUnitsTotal()),
                'served_units' => $sentUnits,
                'pending_units' => $closed ? 0 : $remaining,
                'unserved_units' => $closed ? $remaining : 0,
            ]];
        });

        return [
            'requested_units' => $lines->sum('requested_units'),
            'target_units' => $lines->sum('target_units'),
            'reserved_units' => $lines->sum('reserved_units'),
            'prepared_units' => $lines->whereNotNull('prepared_units')->isEmpty() ? null : $lines->sum('prepared_units'),
            'served_units' => $lines->sum('served_units'),
            'pending_units' => $lines->sum('pending_units'),
            'unserved_units' => $lines->sum('unserved_units'),
            'sent_shipments' => $sent->count(),
            'delivered_shipments' => $sent->filter(fn (GoodsDispatch $dispatch): bool => self::deliveredAt($dispatch) !== null)->count(),
            'lines' => $lines,
        ];
    }

    public static function isSent(GoodsDispatch $dispatch): bool
    {
        return in_array($dispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true);
    }

    public static function deliveredAt(GoodsDispatch $dispatch): ?CarbonInterface
    {
        $shipment = $dispatch->manifestShipment;

        return $shipment !== null && $shipment->manifest?->client_id === $dispatch->client_id
            ? $shipment->delivered_at : null;
    }

    /** @return Collection<int, GoodsDispatchLine> */
    public static function preparedLines(GoodsDispatch $dispatch): Collection
    {
        if (! in_array($dispatch->status, [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING], true)) {
            return collect();
        }

        return $dispatch->lines->filter(fn (GoodsDispatchLine $line): bool => $line->hasActualLoadedQuantity()
            || ($line->confirmed_at !== null && ($line->loaded_pallets !== null
                || $line->loaded_peaks !== null || $line->loaded_partial_units !== null)));
    }
}
