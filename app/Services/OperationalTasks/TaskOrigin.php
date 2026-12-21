<?php

namespace App\Services\OperationalTasks;

use App\Models\BillingServiceWork;
use App\Models\DispatchManifestUnit;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\PickingReplenishment;
use App\Models\StockInventoryLocation;
use App\Models\StockInventorySession;
use App\Models\StockReservationEvent;
use App\Services\Stock\GuidedPicking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaskOrigin
{
    public const SOURCES = [
        BillingServiceWork::SOURCE => BillingServiceWork::class,
        'dispatch' => GoodsDispatch::class,
        'receipt' => GoodsReceipt::class,
        'putaway' => GoodsReceipt::class,
        'inventory' => StockInventorySession::class,
        'inventory_count' => StockInventorySession::class,
        'order_review' => MerchandiseRequest::class,
        'receipt_labels' => GoodsReceipt::class,
        'manifest_load' => GoodsDispatch::class,
        'replenishment_job' => PickingReplenishment::class,
        GuidedPicking::SOURCE => MerchandiseRequest::class,
    ];

    public function resolve(OperationalTask $task): Model
    {
        if ($task->source_type === 'replenishment_job') {
            return PickingReplenishment::query()->whereHas('rule', fn (Builder $query) => $query
                ->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id))
                ->lockForUpdate()->findOrFail($task->source_id);
        }

        $model = self::SOURCES[$task->source_type] ?? null;
        $order = null;
        if ($model === GoodsDispatch::class) {
            $orderId = GoodsDispatch::query()->where('client_id', $task->client_id)->whereKey($task->source_id)->value('merchandise_request_id');
            $order = $orderId === null ? null : MerchandiseRequest::query()->lockForUpdate()->find($orderId);
        }
        $origin = $model ? $model::query()->where('client_id', $task->client_id)->lockForUpdate()->find($task->source_id) : null;
        if (! $origin || $origin->status === 'cancelled'
            || ($origin instanceof GoodsDispatch && $origin->merchandise_request_id !== null && (! $order
                || (int) $order->id !== (int) $origin->merchandise_request_id || (int) $order->client_id !== (int) $task->client_id
                || $order->status === MerchandiseRequest::STATUS_CANCELLED))) {
            $this->invalid('El origen no está vigente para el cliente de la tarea.');
        }

        if ($origin instanceof BillingServiceWork) {
            abort_unless((int) $origin->warehouse_id === (int) $task->warehouse_id, 422);

            return $origin;
        }

        if ($origin instanceof MerchandiseRequest) {
            if ($task->source_type === 'order_review') {
                abort_unless(in_array($origin->status, GuidedPicking::pendingStates(), true), 409, 'El pedido salió de la cola de revisión.');

                return $origin;
            }
            abort_unless(GuidedPicking::enabledFor((int) $task->client_id, (int) $task->warehouse_id) && (in_array($origin->status, GuidedPicking::pendingStates(), true)
                || $this->isPartialPickingContinuation($origin, $task)), 409,
                'El pedido ya no está disponible para preparación.');

            return $origin;
        }

        if ($task->source_type === 'manifest_load') {
            abort_unless($origin->manifestShipment()->whereHas('manifest', fn ($query) => $query
                ->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id))->exists(), 422,
                'La salida ya no corresponde a un manifiesto de esta nave.');

            return $origin;
        }

        if ($origin instanceof StockInventorySession) {
            if ($task->source_type === 'inventory_count') {
                abort_unless($origin->mode === StockInventorySession::MODE_BLIND
                    && (int) ($origin->scope_filters['warehouse_id'] ?? 0) === (int) $task->warehouse_id, 404);

                return $origin;
            }
            if (! $this->inventoryLocations($origin, $task)->exists()) {
                $this->invalid('La sesión no incluye comprobaciones para ese cliente y nave.');
            }
        } else {
            $observed = $this->movements($origin, $task)->whereNotNull('warehouse_id')->distinct()->pluck('warehouse_id');
            $locations = $origin instanceof GoodsReceipt
                ? $origin->loadMissing('lines.location')->lines->pluck('location')
                : $origin->loadMissing(['lines.stockPallet.location', 'lines.allocations.stockPallet.location'])->lines
                    ->flatMap(fn ($line) => [$line->stockPallet?->location, ...$line->allocations->map(fn ($allocation) => $allocation->stockPallet?->location)]);
            $warehouses = $observed->isEmpty() ? $locations->filter()->pluck('warehouse_id') : $observed;
            if ($warehouses->contains(fn ($warehouseId) => (int) $warehouseId !== (int) $task->warehouse_id)) {
                $this->invalid('La nave de la tarea no coincide con las ubicaciones acreditadas del origen.');
            }
        }

        return $origin;
    }

    private function isPartialPickingContinuation(MerchandiseRequest $order, OperationalTask $task): bool
    {
        if ($order->status !== MerchandiseRequest::STATUS_PARTIALLY_FULFILLED || $order->remainder_closed_at !== null) {
            return false;
        }

        $latest = GuidedPickingRun::query()->where('merchandise_request_id', $order->id)
            ->whereNull('cancelled_at')->latest('id')->first();
        if (! $latest || (int) $latest->task->warehouse_id !== (int) $task->warehouse_id) {
            return false;
        }

        return $task->exists
            ? $latest->operational_task_id === $task->id && $latest->continued_from_id !== null && $latest->handed_off_at === null
            : $latest->handed_off_at !== null && ! empty($latest->handoff['pending']);
    }

    public function validateStep(Model $origin, OperationalTask $task, OperationalTaskStep $step): void
    {
        if (in_array($task->source_type, ['order_review', 'receipt_labels', 'manifest_load'], true)) {
            $this->operationalLine($origin, $task, $step);

            return;
        }
        if ($step->kind === 'check' && $step->source_ref === null) {
            return;
        }
        if ($origin instanceof BillingServiceWork || $step->source_ref === null || ($step->kind === 'reservation' && ! $origin instanceof GoodsDispatch)
            || ! ($origin instanceof StockInventorySession ? $this->inventoryLocations($origin, $task) : $origin->lines())
                ->whereKey($step->source_ref)->exists()) {
            $this->invalid('La referencia del paso no pertenece a la operación y nave indicadas.');
        }
    }

    public function operationalLine(Model $origin, OperationalTask $task, OperationalTaskStep $step): Model
    {
        $query = match ($task->source_type) {
            'order_review' => $origin->lines()->whereHas('stockPallet', fn ($query) => $query
                ->where('client_id', $task->client_id)->whereHas('location', fn ($location) => $location
                ->where('active', true)->where('warehouse_id', $task->warehouse_id))),
            'receipt_labels' => LogisticUnit::query()->inStock()->where('client_id', $task->client_id)
                ->whereHas('stockPallet.location', fn ($query) => $query->where('active', true)->where('warehouse_id', $task->warehouse_id))
                ->whereIn('stock_pallet_id', $this->movements($origin, $task)->where('warehouse_id', $task->warehouse_id)
                    ->where('movement_type', InventoryMovement::RECEIPT)->where('units_delta', '>', 0)->select('stock_pallet_id')),
            'manifest_load' => DispatchManifestUnit::query()->whereHas('shipment', fn ($query) => $query
                ->where('goods_dispatch_id', $origin->id)->whereHas('manifest', fn ($manifest) => $manifest
                ->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id))),
        };
        $line = $query->whereKey($step->source_ref)->first();
        if (! $line || $step->kind !== 'check') {
            $this->invalid('El artículo, matrícula o bulto ya no pertenece al origen de la tarea.');
        }

        return $line;
    }

    public function evidence(Model $origin, OperationalTask $task, OperationalTaskStep $step, ?int $evidenceId): ?array
    {
        $this->validateStep($origin, $task, $step);
        if ($step->kind === 'check' && $evidenceId === null) {
            return null;
        }

        if ($step->kind === 'reservation' && $origin instanceof GoodsDispatch) {
            $line = $origin->lines()->findOrFail($step->source_ref);
            $event = StockReservationEvent::query()->where('goods_dispatch_id', $origin->id)
                ->where('merchandise_request_id', $origin->merchandise_request_id)->where('event', 'consumed')
                ->whereNotExists(fn ($reversal) => $reversal->selectRaw('1')->from('stock_reservation_events as reversal')
                    ->whereColumn('reversal.reverts_event_id', 'stock_reservation_events.id'))->find($evidenceId);
            if ($event && $line->source_request_line_id !== null
                && (int) ($event->details['client_id'] ?? 0) === (int) $task->client_id
                && (int) ($event->details['line_id'] ?? 0) === (int) $line->source_request_line_id
                && $this->movements($origin, $task)->where('warehouse_id', $task->warehouse_id)
                    ->where('source_line_id', $line->id)->where('stock_pallet_id', $event->details['batch_id'] ?? null)
                    ->where('movement_type', InventoryMovement::DISPATCH)->exists()) {
                return ['type' => 'reservation_event', 'id' => $event->id, 'actor_id' => $event->user_id, 'at' => $event->created_at?->toJSON()];
            }
        } elseif ($step->kind === 'physical' && $origin instanceof StockInventorySession) {
            $location = $this->inventoryLocations($origin, $task)->where('check_state', StockInventoryLocation::STATUS_CHECKED)
                ->whereNotNull('checked_at')->whereNotNull('checked_by')->find($evidenceId);
            if ($location && (int) $location->id === (int) $step->source_ref
                && $location->finalized_status !== StockInventoryLocation::STATUS_NEEDS_REVIEW) {
                return ['type' => 'inventory_check', 'id' => $location->id, 'actor_id' => $location->checked_by, 'at' => $location->checked_at->toJSON()];
            }
        } elseif ($step->kind === 'physical') {
            $movement = $origin->hasStockApplied() ? $this->physicalMovements($origin, $task, $step)->find($evidenceId) : null;
            if ($movement && $origin instanceof GoodsDispatch && $this->automaticLine($origin, $step)) {
                $primary = $this->physicalMovements($origin, $task, $step)->orderBy('id')->value('id');
                abort_unless((int) $primary === $movement->id, 422, 'Utiliza el comprobante de la línea asignada automáticamente.');
            }
            if ($movement) {
                return ['type' => 'inventory_movement', 'id' => $movement->id, 'actor_id' => $movement->user_id, 'at' => $movement->effective_at?->toJSON()];
            }
        }

        $this->invalid('Se requiere un comprobante vigente del origen para este paso.');
    }

    public function terminalEvidence(Model $origin, OperationalTask $task, OperationalTaskStep $step): array
    {
        $this->validateStep($origin, $task, $step);
        if ($step->kind === 'check') {
            return [];
        }

        if ($step->kind === 'physical' && ! $origin instanceof StockInventorySession) {
            if (! $origin->hasStockApplied()) {
                return [];
            }

            $movements = $this->physicalMovements($origin, $task, $step);
            if ($origin instanceof GoodsDispatch && $this->automaticLine($origin, $step)) {
                $movements->whereKey((clone $movements)->orderBy('id')->value('id'));
            }

            return $movements->whereNotIn('id', $this->consumedProofs('inventory_movement'))->orderBy('id')->get()->map(fn (InventoryMovement $movement) => [
                'id' => $movement->id,
                'label' => implode(' · ', array_filter([$movement->lot, abs($movement->units_delta).' uds.'])),
            ])->all();
        }

        $ids = $origin instanceof StockInventorySession
            ? StockInventoryLocation::query()->whereKey($step->source_ref)->whereNotIn('id', $this->consumedProofs('inventory_check'))->pluck('id')
            : StockReservationEvent::query()->where('goods_dispatch_id', $origin->id)->where('event', 'consumed')
                ->whereNotIn('id', $this->consumedProofs('reservation_event'))->pluck('id');
        $options = [];
        foreach ($ids as $id) {
            try {
                $proof = $this->evidence($origin, $task, $step, (int) $id);
                $options[] = ['id' => $proof['id'], 'label' => ($origin instanceof StockInventorySession ? 'Comprobación #' : 'Reserva consumida #').$proof['id']];
            } catch (ValidationException) {
                continue;
            }
        }

        return $options;
    }

    private function automaticLine(GoodsDispatch $origin, OperationalTaskStep $step): bool
    {
        return (bool) $origin->lines()->whereKey($step->source_ref)->value('automatic_unit_allocation');
    }

    private function consumedProofs(string $type): Builder
    {
        return OperationalTaskStep::query()->where('evidence_type', $type)->whereNotNull('evidence_id')->select('evidence_id');
    }

    public function physicalMovements(Model $origin, OperationalTask $task, OperationalTaskStep $step): Builder
    {
        if ($task->source_type === 'putaway') {
            return InventoryMovement::query()->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id)
                ->where('source_type', $task->getMorphClass())->where('source_id', $task->id)
                ->where('source_line_id', $step->id)->where('movement_type', InventoryMovement::TRANSFER)->where('units_delta', 0)
                ->whereIn('id', DB::table('stock_putaways')->where('operational_task_id', $task->id)->select('transfer_id'))
                ->whereIn('id', DB::table('pilot_guided_moves')->where('operational_task_step_id', $step->id)->select('inventory_movement_id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_movements as r')->whereColumn('r.reversal_of_id', 'inventory_movements.id'));
        }
        $dispatch = $origin instanceof GoodsDispatch;

        return $this->movements($origin, $task)->where('warehouse_id', $task->warehouse_id)
            ->where('source_line_id', $step->source_ref)->where('movement_type', $dispatch ? InventoryMovement::DISPATCH : InventoryMovement::RECEIPT)
            ->where('units_delta', $dispatch ? '<' : '>', 0);
    }

    public function requireNoPhysicalResult(Model $origin, OperationalTask $task, OperationalTaskStep $step): void
    {
        $this->validateStep($origin, $task, $step);
        $evidence = $origin instanceof StockInventorySession
            ? $this->inventoryLocations($origin, $task)->whereKey($step->source_ref)->whereNotNull('checked_at')->lockForUpdate()->first(['id'])
            : ($task->source_type === 'putaway' ? $this->physicalMovements($origin, $task, $step)
                : $this->movements($origin, $task)->where('source_line_id', $step->source_ref))->lockForUpdate()->first(['id']);
        if ($evidence !== null) {
            $this->invalid('El origen ya registra trabajo físico. Comprueba su evidencia antes de autorizar una repetición.');
        }
    }

    private function inventoryLocations(StockInventorySession $origin, OperationalTask $task): HasMany
    {
        return $origin->locations()->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id);
    }

    private function movements(Model $origin, OperationalTask $task): Builder
    {
        return InventoryMovement::query()->where('client_id', $task->client_id)
            ->where('source_type', $origin->getMorphClass())->where('source_id', $origin->id)
            ->whereIn('movement_type', [InventoryMovement::DISPATCH, InventoryMovement::RECEIPT])
            ->whereNotExists(fn ($reversal) => $reversal->selectRaw('1')->from('inventory_movements as reversal')
                ->whereColumn('reversal.reversal_of_id', 'inventory_movements.id'));
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['source' => $message]);
    }
}
