<?php

namespace App\Services\Mobile;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class MobilePortalReturnDisposition
{
    public function __construct(
        private readonly MobilePortalReturnIntake $intake,
        private readonly ReturnWorkflow $workflow,
        private readonly LocationAccreditation $accreditation,
    ) {}

    public function page(User $actor, int $client, int $warehouse, int $page, int $limit, MobileReturnDisposition $mode): array
    {
        return DB::transaction(function () use ($actor, $client, $warehouse, $page, $limit, $mode): array {
            $this->intake->pair($actor, $client, $warehouse);
            $cases = $this->intake->cases($actor)->where('state', 'inspection')->whereNotNull('authorized_at')->whereNotNull('arrived_at')
                ->where('client_id', $client)->where('warehouse_id', $warehouse);
            $lines = ReturnLine::query()->whereIn('return_case_id', $cases->select('id'))
                ->where('state', 'inspected')->whereNull('goods_receipt_id')->where('received_units', '>', 0)
                ->when($mode === MobileReturnDisposition::Accept, fn (Builder $query) => $query->where('classification', 'conforming'),
                    fn (Builder $query) => $query->whereIn('classification', array_keys(ReturnLine::CLASSIFICATIONS)))
                ->when($mode->requiresLocation(), fn (Builder $query) => $query->whereNotNull('inventory_movement_id'))
                ->when($mode === MobileReturnDisposition::Hold, fn (Builder $query) => $query->whereNotNull('evidence_hash')->whereNotNull('evidence_path'))
                ->with(['returnCase.dispatch:id,dispatch_number', 'movement:id,sku,lot'])
                ->orderBy('return_case_id')->orderBy('id')->simplePaginate($limit, page: $page);
            $candidates = $lines->getCollection();
            if ($mode === MobileReturnDisposition::Hold) {
                $candidates = $candidates->filter($this->hasEvidence(...))->values();
                $decisions = collect();
            } else {
                $decisions = ReturnEvent::query()->whereIn('id', ReturnEvent::query()
                    ->where('action', 'client_decision')->whereIn('return_case_id', $candidates->pluck('return_case_id')->unique())
                    ->groupBy('return_case_id')->selectRaw('MAX(id)'))->get()->keyBy('return_case_id');
            }

            return [
                'clientId' => (string) $client, 'warehouseId' => (string) $warehouse,
                'items' => $candidates->map(function (ReturnLine $line) use ($decisions, $mode): array {
                    $case = $line->returnCase;
                    $decision = $decisions->get($case->id);
                    $ready = $mode !== MobileReturnDisposition::Accept || $this->clientAgreed($case, $decision);

                    return [
                        'caseId' => $case->public_id, 'lineId' => (string) $line->id,
                        'reference' => $case->external_reference, 'dispatchReference' => $case->dispatch->dispatchNumber(),
                        'sku' => $line->movement?->sku, 'lot' => $line->observations['lot'] ?? null,
                        'receivedUnits' => (int) $line->received_units,
                        'precondition' => $ready ? $this->precondition($case, $line, $decision, $mode) : null,
                    ] + ($mode !== MobileReturnDisposition::Accept ? [
                        'classification' => $line->classification, 'expectedUnits' => (int) $line->expected_units,
                    ] : []) + ($mode === MobileReturnDisposition::Hold ? ['evidenceRecorded' => true] : []);
                })->all(),
                'page' => $page, 'nextPage' => $lines->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    public function locations(User $actor, int $client, int $warehouse, int $page, ?string $search, MobileReturnDisposition $mode): array
    {
        $this->intake->pair($actor, $client, $warehouse);
        $hold = $mode === MobileReturnDisposition::Hold;
        $locations = Location::query()->where('warehouse_id', $warehouse)->where('active', true)
            ->when($search !== null, fn (Builder $query) => $query->whereLike('code', '%'.addcslashes($search, '\%_').'%'))
            ->when($hold, fn (Builder $query) => $query->whereIn('id', LocationCapacitySetting::query()
                ->where('facts->use->status', 'accredited')->where('facts->use->value', 'quarantine')->select('location_id')))
            ->orderBy('code')->orderBy('id')->simplePaginate(25, page: $page);
        $candidates = $locations->getCollection();
        if (! $hold) {
            $candidates = $candidates->filter(fn (Location $location): bool => ! in_array(
                $this->accreditation->operationalUse($location), [LocationUse::Blocked, LocationUse::Quarantine], true,
            ))->values();
        }

        return [
            'clientId' => (string) $client, 'warehouseId' => (string) $warehouse,
            'items' => $candidates->map(fn (Location $location): array => ['id' => (string) $location->id, 'code' => $location->code])->all(),
            'page' => $page, 'nextPage' => $locations->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** The caller locks the actor and session until the canonical decision and receipt commit. */
    public function decide(
        User $actor, string $case, int $lineId, string $key, string $precondition, ?int $locationId, string $reason, MobileReturnDisposition $mode,
    ): array {
        $record = $this->intake->lockedCase($actor, $case, arrival: false);
        $line = $record->lines()->lockForUpdate()->findOrFail($lineId);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $operation = $mode->capability();
        $intent = [$operation, $case, $lineId, $precondition, ...($mode->requiresLocation() ? [$locationId] : []), $reason];
        $fingerprint = hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR));
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $record->client_id,
                'warehouse_id' => $record->warehouse_id, 'operation' => $operation, 'subject_id' => $lineId,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $record->client_id
                && (int) $receipt->warehouse_id === (int) $record->warehouse_id, 404);
            if ($receipt->operation !== $operation || (int) $receipt->subject_id !== $lineId
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($record, $line, $receipt, $mode);
        }

        $decision = $mode === MobileReturnDisposition::Hold ? null : $this->lastDecision($record);
        $eligible = match ($mode) {
            MobileReturnDisposition::Accept => $line->classification === 'conforming' && $line->inventory_movement_id !== null
                && $this->clientAgreed($record, $decision),
            MobileReturnDisposition::Reject => array_key_exists($line->classification ?? '', ReturnLine::CLASSIFICATIONS),
            MobileReturnDisposition::Hold => array_key_exists($line->classification ?? '', ReturnLine::CLASSIFICATIONS)
                && $line->inventory_movement_id !== null && $this->hasEvidence($line),
        };
        abort_unless($record->state === 'inspection' && $record->arrived_at !== null && $record->authorized_at !== null
            && $line->state === 'inspected' && $line->goods_receipt_id === null && $line->received_units > 0
            && $eligible && hash_equals($this->precondition($record, $line, $decision, $mode), $precondition), 409);
        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);

        $this->workflow->execute($actor, $record, 'decide', [
            'operation_key' => $key, 'line_id' => $lineId, 'outcome' => $mode->value, 'reason' => $reason,
        ] + ($mode->requiresLocation() ? ['location_id' => $locationId] : [])
            + ($mode === MobileReturnDisposition::Hold ? ['require_accredited_quarantine' => true] : []));
        $event = $record->events()->where('operation_key', $key)->where('action', 'decide')
            ->where('return_line_id', $lineId)->where('user_id', $actor->id)->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->created_at]);

        return $this->receipt($record, $line, $receipts->sharedLock()->firstOrFail(), $mode);
    }

    public function operation(User $actor, string $case, int $lineId, string $key, MobileReturnDisposition $mode): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: false);
        $line = $record->lines()->sharedLock()->findOrFail($lineId);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', $mode->capability())
            ->where('subject_id', $lineId)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($record, $line, $receipt, $mode);
    }

    private function hasEvidence(ReturnLine $line): bool
    {
        return filled($line->evidence_path) && filled($line->evidence_hash) && Storage::disk('local')->exists($line->evidence_path);
    }

    private function clientAgreed(ReturnCase $case, ?ReturnEvent $decision): bool
    {
        return ! $case->requires_client_decision || ($decision?->details['outcome'] ?? null) === 'approved';
    }

    private function lastDecision(ReturnCase $case): ?ReturnEvent
    {
        return $case->events()->where('action', 'client_decision')->reorder('id', 'desc')->lockForUpdate()->first();
    }

    private function precondition(ReturnCase $case, ReturnLine $line, ?ReturnEvent $decision, MobileReturnDisposition $mode): string
    {
        $state = [
            $case->public_id, $case->client_id, $case->warehouse_id, $case->goods_dispatch_id, $case->external_reference,
            $case->state, $case->arrived_at, $case->authorized_at,
            $case->requires_client_decision, $decision?->id, $line->id, $line->state, $line->classification,
            $line->inventory_movement_id, $line->received_units, $line->goods_receipt_id, $line->observations, $line->updated_at,
        ];
        if ($mode !== MobileReturnDisposition::Accept) {
            $state[] = $line->expected_units;
            $state[] = $line->evidence_hash;
        }
        if ($mode === MobileReturnDisposition::Hold) {
            $state[] = $mode->value;
        }

        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }

    private function receipt(ReturnCase $case, ReturnLine $line, object $receipt, MobileReturnDisposition $mode): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = $case->events()->where('operation_key', $receipt->operation_key)->where('action', 'decide')
            ->where('return_line_id', $line->id)->where('user_id', $receipt->actor_id)->sharedLock()->firstOrFail();
        $after = $event->details['after'] ?? [];
        $state = match ($mode) {
            MobileReturnDisposition::Accept => 'accepted',
            MobileReturnDisposition::Reject => 'rejected',
            MobileReturnDisposition::Hold => 'held',
        };
        abort_unless(($after['state'] ?? null) === $state && ($event->details['outcome'] ?? null) === $mode->value
            && isset($after['received_units']), 404);
        $proof = [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'lineId' => (string) $line->id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'receivedUnits' => (int) $after['received_units'], 'state' => $state,
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
        if ($mode === MobileReturnDisposition::Reject) {
            abort_unless(($after['goods_receipt_id'] ?? null) === null && isset($after['expected_units'], $after['classification']), 404);

            return $proof + ['expectedUnits' => (int) $after['expected_units'], 'classification' => $after['classification']];
        }

        abort_unless(isset($after['goods_receipt_id']), 404);
        $movement = InventoryMovement::query()->where('source_type', (new GoodsReceipt)->getMorphClass())
            ->where('source_id', $after['goods_receipt_id'])->where('movement_type', InventoryMovement::RECEIPT)
            ->where('client_id', $receipt->client_id)->where('to_warehouse_id', $receipt->warehouse_id)
            ->where('units_delta', $after['received_units'])->sharedLock()->sole();
        $proof += ['receiptId' => 'entrada-'.$after['goods_receipt_id'], 'movementId' => (string) $movement->id,
            'locationId' => (string) $movement->to_location_id];
        if ($mode === MobileReturnDisposition::Hold) {
            abort_unless(($movement->metadata['status_after'] ?? null) === StockPallet::STATUS_BLOCKED && isset($movement->metadata['quarantine_case_id']), 404);
            $quarantine = ReceiptQuarantineCase::query()->whereKey($movement->metadata['quarantine_case_id'])
                ->where('operation_key', $receipt->operation_key)->where('warehouse_id', $receipt->warehouse_id)
                ->where('goods_receipt_id', $movement->source_id)->where('goods_receipt_line_id', $movement->source_line_id)
                ->where('quantity_units', $after['received_units'])
                ->whereNotNull('held_at')->sharedLock()->firstOrFail();
            $proof['quarantineId'] = (string) $quarantine->id;
        }

        return $proof;
    }
}
