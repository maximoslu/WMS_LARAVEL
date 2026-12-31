<?php

namespace App\Services\GoodsReceipts;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\StockBatchIdentityService;
use App\Services\Stock\StockSerials;
use App\Support\Stock\StockBatchIdentity;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class ReceiptQuarantine
{
    public const PENDING_RECEIPT_STATES = [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW];

    public function __construct(
        private readonly TaskAccess $access,
        private readonly AuditLogService $audit,
        private readonly InventoryMovementService $movements,
        private readonly StockBatchIdentityService $identities,
        private readonly LocationCapacityLock $locationLock,
        private readonly OperationalCapacity $operationalCapacity,
        private readonly LocationAccreditation $locationAccreditation,
    ) {}

    public function record(
        User $actor, GoodsReceipt $receipt, GoodsReceiptLine $line, int $quantity, string $reason,
        UploadedFile $evidence, string $operationKey, ?string $linkedPrivatePath = null,
    ): ReceiptQuarantineCase {
        $reason = $this->reason($reason, $operationKey);
        $operationKey = strtolower($operationKey);
        Validator::make(
            ['quantity' => $quantity, 'evidence' => $evidence],
            ['quantity' => ['required', 'integer', 'min:1'], 'evidence' => ['required', 'file', 'mimes:jpeg,png,pdf', 'max:10240']],
        )->validate();
        $hash = hash_file('sha256', $evidence->getPathname());
        if ($hash === false) {
            $this->invalid('evidence', 'No se pudo leer la evidencia.');
        }

        $storedPath = null;
        try {
            return DB::transaction(function () use ($actor, $receipt, $line, $quantity, $reason, $evidence, $operationKey, $hash, $linkedPrivatePath, &$storedPath): ReceiptQuarantineCase {
                $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);
                $line = $receipt->lines()->with(['item', 'location'])->lockForUpdate()->findOrFail($line->id);
                $warehouseId = $this->lineWarehouse($receipt, $line);
                abort_unless($warehouseId !== null, 404);
                $actor = $this->authorizeScope($actor, $receipt, $warehouseId, lock: true);

                $existing = $receipt->quarantineCases()->where('goods_receipt_line_id', $line->id)->lockForUpdate()->first();
                if ($existing !== null) {
                    abort_unless($existing->operation_key === $operationKey && $existing->recorded_by === $actor->id
                        && $existing->quantity_units === $quantity && $existing->reason === $reason
                        && hash_equals($existing->evidence_hash, $hash), 409, 'La línea ya tiene un registro de daño diferente.');

                    return $existing;
                }

                abort_unless($this->isPending($receipt), 409, 'El daño se registra antes de confirmar la entrada.');
                if ((int) $line->quantity_units !== $quantity) {
                    $this->invalid('quantity', 'Separa la mercancía dañada en su propia línea y registra la cantidad completa de esa línea.');
                }

                if ($linkedPrivatePath !== null) {
                    $returnLine = $receipt->returnLine()->first();
                    abort_unless($returnLine && $returnLine->evidence_path === $linkedPrivatePath
                        && hash_equals($returnLine->evidence_hash, $hash), 409, 'La evidencia debe pertenecer a la inspección de la devolución.');
                }
                $storedPath = $linkedPrivatePath ?? $evidence->store('receipt-quarantine', 'local');
                if ($storedPath === false) {
                    throw new RuntimeException('No se pudo guardar la evidencia privada.');
                }

                $case = new ReceiptQuarantineCase;
                $case->forceFill([
                    'goods_receipt_id' => $receipt->id,
                    'goods_receipt_line_id' => $line->id,
                    'warehouse_id' => $warehouseId,
                    'quantity_units' => $quantity,
                    'status' => ReceiptQuarantineCase::PENDING,
                    'reason' => $reason,
                    'evidence_path' => $storedPath,
                    'evidence_mime' => $evidence->getMimeType(),
                    'evidence_hash' => $hash,
                    'operation_key' => $operationKey,
                    'recorded_by' => $actor->id,
                ])->save();
                $this->audit->record('receipt_damage_recorded', 'goods_receipts', 'Daño registrado en una línea segregada.',
                    auditable: $case, subject: $receipt, user: $actor, clientId: $receipt->client_id,
                    newValues: ['line_id' => $line->id, 'quantity_units' => $quantity, 'reason' => $reason, 'status' => $case->status],
                    metadata: ['operation_key' => $operationKey, 'evidence_sha256' => $hash]);

                return $case;
            });
        } catch (Throwable $exception) {
            if ($linkedPrivatePath === null && is_string($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }
    }

    /** @return Collection<int, ReceiptQuarantineCase> */
    public function pendingForApply(GoodsReceipt $receipt, User $actor): Collection
    {
        $cases = $receipt->quarantineCases()->orderBy('id')->lockForUpdate()->get();
        foreach ($cases as $case) {
            $line = $receipt->lines->find($case->goods_receipt_line_id);
            if ($case->status !== ReceiptQuarantineCase::PENDING || ! $line
                || (int) $line->quantity_units !== $case->quantity_units
                || $this->lineWarehouse($receipt, $line) !== (int) $case->warehouse_id) {
                $this->invalid('goods_receipt', 'El daño registrado ya no coincide con la entrada.');
            }
            $this->authorizeScope($actor, $receipt, (int) $case->warehouse_id, lock: true);
        }

        return $cases->keyBy('goods_receipt_line_id');
    }

    public function markHeld(ReceiptQuarantineCase $case, StockPallet $batch, GoodsReceipt $receipt, User $actor, string $correlationId): void
    {
        $case->forceFill(['status' => ReceiptQuarantineCase::HELD, 'stock_pallet_id' => $batch->id, 'held_at' => now()])->save();
        $this->audit->record('receipt_quarantine_held', 'goods_receipts', 'Mercancía contabilizada en cuarentena.',
            auditable: $case, subject: $receipt, user: $actor, clientId: $receipt->client_id,
            oldValues: ['status' => ReceiptQuarantineCase::PENDING],
            newValues: ['status' => $case->status, 'stock_pallet_id' => $batch->id, 'quantity_units' => $case->quantity_units],
            correlationId: $correlationId);
    }

    /** @param (Closure(StockPallet, ?Location): void)|null $verifyPrecondition */
    public function release(
        User $actor, GoodsReceipt $receipt, ReceiptQuarantineCase $case, string $reason, string $operationKey,
        ?int $returnDestination = null, bool $returnWorkflow = false, ?Closure $verifyPrecondition = null,
        bool $requireAvailableDestination = false,
    ): ReceiptQuarantineCase {
        $reason = $this->reason($reason, $operationKey);
        $operationKey = strtolower($operationKey);

        return DB::transaction(function () use ($actor, $receipt, $case, $reason, $operationKey, $returnDestination, $returnWorkflow, $verifyPrecondition, $requireAvailableDestination): ReceiptQuarantineCase {
            $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);
            $case = $receipt->quarantineCases()->lockForUpdate()->findOrFail($case->id);
            $actor = $this->authorizeCase($actor, $receipt, $case, true);
            abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);
            abort_unless($receipt->returnLine()->exists() === $returnWorkflow, 409, 'Resuelve la cuarentena desde el expediente de devolución.');

            if ($case->status === ReceiptQuarantineCase::RELEASED) {
                abort_unless($case->release_operation_key === $operationKey && $case->released_by === $actor->id
                    && $case->release_reason === $reason, 409, 'La cuarentena ya se resolvió con otra decisión.');

                return $case;
            }

            abort_unless($case->status === ReceiptQuarantineCase::HELD && $receipt->isConfirmed() && $receipt->hasStockApplied(), 409);
            $target = StockPallet::query()->where('client_id', $receipt->client_id)->findOrFail($case->stock_pallet_id);
            $locations = $this->locationLock->acquire(array_values(array_unique(array_filter([$target->location_id, $returnDestination]))), (int) $case->warehouse_id)->keyBy('id');
            $location = $locations->get($target->location_id);
            $destination = $returnDestination === null ? $location : $locations->get($returnDestination);
            abort_if($returnDestination !== null && (! $receipt->returnLine()->exists() || ! $destination?->active), 409);
            $blockedIdentity = StockBatchIdentity::fromStockPallet($target);
            $attributes = ['status' => StockPallet::STATUS_AVAILABLE, 'stock_category' => StockPallet::CATEGORY_IN_USE, 'blocked_reason' => null];
            $relocation = $destination !== null && $destination->id !== $target->location_id
                ? ['location_id' => $destination->id, 'location_text' => $destination->code] : [];
            $availableIdentity = StockBatchIdentity::fromStockPallet((clone $target)->forceFill($attributes + $relocation));
            $this->identities->lockIdentities([$blockedIdentity, $availableIdentity]);
            $batch = StockPallet::query()->with(['client', 'item', 'location.warehouse'])->where('client_id', $receipt->client_id)
                ->lockForUpdate()->findOrFail($target->id);

            abort_unless($batch->active && $batch->status === StockPallet::STATUS_BLOCKED
                && $batch->blocked_reason === $case->batchMarker() && (int) $batch->quantity_units === $case->quantity_units
                && (int) $batch->goods_receipt_id === $receipt->id
                && ($batch->location_id === null || ($location !== null && (int) $batch->location_id === $location->id))
                && StockBatchIdentity::fromStockPallet($batch)->hash() === $blockedIdentity->hash(),
                409, 'La partida requiere conciliación antes de liberar la cuarentena.');
            abort_unless($batch->item?->isOperational() && (int) $batch->item->client_id === (int) $receipt->client_id
                && $batch->item->stock_category === Item::CATEGORY_IN_USE, 409, 'El artículo sigue bloqueado o fuera de uso.');
            $destinationUse = $destination === null ? null : $this->locationAccreditation->operationalUse($destination, currentRead: true);
            if ($requireAvailableDestination && $destinationUse !== LocationUse::Available) {
                $this->invalid('reason', 'La ubicación de destino debe estar acreditada para stock disponible.');
            }
            if (in_array($destinationUse, [LocationUse::Quarantine, ...($returnDestination === null ? [] : [LocationUse::Blocked])], true)) {
                $this->invalid('reason', 'La partida sigue en una zona acreditada de cuarentena. Mantén la retención y coordina un traslado autorizado antes de liberarla.');
            }

            if ($returnWorkflow && $this->identities->getAfterLock($availableIdentity)->isNotEmpty()) {
                $this->invalid('reason', 'Ya existe una partida equivalente en ese destino. Selecciona una ubicación libre para conservar la trazabilidad.');
            }
            if ($verifyPrecondition !== null) {
                $verifyPrecondition($batch, $location);
            }
            $before = $this->movements->snapshot($batch);
            $correlationId = $this->audit->correlationId();
            if ($relocation !== []) {
                $this->operationalCapacity->assertAdmission(
                    $destination,
                    $batch->item,
                    $this->operationalCapacity->stockLoad($batch),
                    'reason',
                );
                StockPallet::query()->whereKey($batch->id)->update($relocation);
                $moved = $this->movements->snapshot($batch->refresh());
                $this->movements->record(
                    before: $before, after: $moved, movementType: InventoryMovement::TRANSFER,
                    idempotencyKey: "receipt-quarantine:{$case->id}:relocate", correlationId: $correlationId,
                    source: $receipt, sourceLine: $case->receiptLine, user: $actor,
                    metadata: ['quarantine_case_id' => $case->id, 'reason' => $reason],
                );
                $before = $moved;
            }
            // Keep the exact composition and avoid the generic write guard.
            StockPallet::query()->whereKey($batch->id)->update($attributes);
            $after = $this->movements->snapshot($batch->refresh());
            $this->movements->record(
                before: $before, after: $after, movementType: InventoryMovement::UNBLOCK,
                idempotencyKey: "receipt-quarantine:{$case->id}:release", correlationId: $correlationId,
                source: $receipt, sourceLine: $case->receiptLine, user: $actor,
                metadata: ['quarantine_case_id' => $case->id, 'reason' => $reason, 'operation_key' => $operationKey],
            );
            $case->forceFill([
                'status' => ReceiptQuarantineCase::RELEASED, 'release_reason' => $reason,
                'release_operation_key' => $operationKey, 'released_at' => now(), 'released_by' => $actor->id,
            ])->save();
            $this->audit->record('receipt_quarantine_released', 'goods_receipts', 'Administración liberó una partida de cuarentena.',
                auditable: $case, subject: $receipt, user: $actor, clientId: $receipt->client_id,
                oldValues: ['status' => ReceiptQuarantineCase::HELD], newValues: ['status' => $case->status, 'reason' => $reason],
                metadata: ['operation_key' => $operationKey], correlationId: $correlationId);

            return $case;
        }, 3);
    }

    public function discardReturn(User $actor, GoodsReceipt $receipt, ReceiptQuarantineCase $case, string $reason, string $operationKey): void
    {
        $reason = $this->reason($reason, $operationKey);
        DB::transaction(function () use ($actor, $receipt, $case, $reason, $operationKey): void {
            $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);
            $case = $receipt->quarantineCases()->lockForUpdate()->findOrFail($case->id);
            $actor = $this->authorizeCase($actor, $receipt, $case, true);
            abort_unless($actor->canAccessRole(Role::ADMINISTRACION) && $receipt->returnLine()->exists()
                && $case->status === ReceiptQuarantineCase::HELD && $receipt->hasStockApplied(), 409);
            $batch = StockPallet::query()->lockForUpdate()->findOrFail($case->stock_pallet_id);
            abort_unless($batch->active && $batch->client_id === $receipt->client_id && $batch->goods_receipt_id === $receipt->id
                && $batch->blocked_reason === $case->batchMarker() && $batch->quantity_units === $case->quantity_units
                && $batch->logisticUnits()->inStock()->lockForUpdate()->first(['id']) === null, 409);
            $before = $this->movements->snapshot($batch);
            $serials = $case->receiptLine->serial_numbers ?? [];
            StockSerials::take($batch, $serials, $batch->quantity_units, 'return', $case->goods_receipt_line_id);
            $zeroPeaks = array_fill_keys(array_map(fn (int $number) => 'peak_'.$number, range(1, StockPallet::MAX_PEAK_COLUMNS)), 0);
            StockPallet::query()->whereKey($batch->id)->update([
                'active' => false, 'quantity_units' => 0, 'full_pallets' => 0, 'peaks_count' => 0, 'warehouse_pallets' => 0,
                ...$zeroPeaks,
            ]);
            $correlation = $this->audit->correlationId();
            $this->movements->record(
                before: $before, after: $this->movements->snapshot($batch->refresh()), movementType: InventoryMovement::MANUAL_ADJUSTMENT,
                idempotencyKey: "receipt-quarantine:{$case->id}:reject-return", correlationId: $correlation,
                source: $receipt, sourceLine: $case->receiptLine, user: $actor,
                metadata: ['quarantine_case_id' => $case->id, 'reason' => $reason, 'operation_key' => $operationKey, 'serial_numbers' => $serials],
                sourceLabel: 'return_quarantine_rejection',
            );
            $case->forceFill([
                'status' => ReceiptQuarantineCase::REJECTED, 'release_reason' => $reason,
                'release_operation_key' => $operationKey, 'released_at' => now(), 'released_by' => $actor->id,
            ])->save();
            $this->audit->record('return_quarantine_rejected', 'goods_receipts', 'Retirada autorizada de la partida rechazada.',
                auditable: $case, subject: $receipt, user: $actor, clientId: $receipt->client_id,
                newValues: ['status' => $case->status, 'reason' => $reason], correlationId: $correlation);
        }, 3);
    }

    public function cancelPending(User $actor, GoodsReceipt $receipt): void
    {
        $cases = $receipt->quarantineCases()->where('status', ReceiptQuarantineCase::PENDING)->orderBy('id')->lockForUpdate()->get();
        foreach ($cases as $case) {
            $actor = $this->authorizeCase($actor, $receipt, $case, true);
            $case->forceFill(['status' => ReceiptQuarantineCase::CANCELLED])->save();
            $this->audit->record('receipt_quarantine_cancelled', 'goods_receipts', 'Registro de daño cancelado con el albarán.',
                auditable: $case, subject: $receipt, user: $actor, clientId: $receipt->client_id,
                oldValues: ['status' => ReceiptQuarantineCase::PENDING], newValues: ['status' => $case->status]);
        }
    }

    public function authorizeCase(User $actor, GoodsReceipt $receipt, ReceiptQuarantineCase $case, bool $lock = false): User
    {
        abort_unless((int) $case->goods_receipt_id === (int) $receipt->id, 404);

        return $this->authorizeScope($actor, $receipt, (int) $case->warehouse_id, $lock);
    }

    public function canRecord(User $actor, GoodsReceipt $receipt, GoodsReceiptLine $line): bool
    {
        $warehouseId = $this->lineWarehouse($receipt, $line);

        return $this->isPending($receipt) && $warehouseId !== null && $actor->canAccessRole(Role::ALMACEN)
            && $this->access->allows($actor, $receipt->client_id, $warehouseId);
    }

    public function isPending(GoodsReceipt $receipt): bool
    {
        return ! $receipt->hasStockApplied() && in_array($receipt->status, self::PENDING_RECEIPT_STATES, true);
    }

    private function lineWarehouse(GoodsReceipt $receipt, GoodsReceiptLine $line): ?int
    {
        $notice = $receipt->inboundNotice;
        $location = $line->location_id === null ? null : $line->location;
        if (($line->item_id !== null && (int) $line->item?->client_id !== (int) $receipt->client_id)
            || ($receipt->inbound_notice_id !== null && (! $notice || (int) $notice->client_id !== (int) $receipt->client_id))
            || ($line->location_id !== null && ! $location?->active)
            || ($notice && $location && (int) $location->warehouse_id !== (int) $notice->warehouse_id)) {
            return null;
        }

        $warehouseId = $notice?->warehouse_id ?? $location?->warehouse_id;

        return $warehouseId === null ? null : (int) $warehouseId;
    }

    private function authorizeScope(User $actor, GoodsReceipt $receipt, int $warehouseId, bool $lock): User
    {
        $actor = $this->access->actor($actor);
        abort_unless($this->access->allows($actor, $receipt->client_id, $warehouseId, $lock), 404);

        return $actor;
    }

    private function reason(string $reason, string $operationKey): string
    {
        if (! Str::isUuid($operationKey)) {
            $this->invalid('operation_key', 'Se requiere un identificador de operación UUID.');
        }

        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 1000) {
            $this->invalid('reason', 'Indica un motivo de hasta 1.000 caracteres.');
        }

        return $reason;
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
