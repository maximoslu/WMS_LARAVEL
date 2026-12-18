<?php

namespace App\Services\Stock;

use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\WmsLineType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CrossDocking
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly OrderProcesses $processes,
        private readonly StockReservations $reservations,
        private readonly GuidedPicking $picking,
    ) {}

    public function link(User $user, int $orderId, int $lineId, int $movementId): int
    {
        return DB::transaction(function () use ($user, $orderId, $lineId, $movementId): int {
            [$actor, $order, $profile] = $this->scope($user, $orderId);
            $previous = DB::table('cross_dock_links')->where('merchandise_request_line_id', $lineId)->first();
            if ($previous) {
                abort_unless($order->lines()->whereKey($lineId)->exists() && $previous->receipt_movement_id === $movementId, 409);

                return $previous->id;
            }
            $this->check($order->status === MerchandiseRequest::STATUS_PENDING && ! GuidedPicking::activeForOrder($order->id)
                && ! $order->goodsDispatches()->exists(), 'Vincula la entrada antes de iniciar la preparación.');
            $line = $order->lines()->findOrFail($lineId);
            $movement = InventoryMovement::query()->where('client_id', $order->client_id)
                ->where('to_warehouse_id', $profile->warehouse_id)->where('movement_type', InventoryMovement::RECEIPT)
                ->where('source_type', (new GoodsReceipt)->getMorphClass())
                ->where('source_line_type', (new GoodsReceiptLine)->getMorphClass())->lockForUpdate()->findOrFail($movementId);
            $receipt = GoodsReceipt::query()->where('client_id', $order->client_id)->whereNotNull('stock_applied_at')->findOrFail($movement->source_id);
            $receiptLine = $receipt->lines()->whereKey($movement->source_line_id)->firstOrFail();
            $batch = StockPallet::query()->where('client_id', $order->client_id)->where('active', true)
                ->where('location_id', $movement->to_location_id)->where('item_id', $line->item_id)
                ->whereHas('location', fn ($query) => $query->where('warehouse_id', $profile->warehouse_id)->where('active', true))
                ->whereNotIn('location_id', DB::table('pilot_location_write_guards')->select('location_id'))
                ->lockForUpdate()->findOrFail($movement->stock_pallet_id);
            $batch->assertOutsideReceiptQuarantine('movement_id');
            $quantity = $line->requestedUnitsTotal();
            $linked = DB::table('cross_dock_links')->where('receipt_movement_id', $movementId)->lockForUpdate()->get(['quantity_units']);
            $this->check($quantity > 0 && $line->lineType() === WmsLineType::UNIT && $batch->canSplitLooseUnits() && ! $batch->serial_tracked
                && $batch->logisticUnits()->inStock()->doesntExist() && $movement->lot === $batch->lot
                && (int) $receiptLine->item_id === (int) $line->item_id && $movement->units_delta >= $quantity + $linked->sum('quantity_units'),
                'La entrada no cubre la demanda con unidades sueltas del mismo artículo y lote.');
            $reservation = $this->reservations->revise($order, $line->id, $batch->id, $quantity, (string) Str::uuid(), $actor,
                reason: 'Cross-docking de la entrada '.$receipt->receipt_number);

            return DB::table('cross_dock_links')->insertGetId([
                'merchandise_request_line_id' => $line->id, 'receipt_movement_id' => $movement->id, 'stock_reservation_id' => $reservation->id,
                'quantity_units' => $quantity, 'created_by' => $actor->id, 'created_at' => now(),
            ]);
        }, 3);
    }

    public function release(User $user, int $orderId, int $operator, string $key): GuidedPickingRun
    {
        return DB::transaction(function () use ($user, $orderId, $operator, $key): GuidedPickingRun {
            [$actor, $order, $profile] = $this->scope($user, $orderId);
            if (GuidedPickingRun::query()->where('preparation_uuid', strtolower($key))->exists()) {
                return $this->picking->create($actor, $order->id, $profile->warehouse_id, $operator, $key);
            }
            $lines = $order->lines()->get();
            $links = DB::table('cross_dock_links as link')->join('stock_reservations as reserve', 'reserve.id', '=', 'link.stock_reservation_id')
                ->whereIn('link.merchandise_request_line_id', $lines->modelKeys())->get()->keyBy('merchandise_request_line_id');
            $this->check($lines->isNotEmpty() && $lines->every(function (MerchandiseRequestLine $line) use ($links): bool {
                $link = $links->get($line->id);

                return $link && $link->quantity_units === $line->requestedUnitsTotal() && $link->remaining_units === $link->quantity_units;
            }), 'Todas las líneas del pedido deben quedar cubiertas por su entrada vinculada.');

            return $this->picking->create($actor, $order->id, $profile->warehouse_id, $operator, $key);
        }, 3);
    }

    public function guardDeparture(GoodsDispatch $dispatch, int $warehouse): void
    {
        $picking = GuidedPickingRun::query()->where('goods_dispatch_id', $dispatch->id)
            ->whereHas('task', fn ($query) => $query->where('warehouse_id', $warehouse))
            ->whereNotNull('handed_off_at')->whereNull('cancelled_at')->first();
        $this->check($picking !== null, 'Expide desde el comprobante de la preparación de cross-docking.');
        $links = DB::table('cross_dock_links')->whereIn('merchandise_request_line_id',
            MerchandiseRequestLine::query()->where('merchandise_request_id', $dispatch->merchandise_request_id)->select('id'))
            ->get()->keyBy('merchandise_request_line_id');
        $allocations = collect($picking->handoff['allocations'] ?? [])->groupBy('line_id');
        $this->check($links->isNotEmpty() && $allocations->count() === $links->count() && $allocations->every(function ($lines, $id) use ($links): bool {
            $link = $links->get($id);

            return $link && (int) $lines->sum('quantity_units') === $link->quantity_units
                && $lines->every(fn ($line) => (int) $line['reservation_id'] === $link->stock_reservation_id);
        }), 'El comprobante debe corresponder a las cantidades y reservas de la entrada vinculada.');
    }

    private function scope(User $user, int $orderId): array
    {
        abort_unless(OrderProcesses::enabled() && GuidedPicking::enabled(), 404);
        $actor = $this->access->actor($user);
        $order = MerchandiseRequest::query()->lockForUpdate()->findOrFail($orderId);
        $profile = $this->processes->assignment($order->id);
        abort_unless($profile && $profile->template === 'crossdock' && $actor->canAccessRole(Role::ADMINISTRACION)
            && $this->access->allows($actor, $order->client_id, $profile->warehouse_id), 404);

        return [$actor, $order, $profile];
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['crossdock' => $message]);
        }
    }
}
