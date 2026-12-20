<?php

namespace App\Services\Stock;

use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Stock\StockPhysicalComposition;
use App\Support\WmsLineType;
use Illuminate\Support\Collection;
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

    public function link(User $user, int $orderId, int $lineId, int $movementId, ?int $quantity = null, ?string $key = null, ?string $code = null): int
    {
        $key = $key !== null ? strtolower($key) : null;
        $code = filled($code) ? strtoupper(trim($code)) : null;

        return DB::transaction(function () use ($user, $orderId, $lineId, $movementId, $quantity, $key, $code): int {
            [$actor, $order, $profile] = $this->scope($user, $orderId);
            $line = $order->lines()->lockForUpdate()->findOrFail($lineId);
            $previous = DB::table('cross_dock_links as link')->join('stock_reservations as reserve', 'reserve.id', '=', 'link.stock_reservation_id')
                ->leftJoin('logistic_units as unit', 'unit.id', '=', 'reserve.logistic_unit_id')
                ->when($key, fn ($query) => $query->where('link.operation_key', $key), fn ($query) => $query->where('link.merchandise_request_line_id', $lineId)->where('link.receipt_movement_id', $movementId)->whereNull('link.operation_key'))
                ->first(['link.*', 'unit.code as pallet_code']);
            if ($previous) {
                abort_unless($previous->merchandise_request_line_id === $lineId && $previous->receipt_movement_id === $movementId
                    && ($quantity === null || $previous->quantity_units === $quantity) && $previous->pallet_code === $code, 409);

                return $previous->id;
            }

            $latest = self::readyForNextBatch($order, $profile->warehouse_id);
            if ($latest) {
                app(GuidedPickingReplan::class)->protectAndRelease($order, $latest, $this->picking->history($orderId), $actor);
            }
            $movement = InventoryMovement::query()->where('client_id', $order->client_id)
                ->where('to_warehouse_id', $profile->warehouse_id)->where('movement_type', InventoryMovement::RECEIPT)
                ->where('source_type', (new GoodsReceipt)->getMorphClass())
                ->whereNotExists(fn ($query) => $query->from('inventory_movements as reversal')
                    ->whereColumn('reversal.reversal_of_id', 'inventory_movements.id'))
                ->where('source_line_type', (new GoodsReceiptLine)->getMorphClass())->lockForUpdate()->findOrFail($movementId);
            $receipt = GoodsReceipt::query()->where('client_id', $order->client_id)->whereNotNull('stock_applied_at')->findOrFail($movement->source_id);
            $receiptLine = $receipt->lines()->whereKey($movement->source_line_id)->firstOrFail();
            $batch = StockPallet::query()->where('client_id', $order->client_id)->where('active', true)
                ->where('location_id', $movement->to_location_id)->where('item_id', $line->item_id)
                ->whereHas('location', fn ($query) => $query->where('warehouse_id', $profile->warehouse_id)->where('active', true))
                ->whereNotIn('location_id', DB::table('pilot_location_write_guards')->select('location_id'))
                ->lockForUpdate()->findOrFail($movement->stock_pallet_id);
            $batch->assertOutsideReceiptQuarantine('movement_id');
            $this->check($movement->lot === $batch->lot && (int) $receiptLine->item_id === (int) $line->item_id
                && ($line->stock_pallet_id === null || (int) $line->stock_pallet_id === $batch->id)
                && $line->logistics_authorization === null && $this->reservations->matchesBatch($line, $batch),
                'El artículo y el lote deben corresponder al pedido y a la recepción admitida.');

            $committed = DB::table('cross_dock_links')->where('receipt_movement_id', $movementId)
                ->orderBy('id')->lockForUpdate()->get(['quantity_units'])->sum('quantity_units');
            [$received, $size, $unit] = $this->receiptCapacity($line, $movement, $batch, $code);
            $holds = StockReservation::query()->where('merchandise_request_line_id', $lineId)->active()->orderBy('id')->lockForUpdate()->get();
            $linkedHolds = DB::table('cross_dock_links')->where('merchandise_request_line_id', $lineId)->pluck('stock_reservation_id');
            $this->check($holds->whereNotIn('id', $linkedHolds)->isEmpty(), 'Libera las reservas ordinarias de la línea antes de vincular la entrada.');
            $active = $holds->sum('remaining_units');
            $covered = ($latest ? $line->fulfillmentTargetUnits() - ($latest->handoff['pending'][$lineId] ?? 0) : 0) + $active;
            $outstanding = min($line->fulfillmentTargetUnits() - $covered, $received - $committed);
            $units = $quantity ?? ($unit ? $size : intdiv(max(0, $outstanding), $size) * $size);
            $this->check($units > 0 && $units <= $outstanding && $units % $size === 0 && (! $unit || $units === $size),
                $line->isPeakLine()
                    ? 'La cantidad supera el saldo del pedido o de la entrada, o fracciona un pico completo.'
                    : 'La cantidad supera el saldo del pedido o de la entrada, o fracciona un palé completo.');
            $serials = $this->reserveSerials($batch, $movement, $unit, $units);
            $reservation = $this->reservations->revise($order, $lineId, $batch->id, $units, $key ?? (string) Str::uuid(), $actor,
                logisticUnitId: $unit?->id, serials: $serials, reason: 'Cross-docking de la entrada '.$receipt->receipt_number, continuation: $latest);

            return DB::table('cross_dock_links')->insertGetId([
                'merchandise_request_line_id' => $lineId, 'receipt_movement_id' => $movementId, 'stock_reservation_id' => $reservation->id,
                'quantity_units' => $units, 'operation_key' => $key, 'created_by' => $actor->id, 'created_at' => now(),
            ]);
        }, 3);
    }

    /** @return array{int, int, ?LogisticUnit} */
    private function receiptCapacity(MerchandiseRequestLine $line, InventoryMovement $movement, StockPallet $batch, ?string $code): array
    {
        $units = $batch->logisticUnits()->inStock()->orderBy('id')->lockForUpdate()->get();
        if ($line->lineType() === WmsLineType::UNIT) {
            $this->check($code === null && $batch->canSplitLooseUnits() && $units->isEmpty(),
                'Selecciona una entrada de unidades sueltas para esta línea.');

            return [(int) $movement->units_delta, 1, null];
        }

        $composition = StockPhysicalComposition::fromStockPallet($batch);
        $unit = $code !== null ? $units->firstWhere('code', $code) : null;
        if ($line->isPeakLine()) {
            $size = (int) $line->units_per_peak;
            $piece = $unit?->contents['pieces'][0] ?? null;
            $slot = $piece ? (int) $piece['slot'] : (int) array_key_first($composition->peaksBySlot);
            $singlePeakReceipt = $size > 0 && (int) $movement->units_delta === $size
                && in_array($size, array_map('intval', $movement->peaks_delta ?? []), true);
            $this->check($singlePeakReceipt && ($composition->peaksBySlot[$slot] ?? null) === $size
                && ($line->stock_peak_index === null || (int) $line->stock_peak_index === $slot)
                && ($unit
                    ? $unit->kind === 'bundle' && count($unit->contents['pieces']) === 1 && $unit->quantity() === $size
                        && ($batch->serial_tracked || $this->hasSingleOrigin($movement, $batch))
                    : $code === null && $units->isEmpty() && ! $batch->serial_tracked
                        && (int) $batch->quantity_units === $size && $this->hasSingleOrigin($movement, $batch)),
                'El pico debe coincidir con una pieza completa de la entrada. Identifica su matrícula y series si comparte partida.');

            return [$size, $size, $unit];
        }

        $size = max(1, (int) $batch->units_per_pallet);
        $this->check($line->isPalletLine() && (int) $line->units_per_pallet === $size && $composition->fullPallets > 0,
            'Selecciona una entrada del mismo formato de palé completo que la línea.');
        if ($units->isNotEmpty() || $code !== null) {
            $this->check($unit && $unit->kind === 'pallet' && $unit->quantity() === $size
                && count($unit->contents['pieces']) === 1 && (int) $unit->contents['pieces'][0]['slot'] === 0
                && ($batch->serial_tracked || $this->hasSingleOrigin($movement, $batch)),
                'Indica una matrícula completa atribuible a esta recepción. Revisa las entradas mezcladas en la misma partida.');
        } else {
            $this->check($this->hasSingleOrigin($movement, $batch),
                'Identifica el origen de los palés antes de reservar una partida de varias entradas.');
        }

        return [min((int) $movement->units_delta, (int) $movement->full_pallets_delta * $size), $size, $unit];
    }

    private function hasSingleOrigin(InventoryMovement $movement, StockPallet $batch): bool
    {
        return (int) $batch->goods_receipt_id === (int) $movement->source_id && (int) $movement->units_before === 0
            && InventoryMovement::query()->where('stock_pallet_id', $batch->id)
                ->where('units_delta', '>', 0)->whereKeyNot($movement->id)->doesntExist();
    }

    /** @return list<string> */
    private function reserveSerials(StockPallet $batch, InventoryMovement $movement, ?LogisticUnit $unit, int $quantity): array
    {
        if (! $batch->serial_tracked) {
            return [];
        }

        $receiptSerials = DB::table('stock_serials')->where('stock_pallet_id', $batch->id)
            ->where('goods_receipt_line_id', $movement->source_line_id)->orderBy('id')->pluck('number')->all();
        $received = array_intersect($receiptSerials, $movement->metadata['serial_numbers'] ?? []);
        if ($unit === null && $batch->canSplitLooseUnits()) {
            $reserved = StockReservation::query()->where('stock_pallet_id', $batch->id)->active()->get(['serials'])
                ->flatMap(fn ($hold) => $hold->serials ?? [])->all();
            $serials = array_slice(array_diff($received, $reserved), 0, $quantity);
        } else {
            $serials = $unit?->contents['pieces'][0]['serials'] ?? [];
        }
        $this->check(count($serials) === $quantity && array_diff($serials, $received) === [],
            'Las series deben estar disponibles en esta partida y proceder de la línea de recepción seleccionada.');

        return $serials;
    }

    public static function readyForNextBatch(MerchandiseRequest $order, int $warehouse): ?GuidedPickingRun
    {
        $latest = GuidedPickingRun::query()->where('merchandise_request_id', $order->id)
            ->whereNull('cancelled_at')->latest('id')->lockForUpdate()->first();
        if (! $latest) {
            abort_unless($order->status === MerchandiseRequest::STATUS_PENDING && ! $order->goodsDispatches()->exists(), 409,
                'Vincula la entrada antes de iniciar la preparación.');

            return null;
        }

        abort_unless($latest->handed_off_at && ! empty($latest->handoff['pending']) && $latest->task->warehouse_id === $warehouse
            && (! $latest->handoff['quantities'] || GoodsDispatch::query()->whereKey($latest->goods_dispatch_id)->whereNotNull('stock_applied_at')
                ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])->exists()), 409,
            'Primero concilia y expide la tanda anterior de cross-docking.');

        return $latest;
    }

    public function release(User $user, int $orderId, int $operator, string $key): GuidedPickingRun
    {
        return DB::transaction(function () use ($user, $orderId, $operator, $key): GuidedPickingRun {
            [$actor, $order, $profile] = $this->scope($user, $orderId);
            $previous = GuidedPickingRun::query()->with('previous')->where('preparation_uuid', strtolower($key))->first();
            $from = $previous ? $previous->previous : self::readyForNextBatch($order, $profile->warehouse_id);

            return $this->picking->create($actor, $orderId, $profile->warehouse_id, $operator, $key, $from);
        }, 3);
    }

    public function guardDeparture(GoodsDispatch $dispatch, int $warehouse): void
    {
        $picking = GuidedPickingRun::query()->where('goods_dispatch_id', $dispatch->id)
            ->whereHas('task', fn ($query) => $query->where('warehouse_id', $warehouse))
            ->whereNotNull('handed_off_at')->whereNull('cancelled_at')->first();
        $this->check($picking !== null, 'Expide desde el comprobante de la preparación de cross-docking.');
        $allocations = collect($picking->handoff['allocations'] ?? []);
        $links = DB::table('cross_dock_links as link')->join('stock_reservations as reserve', 'reserve.id', '=', 'link.stock_reservation_id')
            ->where('reserve.merchandise_request_id', $dispatch->merchandise_request_id)
            ->whereIn('link.stock_reservation_id', $allocations->pluck('reservation_id'))
            ->get(['link.*', 'reserve.stock_pallet_id', 'reserve.remaining_units'])->keyBy('stock_reservation_id');
        $this->check($allocations->isNotEmpty() && $allocations->groupBy('reservation_id')->every(function (Collection $rows, $id) use ($links): bool {
            $link = $links->get($id);
            $units = $rows->sum('quantity_units');

            return $link && $units > 0 && $units <= min($link->quantity_units, $link->remaining_units)
                && $rows->every(fn ($row) => $row['line_id'] === $link->merchandise_request_line_id && $row['batch_id'] === $link->stock_pallet_id);
        }), 'El comprobante debe corresponder a las cantidades y reservas de la entrada vinculada.');

        $dispatch->loadMissing('lines.allocations');
        $actual = $dispatch->lines->flatMap(fn ($line) => $line->allocations->map(fn ($allocation) => [
            'line_id' => $line->source_request_line_id, 'batch_id' => $allocation->stock_pallet_id, 'quantity_units' => $allocation->loadedUnits(),
            'codes' => $allocation->logistic_unit_codes ?? [], 'serials' => $allocation->serial_numbers ?? [],
            'peaks' => collect($allocation->selectedPeakUnitsByIndex())->map(fn (int $units, int $slot) => "$slot:$units")->values()->all(),
        ]))->filter(fn ($row) => $row['quantity_units'] > 0);
        $verified = $allocations->map(function ($row) {
            $slots = $row['peak_slots'] ?? [];

            return $row + [
                'codes' => array_values(array_filter([$row['logistic_unit']])),
                'peaks' => array_map(fn (int $slot) => $slot.':'.intdiv($row['quantity_units'], count($slots)), $slots),
            ];
        });
        $totals = fn (Collection $rows) => $rows->groupBy(fn ($row) => $row['line_id'].':'.$row['batch_id'])
            ->map(fn (Collection $group) => [
                'units' => (int) $group->sum('quantity_units'),
                'codes' => $group->pluck('codes')->flatten()->sort(SORT_STRING)->values()->all(),
                'serials' => $group->pluck('serials')->flatten()->sort(SORT_STRING)->values()->all(),
                'peaks' => $group->pluck('peaks')->flatten()->sort(SORT_STRING)->values()->all(),
            ])->sortKeys()->all();
        $this->check($totals($actual) === $totals($verified),
            'El albarán debe conservar las partidas, cantidades, matrículas, picos y series verificadas de esta tanda.');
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
