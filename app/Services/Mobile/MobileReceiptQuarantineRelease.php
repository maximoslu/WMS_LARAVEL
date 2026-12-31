<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Mobile\MobileProblem;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockBatchIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobileReceiptQuarantineRelease
{
    public const OPERATION = 'receipts.quarantine.release';

    public function __construct(
        private readonly ReceiptQuarantine $quarantine,
        private readonly TaskAccess $access,
        private readonly LocationAccreditation $accreditation,
    ) {}

    /** @param Builder<GoodsReceipt> $visible */
    public function context(User $actor, Builder $visible, int $clientId, int $warehouseId, int $caseId): array
    {
        return DB::transaction(function () use ($actor, $visible, $clientId, $warehouseId, $caseId): array {
            [$receipt, $case] = $this->record($actor, $visible, $clientId, $warehouseId, $caseId);
            $line = $this->heldLine($receipt, $case);
            $batch = StockPallet::query()->with(['item', 'location'])->where('client_id', $clientId)->findOrFail($case->stock_pallet_id);
            abort_if($batch->location !== null && $this->accreditation->operationalUse($batch->location) === LocationUse::Quarantine, 409);

            return $this->checkedContext($receipt, $case, $line, $batch, $batch->location);
        });
    }

    /**
     * The caller locks the actor and session until the canonical release and its acknowledgement commit.
     *
     * @param  Builder<GoodsReceipt>  $visible
     */
    public function release(User $actor, Builder $visible, int $clientId, int $warehouseId, int $caseId, string $key, string $precondition, string $reason): array
    {
        [$receipt, $case] = $this->record($actor, $visible, $clientId, $warehouseId, $caseId, lock: true);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $case->id, $precondition, $reason], JSON_THROW_ON_ERROR));
        $operations = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $clientId, 'warehouse_id' => $warehouseId,
                'operation' => self::OPERATION, 'subject_id' => $case->id, 'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $operation = (clone $operations)->sharedLock()->firstOrFail();
            abort_unless((int) $operation->actor_id === $actor->id && (int) $operation->client_id === $clientId
                && (int) $operation->warehouse_id === $warehouseId, 404);
            if ($operation->operation !== self::OPERATION || (int) $operation->subject_id !== $case->id
                || ! hash_equals($operation->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($operation, $receipt, $case);
        }

        $line = $this->heldLine($receipt, $case, currentRead: true);
        $released = $this->quarantine->release(
            $actor, $receipt, $case, $reason, $key,
            verifyPrecondition: function (StockPallet $batch, ?Location $location) use ($receipt, $case, $line, $precondition): void {
                $current = $this->checkedContext($receipt, $case, $line, $batch, $location);
                abort_unless(hash_equals($current['precondition'], $precondition), 409);
            },
        );
        $movement = InventoryMovement::query()->where('idempotency_key', 'receipt-quarantine:'.$case->id.':release')
            ->sharedLock()->firstOrFail();
        $operations->update([
            'inventory_movement_id' => $movement->id, 'correlation_id' => $movement->correlation_id,
            'completed_at' => $released->getRawOriginal('released_at'),
        ]);

        return $this->receipt($operations->sharedLock()->firstOrFail(), $receipt, $released, $movement);
    }

    /** @param Builder<GoodsReceipt> $visible */
    public function operation(User $actor, Builder $visible, int $clientId, int $warehouseId, int $caseId, string $key): array
    {
        [$receipt, $case] = $this->record($actor, $visible, $clientId, $warehouseId, $caseId, lock: true);
        $operation = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $case->id)->where('actor_id', $actor->id)->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
            ->sharedLock()->firstOrFail();

        return $this->receipt($operation, $receipt, $case);
    }

    /** @param Builder<GoodsReceipt> $visible */
    private function record(User $actor, Builder $visible, int $clientId, int $warehouseId, int $caseId, bool $lock = false): array
    {
        abort_unless($this->access->allows($actor, $clientId, $warehouseId), 404);
        $reference = ReceiptQuarantineCase::query()->whereKey($caseId)->where('warehouse_id', $warehouseId)->firstOrFail(['goods_receipt_id']);
        $receipt = $visible->where('client_id', $clientId)->whereDoesntHave('returnLine')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($reference->goods_receipt_id);
        $case = $receipt->quarantineCases()->where('warehouse_id', $warehouseId)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($caseId);
        $this->quarantine->authorizeCase($actor, $receipt, $case, $lock);
        if ($lock) {
            abort_if($receipt->returnLine()->sharedLock()->first(['id']) !== null, 404);
            $client = Client::query()->whereKey($clientId)->where('active', true)->sharedLock()->first(['id']);
            $warehouse = Warehouse::query()->whereKey($warehouseId)->where('active', true)
                ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $clientId))
                ->sharedLock()->first(['id']);
            abort_unless($client !== null && $warehouse !== null, 404);
        }

        return [$receipt, $case];
    }

    private function heldLine(GoodsReceipt $receipt, ReceiptQuarantineCase $case, bool $currentRead = false): GoodsReceiptLine
    {
        abort_unless($receipt->isConfirmed() && $receipt->hasStockApplied() && $case->status === ReceiptQuarantineCase::HELD
            && $case->held_at !== null && $case->stock_pallet_id !== null && $case->quantity_units > 0, 409);
        $line = $receipt->lines()->when($currentRead, fn (Builder $query) => $query->sharedLock())->findOrFail($case->goods_receipt_line_id);
        $warehouseId = $receipt->inbound_notice_id === null
            ? $line->location()->value('warehouse_id') ?? $line->unlocated_warehouse_id
            : $receipt->inboundNotice()->where('client_id', $receipt->client_id)
                ->when($currentRead, fn (Builder $query) => $query->sharedLock())->first(['warehouse_id'])?->warehouse_id;
        abort_unless((int) $warehouseId === (int) $case->warehouse_id, 409);

        return $line;
    }

    private function checkedContext(GoodsReceipt $receipt, ReceiptQuarantineCase $case, GoodsReceiptLine $line, StockPallet $batch, ?Location $location): array
    {
        $lot = LotNormalizer::normalize($batch->lot);
        abort_unless($batch->active && $batch->status === StockPallet::STATUS_BLOCKED && $batch->blocked_reason === $case->batchMarker()
            && (int) $batch->id === (int) $case->stock_pallet_id && (int) $batch->goods_receipt_id === $receipt->id
            && (int) $batch->client_id === (int) $receipt->client_id && (int) $batch->item_id === (int) $line->item_id
            && (int) $batch->quantity_units === $case->quantity_units && (int) $line->quantity_units === $case->quantity_units
            && LotNormalizer::normalize($line->lot) === $lot
            && ($batch->location_id === null ? (int) $batch->unlocated_warehouse_id === (int) $case->warehouse_id
                : $location !== null && (int) $location->warehouse_id === (int) $case->warehouse_id)
            && $batch->item?->isOperational() && (int) $batch->item->client_id === (int) $receipt->client_id
            && $batch->item->stock_category === Item::CATEGORY_IN_USE, 409);
        $context = [
            'caseId' => (string) $case->id, 'receiptId' => 'entrada-'.$receipt->id,
            'receiptReference' => (string) ($receipt->receipt_number ?: 'entrada-'.$receipt->id),
            'lineId' => (string) $line->id, 'stockId' => (string) $batch->id, 'clientId' => (string) $receipt->client_id,
            'warehouseId' => (string) $case->warehouse_id, 'sku' => $batch->item->sku,
            'lot' => $lot === LotNormalizer::NO_LOT ? null : $lot, 'location' => $location?->code,
            'units' => $case->quantity_units, 'state' => ReceiptQuarantineCase::HELD,
        ];

        return $context + ['precondition' => hash('sha256', json_encode([
            self::OPERATION, $context, StockBatchIdentity::fromStockPallet($batch)->hash(),
            $case->getRawOriginal('held_at'), $receipt->getRawOriginal('stock_applied_at'), $batch->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR))];
    }

    private function receipt(object $operation, GoodsReceipt $receipt, ReceiptQuarantineCase $case, ?InventoryMovement $movement = null): array
    {
        abort_unless($operation->completed_at !== null && $operation->inventory_movement_id !== null
            && $case->status === ReceiptQuarantineCase::RELEASED && $case->release_operation_key === $operation->operation_key
            && (int) $case->released_by === (int) $operation->actor_id, 404);
        $movement ??= InventoryMovement::query()->sharedLock()->findOrFail($operation->inventory_movement_id);
        abort_unless($movement->movement_type === InventoryMovement::UNBLOCK && $movement->correlation_id === $operation->correlation_id
            && (int) ($movement->metadata['quarantine_case_id'] ?? 0) === $case->id
            && ($movement->metadata['operation_key'] ?? null) === $operation->operation_key
            && ($movement->metadata['status_before'] ?? null) === StockPallet::STATUS_BLOCKED
            && ($movement->metadata['status_after'] ?? null) === StockPallet::STATUS_AVAILABLE
            && $movement->source_type === $receipt->getMorphClass() && (int) $movement->source_id === $receipt->id
            && (int) $movement->source_line_id === (int) $case->goods_receipt_line_id
            && (int) $movement->stock_pallet_id === (int) $case->stock_pallet_id && (int) $movement->user_id === (int) $case->released_by
            && (int) $movement->client_id === (int) $receipt->client_id && (int) $movement->warehouse_id === (int) $case->warehouse_id
            && (int) $movement->from_warehouse_id === (int) $case->warehouse_id && (int) $movement->to_warehouse_id === (int) $case->warehouse_id
            && $movement->from_location_id === $movement->to_location_id
            && (int) $movement->units_before === $case->quantity_units && (int) $movement->units_after === $case->quantity_units
            && (int) $movement->units_delta === 0, 409);

        return [
            'operationKey' => $operation->operation_key, 'caseId' => (string) $case->id, 'receiptId' => 'entrada-'.$receipt->id,
            'stockId' => (string) $case->stock_pallet_id, 'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $case->warehouse_id,
            'lot' => $movement->lot === LotNormalizer::NO_LOT ? null : $movement->lot, 'units' => $case->quantity_units,
            'state' => ReceiptQuarantineCase::RELEASED, 'movementId' => (string) $movement->id,
            'movementType' => InventoryMovement::UNBLOCK, 'unitsDelta' => 0,
            'recordedAt' => CarbonImmutable::parse($operation->completed_at, 'UTC')->toIso8601ZuluString(),
            'correlationId' => $movement->correlation_id,
        ];
    }
}
