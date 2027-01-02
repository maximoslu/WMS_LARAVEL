<?php

namespace App\Services\GoodsDispatches;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\ReturnLine;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Deca\DispatchDecaService;
use App\Services\Integrations\IntegrationEvents;
use App\Services\Inventory\InventoryMovementService;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use App\Services\MerchandiseRequests\MerchandiseRequestNotificationService;
use App\Services\Stock\LogisticUnits;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\StockReservations;
use App\Services\Stock\StockRotation;
use App\Services\Stock\StockSerials;
use App\Support\TransportMode;
use App\Support\VehicleType;
use App\Support\WmsLineType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoodsDispatchWorkflowService
{
    public function __construct(
        private readonly MerchandiseRequestNotificationService $notificationService,
        private readonly MerchandiseRequestFulfillmentService $fulfillmentService,
        private readonly StockDispatchAllocationService $stockAllocationService,
        private readonly InventoryMovementService $movements,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  array<string, array{
     *     line_id?:int|string|null,
     *     item_id?:int|string|null,
     *     stock_pallet_id?:int|string|null,
     *     line_type:string,
     *     stock_peak_index?:int|string|null,
     *     sku?:string,
     *     description?:string,
     *     lot?:string|null,
     *     units_per_pallet?:int|string|null,
     *     units_per_peak?:int|string|null,
     *     loaded_pallets:int|string,
     *     loaded_peaks?:int|string|null,
     *     loaded_partial_units?:int|string|null,
     *     allocations?:array<int, array{
     *         stock_pallet_id?:int|null,
     *         units_per_pallet?:int|null,
     *         loaded_pallets:int,
     *         loaded_partial_units:int,
     *         selected_peaks?:array<int, array{index:int, units:int}>,
     *         lot?:string|null,
     *         location_text?:string|null
     *     }>,
     *     loading_notes?:?string,
     *     remove?:mixed
     * }>  $linePayload
     */
    public function confirmLoading(GoodsDispatch $dispatch, array $linePayload, User $user, ?string $rotationReason = null): void
    {
        $dispatch->loadMissing(['lines.allocations', 'merchandiseRequest']);

        DB::transaction(function () use ($dispatch, $linePayload, $user, $rotationReason): void {
            $this->lockOrder($dispatch);
            $automaticUnits = in_array(true, array_column($linePayload, 'automatic_unit_allocation'), true);
            app(StockRotation::class)->lockClient($dispatch, $automaticUnits);
            $correlationId = $this->audit->correlationId();
            $dispatch = GoodsDispatch::query()
                ->whereKey($dispatch->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($dispatch->status === GoodsDispatch::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['dispatch' => 'No se puede guardar la carga de una salida anulada.']);
            }
            if (GuidedPickingRun::query()->where('goods_dispatch_id', $dispatch->id)->exists()) {
                throw ValidationException::withMessages(['dispatch' => 'La carga viene de un comprobante de picking. Concilia la preparación antes de editar el albarán.']);
            }
            app(DispatchManifestWorkflow::class)->guardPreparationChange($dispatch);
            app(StockRotation::class)->lockForConfirmation($dispatch, $linePayload);
            $batchIds = collect($linePayload)->flatMap(fn (array $line) => [
                $line['stock_pallet_id'] ?? null, ...array_column($line['allocations'] ?? [], 'stock_pallet_id'),
            ])->filter()->unique()->values()->all();
            StockPallet::query()->where('client_id', $dispatch->client_id)->whereKey($batchIds)
                ->orderBy('id')->lockForUpdate()->get(['id']);
            $dispatch->load(['lines.allocations', 'merchandiseRequest']);
            $beforeLoading = ['status' => $dispatch->status, 'quantity_units' => $dispatch->loadedUnitsCount()];

            $isCorrection = $dispatch->status === GoodsDispatch::STATUS_SENT;
            $previousLoadedUnits = $isCorrection
                ? $dispatch->lines->whereNotNull('source_request_line_id')->groupBy('source_request_line_id')
                    ->map(fn ($lines): int => (int) $lines->sum(fn (GoodsDispatchLine $line): int => $line->loadedUnitsTotal()))
                    ->all()
                : [];

            if ($dispatch->deca_document_id !== null) {
                throw ValidationException::withMessages(['dispatch' => 'Esta salida tiene un DECA emitido. No se puede modificar su carga sin un proceso de rectificación documental.']);
            }

            if ($isCorrection && ! $user->isSuperAdmin()) {
                throw ValidationException::withMessages([
                    'dispatch' => 'Solo el superadmin puede corregir una salida ya enviada.',
                ]);
            }

            if ($isCorrection) {
                $this->reverseAppliedDispatchStock($dispatch, $user, $correlationId);
                app(StockReservations::class)->restoreDispatch($dispatch, $user);
            } elseif ($dispatch->hasStockApplied() || $dispatch->status === GoodsDispatch::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'dispatch' => 'La carga de una salida enviada o completada no se puede modificar.',
                ]);
            }

            $confirmedAt = now();
            $existingLines = $dispatch->lines->keyBy('id');
            $automaticLines = collect();

            foreach ($linePayload as $rowKey => $payload) {
                $lineId = isset($payload['line_id']) && $payload['line_id'] !== null
                    ? (int) $payload['line_id']
                    : null;
                $loadedPallets = (int) $payload['loaded_pallets'];
                $loadedPeaks = (int) ($payload['loaded_peaks'] ?? 0);
                $loadedPartialUnits = (int) ($payload['loaded_partial_units'] ?? 0);
                $loadingNotes = filled($payload['loading_notes'] ?? null)
                    ? trim((string) $payload['loading_notes'])
                    : null;
                $removeLine = filter_var($payload['remove'] ?? false, FILTER_VALIDATE_BOOL);

                if ($lineId !== null && $existingLines->has($lineId)) {
                    $line = $existingLines->get($lineId);

                    if ($removeLine) {
                        if ($line->hasActualLoadedQuantity() && ! $isCorrection) {
                            throw ValidationException::withMessages([
                                "lines.{$rowKey}.remove" => 'No se puede eliminar una línea que ya tiene carga real registrada.',
                            ]);
                        }

                        $this->audit->record(
                            event: 'goods_dispatch_line_removed',
                            module: 'goods_dispatches',
                            description: 'Línea eliminada de la carga sin modificar la solicitud original.',
                            auditable: $dispatch,
                            subject: $dispatch->merchandiseRequest,
                            user: $user,
                            clientId: $dispatch->client_id,
                            oldValues: [
                                'line_id' => $line->id,
                                'item_id' => $line->item_id,
                                'is_extra_line' => (bool) $line->is_extra_line,
                            ],
                            correlationId: $correlationId,
                        );
                        $line->delete();

                        continue;
                    }

                    if ($line->box_package !== null && $loadedPartialUnits > 0) {
                        $factor = $line->box_package['units_per_box'];
                        $allocations = collect($payload['allocations'] ?? []);
                        if (($payload['automatic_unit_allocation'] ?? false) || $loadedPallets > 0 || $loadedPeaks > 0
                            || $loadedPartialUnits > $line->requestedUnitsTotal()
                            || $allocations->sum('loaded_partial_units') !== $loadedPartialUnits
                            || $allocations->contains(fn (array $allocation): bool => empty($allocation['stock_pallet_id'])
                                || (int) $allocation['loaded_partial_units'] % $factor !== 0)) {
                            throw ValidationException::withMessages([
                                "lines.$rowKey.loaded_boxes" => 'Confirma cajas completas de la presentación y las partidas elegidas.',
                            ]);
                        }
                    }

                    if ($payload['automatic_unit_allocation'] ?? false) {
                        if (! $line->automatic_unit_allocation && $line->confirmed_at !== null
                            && $line->loadedUnitsTotal() === $loadedPartialUnits) {
                            continue;
                        }

                        $line->update([
                            'stock_pallet_id' => null,
                            'stock_peak_index' => null,
                            'loaded_pallets' => 0,
                            'loaded_peaks' => 0,
                            'loaded_partial_units' => $loadedPartialUnits,
                            'automatic_unit_allocation' => true,
                            'loading_notes' => $loadingNotes,
                            'confirmed_by' => $user->id,
                            'confirmed_at' => $confirmedAt,
                        ]);
                        $this->syncAllocations($line, []);
                        $automaticLines->push($line);

                        continue;
                    }

                    $line->update([
                        'automatic_unit_allocation' => false,
                        'stock_pallet_id' => $line->lineType() === WmsLineType::UNIT && $dispatch->client->allowsUnitStockDeficit()
                            ? ($payload['stock_pallet_id'] ?? null)
                            : ($payload['stock_pallet_id'] ?? $line->stock_pallet_id),
                        'stock_peak_index' => $payload['stock_peak_index'] ?? $line->stock_peak_index,
                        'lot' => $payload['lot'] ?? $line->lot,
                        'loaded_pallets' => $loadedPallets,
                        'loaded_peaks' => $loadedPeaks,
                        'loaded_partial_units' => $loadedPartialUnits,
                        'loading_notes' => $loadingNotes,
                        'confirmed_by' => $user->id,
                        'confirmed_at' => $confirmedAt,
                    ]);

                    $this->syncAllocations($line, $payload['allocations'] ?? []);

                    continue;
                }

                if ($removeLine) {
                    continue;
                }

                $createdLine = $dispatch->lines()->create([
                    'item_id' => $payload['item_id'],
                    'stock_pallet_id' => $payload['stock_pallet_id'] ?? null,
                    'line_type' => $payload['line_type'],
                    'stock_peak_index' => $payload['stock_peak_index'] ?? null,
                    'sku' => $payload['sku'] ?? 'Articulo',
                    'description' => $payload['description'] ?? 'Sin descripcion',
                    'lot' => $payload['lot'] ?? null,
                    'units_per_pallet' => $payload['units_per_pallet'] ?? null,
                    'units_per_peak' => $payload['units_per_peak'] ?? null,
                    'pallets' => 0,
                    'requested_units' => 0,
                    'requested_pallets' => 0,
                    'requested_peaks' => 0,
                    'loaded_pallets' => $loadedPallets,
                    'loaded_peaks' => $loadedPeaks,
                    'loaded_partial_units' => $loadedPartialUnits,
                    'loading_notes' => $loadingNotes,
                    'confirmed_by' => $user->id,
                    'confirmed_at' => $confirmedAt,
                    'is_extra_line' => true,
                ]);

                $this->syncAllocations($createdLine, $payload['allocations'] ?? []);
            }

            if ($dispatch->status === GoodsDispatch::STATUS_DRAFT) {
                $dispatch->update([
                    'status' => GoodsDispatch::STATUS_PREPARING,
                ]);
            }

            if ($dispatch->merchandiseRequest !== null && $dispatch->merchandiseRequest->status === MerchandiseRequest::STATUS_PENDING) {
                $dispatch->merchandiseRequest->update([
                    'status' => MerchandiseRequest::STATUS_PREPARING,
                    'prepared_by' => $user->id,
                    'prepared_at' => $dispatch->merchandiseRequest->prepared_at ?? now(),
                ]);
            }

            foreach ($automaticLines->sortBy('id') as $line) {
                $allocations = app(StockRotation::class)->allocateUnits($dispatch, $line);
                $this->syncAllocations($line, $allocations);
                $batchIds = [...$batchIds, ...array_column($allocations, 'stock_pallet_id')];
            }

            app(StockRotation::class)->confirm($dispatch, $user, $rotationReason, $correlationId);

            if (! $isCorrection) {
                app(StockReservations::class)->assertPreparation($dispatch, $batchIds);
            }

            if ($isCorrection) {
                $corrected = $dispatch->fresh();
                if ($corrected->merchandiseRequest !== null) {
                    $fulfillment = $this->fulfillmentService->summary($corrected->merchandiseRequest, $corrected);
                    $this->guardShipmentQuantities($corrected, $fulfillment, $previousLoadedUnits);
                }
                $this->stockAllocationService->apply($corrected, $user, $correlationId);
                if ($dispatch->merchandiseRequest?->status === MerchandiseRequest::STATUS_SENT) {
                    app(StockReservations::class)->releaseOrder($dispatch->merchandiseRequest, $user, 'Rectificación de salida de pedido cerrado');
                }
                $dispatch->update([
                    'stock_applied_at' => now(),
                    'stock_applied_by' => $user->id,
                    'warehouse_stock_applied_at' => now(),
                    'warehouse_stock_applied_by' => $user->id,
                ]);

                $this->audit->record(
                    event: 'goods_dispatch_corrected_after_sent',
                    module: 'goods_dispatches',
                    description: 'Albaran de salida corregido por superadmin y stock recalculado.',
                    auditable: $dispatch,
                    subject: $dispatch->merchandiseRequest,
                    user: $user,
                    clientId: $dispatch->client_id,
                    newValues: ['status' => $dispatch->status, 'stock_recalculated' => true],
                    correlationId: $correlationId,
                    severity: 'warning',
                );
            }

            $sites = StockPallet::query()->where('client_id', $dispatch->client_id)->whereKey($batchIds)->with('location')
                ->get()->map(fn (StockPallet $batch) => $batch->stockWarehouseId())->filter()->unique()->values();
            $actual = $dispatch->fresh(['lines.allocations']);

            $this->audit->record(
                event: 'goods_dispatch_loading_confirmed',
                module: 'goods_dispatches',
                description: 'Carga real de la salida confirmada.',
                auditable: $dispatch,
                subject: $dispatch->merchandiseRequest,
                user: $user,
                clientId: $dispatch->client_id,
                oldValues: $beforeLoading,
                newValues: ['line_count' => count($linePayload), 'status' => $actual->status, 'quantity_units' => $actual->loadedUnitsCount()],
                metadata: ['warehouse_id' => $sites->count() === 1 ? $sites->first() : null, 'warehouse_ids' => $sites->all()],
                correlationId: $correlationId,
            );
        });

        $freshDispatch = $dispatch->fresh([
            'client',
            'lines.item',
            'merchandiseRequest',
        ]);

        if ($freshDispatch->status !== GoodsDispatch::STATUS_SENT || ! $user->isSuperAdmin()) {
            $this->notificationService->notifyLoadingConfirmed($freshDispatch, $user);
        }
    }

    private function reverseAppliedDispatchStock(GoodsDispatch $dispatch, User $user, string $correlationId): void
    {
        $returned = ReturnLine::query()->whereNotNull('goods_receipt_id')
            ->whereIn('inventory_movement_id', InventoryMovement::query()->select('id')
                ->where('source_type', $dispatch->getMorphClass())->where('source_id', $dispatch->id)
                ->where('movement_type', InventoryMovement::DISPATCH))
            ->lockForUpdate()->first(['id']);
        if ($returned) {
            throw ValidationException::withMessages([
                'dispatch' => 'Hay devoluciones contabilizadas de esta expedición. Concilia los expedientes antes de rectificar el albarán.',
            ]);
        }

        $movements = InventoryMovement::query()
            ->where('source_type', $dispatch->getMorphClass())
            ->where('source_id', $dispatch->id)
            ->where('movement_type', InventoryMovement::DISPATCH)
            ->whereNotIn('id', InventoryMovement::query()
                ->select('reversal_of_id')
                ->where('source_type', $dispatch->getMorphClass())
                ->where('source_id', $dispatch->id)
                ->where('movement_type', InventoryMovement::REVERSAL)
                ->whereNotNull('reversal_of_id'))
            ->whereNotNull('stock_pallet_id')
            ->orderBy('id')
            ->get();

        if ($movements->isEmpty()) {
            throw ValidationException::withMessages([
                'dispatch' => 'No se puede corregir esta salida porque no existe una trazabilidad de stock completa.',
            ]);
        }

        foreach ($movements as $movement) {
            $stockPallet = StockPallet::query()
                ->whereKey($movement->stock_pallet_id)
                ->lockForUpdate()
                ->first();

            if (! $stockPallet instanceof StockPallet) {
                throw ValidationException::withMessages([
                    'dispatch' => 'No se puede corregir la salida porque falta una partida de stock trazada.',
                ]);
            }

            $before = $this->movements->snapshot($stockPallet);
            StockSerials::register($stockPallet, $movement->metadata['stock_serials'] ?? [], 'dispatch');
            app(LogisticUnits::class)->restoreDispatched($stockPallet, $movement->metadata['logistic_unit_codes'] ?? []);
            $stockPallet->quantity_units = max(0, (int) $stockPallet->quantity_units - (int) $movement->units_delta);
            $stockPallet->warehouse_pallets = (float) ($stockPallet->warehouse_pallets ?? 0) - (float) $movement->warehouse_pallets_delta;

            foreach ($movement->peaks_delta ?? [] as $offset => $delta) {
                if ((int) $delta !== 0) {
                    $position = $offset + 1;
                    $stockPallet->setPeakQuantity($position, max(0, $stockPallet->peakQuantity($position) - (int) $delta));
                }
            }

            $stockPallet->save();
            $after = $this->movements->snapshot($stockPallet->fresh());
            $this->movements->record(
                before: $before,
                after: $after,
                movementType: InventoryMovement::REVERSAL,
                idempotencyKey: "dispatch-correction-reversal:{$dispatch->id}:movement:{$movement->id}:{$correlationId}",
                correlationId: $correlationId,
                source: $dispatch,
                user: $user,
                effectiveAt: now(),
                metadata: ['reason' => 'Correccion del albaran enviado.', 'reversed_movement_id' => $movement->id, ...array_intersect_key($movement->metadata ?? [], ['stock_serials' => true, 'logistic_unit_codes' => true])],
                reversalOfId: $movement->id,
            );
        }
    }

    /**
     * @param  array<int, array{
     *     stock_pallet_id?:int|null,
     *     loaded_pallets:int,
     *     loaded_partial_units:int,
     *     selected_peaks?:array<int, array{index:int, units:int}>,
     *     lot?:string|null,
     *     location_text?:string|null
     * }>  $allocations
     */
    private function syncAllocations(GoodsDispatchLine $line, array $allocations): void
    {
        $line->allocations()->delete();

        foreach ($allocations as $allocation) {
            $stockPalletId = $allocation['stock_pallet_id'] ?? null;
            $loadedPallets = (int) ($allocation['loaded_pallets'] ?? 0);
            $loadedPartialUnits = (int) ($allocation['loaded_partial_units'] ?? 0);

            if ($stockPalletId === null || ($loadedPallets <= 0 && $loadedPartialUnits <= 0)) {
                continue;
            }

            $line->allocations()->create([
                'stock_pallet_id' => $stockPalletId,
                'lot' => $allocation['lot'] ?? null,
                'location_text' => $allocation['location_text'] ?? null,
                'units_per_pallet' => $allocation['units_per_pallet'] ?? null,
                'loaded_pallets' => $loadedPallets,
                'loaded_partial_units' => $loadedPartialUnits,
                'selected_peaks' => $allocation['selected_peaks'] ?? [],
                'serial_numbers' => ($allocation['serial_numbers'] ?? []) ?: null,
                'logistic_unit_codes' => ($allocation['logistic_unit_codes'] ?? []) ?: null,
            ]);
        }

        $line->unsetRelation('allocations');
    }

    public function changeStatus(
        GoodsDispatch $dispatch,
        string $newStatus,
        User $user,
        ?string $completionMode = null,
        ?string $remainderCloseReason = null,
        ?int $manifestId = null,
    ): ?string {
        $correlationId = $this->audit->correlationId();
        $issuedDocument = null;
        try {
            $result = DB::transaction(function () use ($dispatch, $newStatus, $user, $completionMode, $remainderCloseReason, $manifestId, $correlationId, &$issuedDocument): array {
                $this->lockOrder($dispatch);
                app(StockRotation::class)->lockClient($dispatch);
                $lockedDispatch = GoodsDispatch::query()
                    ->whereKey($dispatch->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if (in_array($newStatus, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)) {
                    app(StockRotation::class)->lockForConfirmation($lockedDispatch, []);
                }
                $lockedDispatch->load([
                    'client',
                    'merchandiseRequest.lines.item',
                    'merchandiseRequest.goodsDispatches.lines.allocations',
                    'merchandiseRequest.goodsDispatches.lines.sourceRequestLine',
                    'lines.item',
                    'lines.sourceRequestLine',
                    'lines.allocations',
                ]);

                if ($lockedDispatch->status === $newStatus) {
                    return ['changed' => false, 'previous_request_status' => null];
                }

                if ($lockedDispatch->sent_at === null && in_array($newStatus, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)) {
                    app(DispatchManifestWorkflow::class)->guardDeparture($lockedDispatch, $manifestId);
                    app(OrderProcesses::class)->guardDeparture($lockedDispatch);
                    VehicleType::requireForClient($lockedDispatch->client, $lockedDispatch->vehicle_type);
                    TransportMode::requireComplete($lockedDispatch);
                }
                if ($newStatus === GoodsDispatch::STATUS_CANCELLED) {
                    app(DispatchManifestWorkflow::class)->guardPreparationChange($lockedDispatch);
                }

                $previousDispatchStatus = $lockedDispatch->status;
                $shouldIssueDeca = config('deca.dispatch.enabled') && $lockedDispatch->sent_at === null
                    && in_array($newStatus, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)
                    && $lockedDispatch->deca_document_id === null;
                $this->guardStatusTransition($lockedDispatch, $newStatus);
                $merchandiseRequest = $lockedDispatch->merchandiseRequest;
                $previousRequestStatus = $merchandiseRequest?->status;
                $isDeparture = in_array($newStatus, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true);
                $fulfillment = $isDeparture && $merchandiseRequest !== null
                    ? $this->fulfillmentService->summary($merchandiseRequest, $lockedDispatch)
                    : null;
                $dispatchPayload = [
                    'status' => $newStatus,
                ];

                if (in_array($newStatus, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true) && $lockedDispatch->sent_at === null) {
                    $dispatchPayload['sent_at'] = now();
                }

                if ($newStatus === GoodsDispatch::STATUS_COMPLETED && $lockedDispatch->completed_at === null) {
                    $dispatchPayload['completed_at'] = now();
                }

                if ($isDeparture && ! $lockedDispatch->hasStockApplied()) {
                    if ($fulfillment !== null) {
                        $this->guardShipmentQuantities($lockedDispatch, $fulfillment);
                    }
                    $this->stockAllocationService->apply($lockedDispatch, $user, $correlationId);

                    $dispatchPayload['stock_applied_at'] = now();
                    $dispatchPayload['stock_applied_by'] = $user->id;
                    $dispatchPayload['warehouse_stock_applied_at'] = now();
                    $dispatchPayload['warehouse_stock_applied_by'] = $user->id;
                }

                $lockedDispatch->update($dispatchPayload);

                $this->audit->record(
                    event: 'goods_dispatch_status_changed',
                    module: 'goods_dispatches',
                    description: "Estado de salida cambiado de {$previousDispatchStatus} a {$newStatus}.",
                    auditable: $lockedDispatch,
                    subject: $lockedDispatch->merchandiseRequest,
                    user: $user,
                    clientId: $lockedDispatch->client_id,
                    oldValues: ['status' => $previousDispatchStatus],
                    newValues: ['status' => $newStatus, 'stock_applied_at' => $dispatchPayload['stock_applied_at'] ?? null],
                    correlationId: $correlationId,
                    severity: in_array($newStatus, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true) ? 'important' : 'info',
                );

                app(IntegrationEvents::class)->recordShipmentChange($lockedDispatch);

                if ($merchandiseRequest === null) {
                    if ($shouldIssueDeca) {
                        $issuedDocument = app(DispatchDecaService::class)->issue($lockedDispatch, $user);
                    }

                    return ['changed' => true, 'previous_request_status' => null];
                }

                $requestPayload = [];

                if ($newStatus === MerchandiseRequest::STATUS_PREPARING) {
                    $requestPayload['status'] = MerchandiseRequest::STATUS_PREPARING;
                    $requestPayload['prepared_by'] = $user->id;
                    $requestPayload['prepared_at'] = $merchandiseRequest->prepared_at ?? now();
                }

                if ($fulfillment !== null) {
                    if ($fulfillment['has_pending_after_current'] && ! (
                        $newStatus === MerchandiseRequest::STATUS_COMPLETED
                        && $merchandiseRequest->status === MerchandiseRequest::STATUS_COMPLETED
                        && $merchandiseRequest->completed_with_shortfall
                    )) {
                        if ($completionMode === 'leave_pending') {
                            $requestPayload['status'] = MerchandiseRequest::STATUS_PARTIALLY_FULFILLED;
                        } elseif ($completionMode === 'close_remainder') {
                            if (! filled($remainderCloseReason)) {
                                throw ValidationException::withMessages([
                                    'remainder_close_reason' => 'Indica el motivo para finalizar el pedido dejando unidades pendientes.',
                                ]);
                            }

                            $requestPayload['status'] = MerchandiseRequest::STATUS_COMPLETED;
                            $requestPayload['completed_with_shortfall'] = true;
                            $requestPayload['completed_at'] = $merchandiseRequest->completed_at ?? now();
                            $requestPayload['remainder_closed_at'] = now();
                            $requestPayload['remainder_closed_by'] = $user->id;
                            $requestPayload['remainder_close_reason'] = trim((string) $remainderCloseReason);
                            $requestPayload['remainder_close_snapshot'] = $this->fulfillmentService->closureSnapshot($fulfillment);
                        } else {
                            throw ValidationException::withMessages([
                                'completion_mode' => 'La carga no cubre todo el pedido. Elige dejar el resto pendiente o finalizarlo con motivo.',
                            ]);
                        }
                    } else {
                        $requestPayload['status'] = $newStatus;

                        if ($newStatus === MerchandiseRequest::STATUS_COMPLETED && $merchandiseRequest->completed_at === null) {
                            $requestPayload['completed_at'] = now();
                        }
                    }

                    if ($merchandiseRequest->shipped_at === null) {
                        $requestPayload['shipped_by'] = $user->id;
                        $requestPayload['shipped_at'] = now();
                    }
                }

                if ($newStatus === MerchandiseRequest::STATUS_CANCELLED) {
                    if (! $this->hasOtherFinalizedShipment($lockedDispatch)) {
                        $requestPayload['status'] = MerchandiseRequest::STATUS_CANCELLED;
                        $requestPayload['cancelled_at'] = $merchandiseRequest->cancelled_at ?? now();
                    } elseif (in_array($merchandiseRequest->status, [MerchandiseRequest::STATUS_PENDING, MerchandiseRequest::STATUS_PREPARING], true)
                        && $merchandiseRequest->remainder_closed_at === null
                        && $this->fulfillmentService->summary($merchandiseRequest, $lockedDispatch)['has_pending_before_current']) {
                        $requestPayload['status'] = MerchandiseRequest::STATUS_PARTIALLY_FULFILLED;
                    }
                }

                if ($requestPayload !== []) {
                    $merchandiseRequest->update($requestPayload);

                    if (in_array($merchandiseRequest->status, [
                        MerchandiseRequest::STATUS_SENT, MerchandiseRequest::STATUS_COMPLETED, MerchandiseRequest::STATUS_CANCELLED,
                    ], true)) {
                        app(StockReservations::class)->releaseOrder(
                            $merchandiseRequest, $user, $remainderCloseReason ?: 'Cierre del pedido',
                        );
                    }
                }

                $this->audit->record(
                    event: 'merchandise_request_status_changed',
                    module: 'merchandise_requests',
                    description: "Estado de pedido cambiado de {$previousRequestStatus} a ".($requestPayload['status'] ?? $merchandiseRequest->status).' desde su salida.',
                    auditable: $merchandiseRequest,
                    subject: $lockedDispatch,
                    user: $user,
                    clientId: $merchandiseRequest->client_id,
                    oldValues: ['status' => $previousRequestStatus],
                    newValues: ['status' => $requestPayload['status'] ?? $merchandiseRequest->status],
                    correlationId: $correlationId,
                    severity: in_array($requestPayload['status'] ?? null, [MerchandiseRequest::STATUS_SENT, MerchandiseRequest::STATUS_COMPLETED], true) ? 'important' : 'info',
                );

                if ($shouldIssueDeca) {
                    $issuedDocument = app(DispatchDecaService::class)->issue($lockedDispatch, $user);
                }

                return ['changed' => true, 'previous_request_status' => $previousRequestStatus, 'request_status' => $requestPayload['status'] ?? $merchandiseRequest->status];
            });
        } catch (\Throwable $exception) {
            app(DispatchDecaService::class)->discardRolledBackDocument($issuedDocument);
            throw $exception;
        }

        if ($result['changed'] && $result['previous_request_status'] !== null) {
            $this->notificationService->notifyDispatchStatusChanged(
                $dispatch->fresh(['merchandiseRequest']),
                $result['previous_request_status'],
                $result['request_status'] ?? $newStatus,
            );
        }

        return null;
    }

    public function applyMissingStock(GoodsDispatch $dispatch): bool
    {
        return DB::transaction(function () use ($dispatch): bool {
            $this->lockOrder($dispatch);
            app(StockRotation::class)->lockClient($dispatch);
            $correlationId = $this->audit->correlationId();
            $lockedDispatch = GoodsDispatch::query()
                ->whereKey($dispatch->id)
                ->lockForUpdate()
                ->firstOrFail();
            app(StockRotation::class)->lockForConfirmation($lockedDispatch, []);
            $lockedDispatch->load(['client', 'merchandiseRequest', 'lines.item']);

            if (! in_array($lockedDispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)) {
                throw ValidationException::withMessages([
                    'dispatch' => 'Solo se puede reparar una salida enviada o completada.',
                ]);
            }

            if ($lockedDispatch->hasStockApplied()) {
                return false;
            }

            $this->ensureDeliveryNoteCanBeGenerated($lockedDispatch);
            $this->stockAllocationService->apply($lockedDispatch, null, $correlationId);
            $lockedDispatch->update([
                'stock_applied_at' => now(),
                'stock_applied_by' => null,
                'warehouse_stock_applied_at' => now(),
                'warehouse_stock_applied_by' => null,
            ]);

            $this->audit->record(
                event: 'goods_dispatch_stock_repaired',
                module: 'goods_dispatches',
                description: 'Descuento de stock faltante aplicado mediante reparacion.',
                auditable: $lockedDispatch,
                clientId: $lockedDispatch->client_id,
                correlationId: $correlationId,
                source: 'command',
                severity: 'warning',
            );

            return true;
        });
    }

    public function repairWarehouseStock(GoodsDispatch $dispatch): bool
    {
        return DB::transaction(function () use ($dispatch): bool {
            $this->lockOrder($dispatch);
            app(StockRotation::class)->lockClient($dispatch);
            $correlationId = $this->audit->correlationId();
            $lockedDispatch = GoodsDispatch::query()
                ->whereKey($dispatch->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedDispatch->load(['client', 'lines.item']);

            if (! $lockedDispatch->hasStockApplied()) {
                throw ValidationException::withMessages([
                    'dispatch' => 'La salida no tiene aplicado el descuento de unidades; usa primero la reparacion normal.',
                ]);
            }

            if ($lockedDispatch->hasWarehouseStockApplied()) {
                return false;
            }

            $this->stockAllocationService->applyWarehousePalletsOnly($lockedDispatch, null, $correlationId);
            $lockedDispatch->update([
                'warehouse_stock_applied_at' => now(),
                'warehouse_stock_applied_by' => null,
            ]);

            $this->audit->record(
                event: 'goods_dispatch_warehouse_stock_repaired',
                module: 'goods_dispatches',
                description: 'Contador de pallets de almacen reparado para una salida historica.',
                auditable: $lockedDispatch,
                clientId: $lockedDispatch->client_id,
                correlationId: $correlationId,
                source: 'command',
                severity: 'warning',
            );

            return true;
        });
    }

    public function ensureDeliveryNoteCanBeGenerated(GoodsDispatch $dispatch): void
    {
        $dispatch->loadMissing(['client', 'lines.sourceRequestLine', 'lines.allocations', 'merchandiseRequest']);

        if (! $dispatch->hasConfirmedLoading()) {
            throw ValidationException::withMessages([
                'dispatch' => 'Debes confirmar primero las cantidades realmente cargadas antes de generar el albaran.',
            ]);
        }

        if ($dispatch->lines->isEmpty()) {
            throw ValidationException::withMessages([
                'dispatch' => 'La salida no tiene lineas y no puede generar un albaran.',
            ]);
        }

        if (! $dispatch->hasDeliveredLine()) {
            throw ValidationException::withMessages([
                'dispatch' => 'La salida no tiene ninguna línea cargada con pallets o picos superiores a cero.',
            ]);
        }

    }

    public function ensureRequiredUnitsCovered(GoodsDispatch $dispatch, string $field = 'dispatch'): void
    {
        $dispatch->loadMissing(['lines.sourceRequestLine', 'lines.allocations']);

        $messages = $dispatch->lines
            ->filter(function (GoodsDispatchLine $line): bool {
                $requiredUnits = $line->requiredUnits();

                return $requiredUnits !== null && $line->loadedUnitsTotal() < $requiredUnits;
            })
            ->map(function (GoodsDispatchLine $line): string {
                return 'No se puede confirmar la carga. La referencia '.$line->sku
                    .' necesita cubrir al menos '.number_format((int) $line->requiredUnits(), 0, ',', '.')
                    .' unidades y solo se han cargado '.number_format($line->loadedUnitsTotal(), 0, ',', '.').'.';
            })
            ->values()
            ->all();

        if ($messages !== []) {
            throw ValidationException::withMessages([
                $field => implode(' ', $messages),
            ]);
        }
    }

    private function lockOrder(GoodsDispatch $dispatch): void
    {
        if ($dispatch->merchandise_request_id !== null) {
            MerchandiseRequest::query()->lockForUpdate()->findOrFail($dispatch->merchandise_request_id);
        }
    }

    private function hasOtherFinalizedShipment(GoodsDispatch $dispatch): bool
    {
        return $dispatch->merchandiseRequest->goodsDispatches->contains(fn (GoodsDispatch $previous): bool => $previous->id !== $dispatch->id
            && $previous->client_id === $dispatch->client_id
            && in_array($previous->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true));
    }

    /**
     * @param  array<string, mixed>  $fulfillment
     * @param  array<int, int>  $previousLoadedUnits
     */
    private function guardShipmentQuantities(GoodsDispatch $dispatch, array $fulfillment, array $previousLoadedUnits = []): void
    {
        $isContinuation = $this->hasOtherFinalizedShipment($dispatch);

        foreach ($fulfillment['lines'] as $row) {
            $line = $row['request_line'];
            $authorized = $line->logistics_authorization['authorized_units'] ?? null;

            // The first classic shipment can record an operational difference in pallets or peaks.
            if ($row['current_units'] === 0 || (! $isContinuation && $line->lineType() !== WmsLineType::UNIT && $authorized === null)) {
                continue;
            }

            $limit = $authorized ?? max($line->requestedUnitsTotal(), $line->requiredUnits() ?? 0);
            $previousTotal = $row['served_units'] + ($previousLoadedUnits[$line->id] ?? 0);
            $ceiling = max($limit, $previousTotal);

            if ($ceiling < $row['served_units'] + $row['current_units']) {
                throw ValidationException::withMessages([
                    'dispatch' => 'La carga de '.($line->item?->sku ?? $line->sku).' supera las unidades pendientes autorizadas.',
                ]);
            }
        }
    }

    private function guardStatusTransition(GoodsDispatch $dispatch, string $newStatus): void
    {
        $allowedTransitions = [
            GoodsDispatch::STATUS_DRAFT => [GoodsDispatch::STATUS_PREPARING, GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED, GoodsDispatch::STATUS_CANCELLED],
            GoodsDispatch::STATUS_PREPARING => [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED, GoodsDispatch::STATUS_CANCELLED],
            GoodsDispatch::STATUS_SENT => [GoodsDispatch::STATUS_COMPLETED],
            GoodsDispatch::STATUS_COMPLETED => [],
            GoodsDispatch::STATUS_CANCELLED => [],
        ];

        if (! in_array($newStatus, $allowedTransitions[$dispatch->status] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => 'La transicion solicitada no es valida y podria desalinear la salida del stock aplicado.',
            ]);
        }

        if ($newStatus === GoodsDispatch::STATUS_CANCELLED && $dispatch->client->stock_reservations_enabled_at !== null
            && ($dispatch->hasStockApplied() || $dispatch->lines->contains(fn (GoodsDispatchLine $line): bool => $line->hasActualLoadedQuantity()))) {
            throw ValidationException::withMessages([
                'status' => 'Revisa la carga registrada antes de cancelar una expedición.',
            ]);
        }
        if (in_array($newStatus, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)) {
            if (! $dispatch->hasConfirmedLoading()) {
                throw ValidationException::withMessages([
                    'status' => 'Debes confirmar las lineas cargadas antes de marcar la salida como enviada o completada.',
                ]);
            }

            if (! $dispatch->hasDeliveredLine()) {
                throw ValidationException::withMessages([
                    'status' => 'Debes tener al menos una línea cargada con pallets o picos mayores que cero antes de enviar o completar la salida.',
                ]);
            }

            $this->ensureDeliveryNoteCanBeGenerated($dispatch);
        }
    }
}
