<?php

namespace App\Services\Mobile;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\ReturnEvent;
use App\Models\ReturnLine;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalReturnHeldRelease
{
    public const OPERATION = 'returns.release-hold';

    public function __construct(
        private readonly MobilePortalReturnIntake $intake,
        private readonly ReturnWorkflow $workflow,
        private readonly LocationAccreditation $accreditation,
    ) {}

    public function page(User $actor, int $client, int $warehouse, int $page, int $limit): array
    {
        $this->intake->pair($actor, $client, $warehouse);
        $cases = $this->intake->cases($actor)->whereIn('state', ['inspection', 'closed'])->whereNotNull('authorized_at')
            ->where('client_id', $client)->where('warehouse_id', $warehouse);
        $lines = ReturnLine::query()->whereIn('return_case_id', $cases->select('id'))
            ->where('state', 'held')->where('classification', 'conforming')->where('received_units', '>', 0)
            ->has('receipt.quarantineCases', '=', 1)
            ->whereHas('receipt.quarantineCases', fn ($query) => $query->where('status', ReceiptQuarantineCase::HELD))
            ->with(['returnCase.dispatch:id,dispatch_number', 'movement:id,sku', 'receipt.quarantineCases'])
            ->orderBy('return_case_id')->orderBy('id')->simplePaginate($limit, page: $page);
        $ids = $lines->getCollection()->pluck('return_case_id')->unique();
        $decisions = ReturnEvent::query()->whereIn('id', ReturnEvent::query()->whereIn('return_case_id', $ids)
            ->where('action', 'client_decision')->groupBy('return_case_id')->selectRaw('MAX(id)'))->get()->keyBy('return_case_id');

        return [
            'clientId' => (string) $client, 'warehouseId' => (string) $warehouse,
            'items' => $lines->getCollection()->map(function (ReturnLine $line) use ($decisions): array {
                $case = $line->returnCase;
                $quarantine = $line->receipt->quarantineCases->sole();
                $decision = $decisions->get($case->id);

                return [
                    'caseId' => $case->public_id, 'lineId' => (string) $line->id,
                    'reference' => $case->external_reference, 'dispatchReference' => $case->dispatch->dispatchNumber(),
                    'sku' => $line->movement?->sku, 'lot' => $line->observations['lot'] ?? null,
                    'receivedUnits' => (int) $line->received_units, 'quarantineId' => (string) $quarantine->id,
                    'precondition' => $this->clientAgrees($case, $decision) ? $this->precondition($case, $line, $quarantine, $decision) : null,
                ];
            })->all(),
            'page' => $page, 'nextPage' => $lines->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    public function locations(User $actor, int $client, int $warehouse, int $page, ?string $search): array
    {
        $this->intake->pair($actor, $client, $warehouse);
        $locations = Location::query()->where('warehouse_id', $warehouse)->where('active', true)
            ->when($search !== null, fn ($query) => $query->whereLike('code', '%'.addcslashes($search, '\\%_').'%'))
            ->orderBy('code')->orderBy('id')->simplePaginate(25, page: $page);

        return [
            'clientId' => (string) $client, 'warehouseId' => (string) $warehouse,
            'items' => $locations->getCollection()->filter(fn (Location $location): bool => $this->accreditation->operationalUse($location) === LocationUse::Available)
                ->map(fn (Location $location): array => ['id' => (string) $location->id, 'code' => $location->code])->values()->all(),
            'page' => $page, 'nextPage' => $locations->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** The caller locks the actor and session through the canonical stock and receipt transaction. */
    public function release(User $actor, string $case, int $lineId, string $key, string $precondition, int $destination, string $reason): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: false);
        $line = $record->lines()->lockForUpdate()->findOrFail($lineId);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $case, $lineId, $precondition, $destination, $reason], JSON_THROW_ON_ERROR));
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $record->client_id,
                'warehouse_id' => $record->warehouse_id, 'operation' => self::OPERATION, 'subject_id' => $lineId,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $record->client_id
                && (int) $receipt->warehouse_id === (int) $record->warehouse_id, 404);
            if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $lineId
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($record, $line, $receipt);
        }

        abort_unless(in_array($record->state, ['inspection', 'closed'], true) && $record->authorized_at !== null
            && $line->state === 'held' && $line->classification === 'conforming'
            && $line->goods_receipt_id !== null && $line->received_units > 0, 409);
        $entry = $line->receipt()->lockForUpdate()->firstOrFail();
        $quarantine = $entry->quarantineCases()->lockForUpdate()->sole();
        $decision = $record->events()->where('action', 'client_decision')->latest('id')->lockForUpdate()->first();
        abort_unless($quarantine->status === ReceiptQuarantineCase::HELD
            && $quarantine->quantity_units === (int) $line->received_units
            && $this->clientAgrees($record, $decision)
            && hash_equals($this->precondition($record, $line, $quarantine, $decision), $precondition), 409);
        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);

        $this->workflow->execute($actor, $record, 'decide', [
            'operation_key' => $key, 'line_id' => $lineId, 'outcome' => 'accept', 'reason' => $reason,
            'location_id' => $destination, 'require_available_destination' => true,
        ]);
        $event = $record->events()->where('operation_key', $key)->where('action', 'decide')
            ->where('return_line_id', $lineId)->where('user_id', $actor->id)->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->created_at]);
        $proof = $this->receipt($record, $line, $receipts->sharedLock()->firstOrFail());
        abort_unless($proof['locationId'] === (string) $destination, 409);

        return $proof;
    }

    public function operation(User $actor, string $case, int $lineId, string $key): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: false);
        $line = $record->lines()->sharedLock()->findOrFail($lineId);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $lineId)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($record, $line, $receipt);
    }

    private function clientAgrees(ReturnCase $case, ?ReturnEvent $decision): bool
    {
        return ! $case->requires_client_decision || ($decision?->details['outcome'] ?? null) === 'approved';
    }

    private function precondition(ReturnCase $case, ReturnLine $line, ReceiptQuarantineCase $quarantine, ?ReturnEvent $decision): string
    {
        return hash('sha256', json_encode([
            $case->public_id, $case->client_id, $case->warehouse_id, $case->goods_dispatch_id, $case->external_reference, $case->state,
            $case->authorized_at, $case->closed_at, $case->requires_client_decision, $decision?->id,
            $line->id, $line->state, $line->classification, $line->received_units, $line->goods_receipt_id,
            $line->observations, $line->evidence_hash, $line->getRawOriginal('updated_at'),
            $quarantine->id, $quarantine->stock_pallet_id, $quarantine->quantity_units, $quarantine->status,
        ], JSON_THROW_ON_ERROR));
    }

    private function receipt(ReturnCase $case, ReturnLine $line, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = $case->events()->where('operation_key', $receipt->operation_key)->where('action', 'decide')
            ->where('return_line_id', $line->id)->where('user_id', $receipt->actor_id)->sharedLock()->firstOrFail();
        $before = $event->details['before'] ?? [];
        $after = $event->details['after'] ?? [];
        abort_unless(($before['state'] ?? null) === 'held' && ($after['state'] ?? null) === 'accepted'
            && ($event->details['outcome'] ?? null) === 'accept' && isset($after['goods_receipt_id'], $after['received_units']), 404);
        $entry = GoodsReceipt::query()->where('client_id', $receipt->client_id)->sharedLock()->findOrFail($after['goods_receipt_id']);
        $quarantine = $entry->quarantineCases()->sharedLock()->sole();
        abort_unless($quarantine->status === ReceiptQuarantineCase::RELEASED
            && $quarantine->release_operation_key === $receipt->operation_key
            && (int) $quarantine->released_by === (int) $receipt->actor_id
            && (int) $quarantine->warehouse_id === (int) $receipt->warehouse_id
            && $quarantine->quantity_units === (int) $after['received_units'], 404);
        $movements = InventoryMovement::query()->where('source_type', $entry->getMorphClass())->where('source_id', $entry->id)
            ->where('source_line_id', $quarantine->goods_receipt_line_id)->where('stock_pallet_id', $quarantine->stock_pallet_id)
            ->where('client_id', $receipt->client_id)->where('to_warehouse_id', $receipt->warehouse_id);
        $movement = (clone $movements)->where('movement_type', InventoryMovement::UNBLOCK)->where('metadata->operation_key', $receipt->operation_key)
            ->sharedLock()->sole();
        abort_unless(($movement->metadata['status_before'] ?? null) === StockPallet::STATUS_BLOCKED
            && ($movement->metadata['status_after'] ?? null) === StockPallet::STATUS_AVAILABLE
            && (int) $movement->units_before === $quarantine->quantity_units && (int) $movement->units_after === $quarantine->quantity_units
            && (int) $movement->units_delta === 0 && $movement->to_location_id !== null, 404);
        $transfer = $movements->where('movement_type', InventoryMovement::TRANSFER)->where('correlation_id', $movement->correlation_id)
            ->where('metadata->quarantine_case_id', $quarantine->id)->sharedLock()->first();
        if ($transfer !== null) {
            abort_unless((int) $transfer->units_delta === 0 && (int) $transfer->to_location_id === (int) $movement->to_location_id
                && (int) $transfer->units_after === $quarantine->quantity_units, 404);
        }

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'lineId' => (string) $line->id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'receiptId' => 'entrada-'.$entry->id, 'quarantineId' => (string) $quarantine->id, 'unblockMovementId' => (string) $movement->id,
            'transferMovementId' => $transfer === null ? null : (string) $transfer->id,
            'locationId' => (string) $movement->to_location_id, 'releasedUnits' => $quarantine->quantity_units,
            'unitsDelta' => 0, 'state' => 'accepted', 'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(),
            'correlationId' => $receipt->correlation_id,
        ];
    }
}
