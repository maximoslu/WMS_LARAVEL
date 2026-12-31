<?php

namespace App\Services\Mobile;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\ReturnCase;
use App\Models\ReturnEvent;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalReturnReintegration
{
    public const OPERATION = 'returns.reintegrate';

    public const REJECTION = 'returns.reject';

    public function __construct(
        private readonly MobilePortalReturnIntake $intake,
        private readonly ReturnWorkflow $workflow,
        private readonly LocationAccreditation $accreditation,
    ) {}

    public function page(User $actor, int $client, int $warehouse, int $page, int $limit, bool $rejection = false): array
    {
        return DB::transaction(function () use ($actor, $client, $warehouse, $page, $limit, $rejection): array {
            $this->intake->pair($actor, $client, $warehouse);
            $cases = $this->intake->cases($actor)->where('state', 'inspection')->whereNotNull('authorized_at')->whereNotNull('arrived_at')
                ->where('client_id', $client)->where('warehouse_id', $warehouse);
            $lines = ReturnLine::query()->whereIn('return_case_id', $cases->select('id'))
                ->where('state', 'inspected')->whereNull('goods_receipt_id')->where('received_units', '>', 0)
                ->when($rejection, fn ($query) => $query->whereIn('classification', array_keys(ReturnLine::CLASSIFICATIONS)),
                    fn ($query) => $query->where('classification', 'conforming')->whereNotNull('inventory_movement_id'))
                ->with(['returnCase.dispatch:id,dispatch_number', 'movement:id,sku,lot'])
                ->orderBy('return_case_id')->orderBy('id')->simplePaginate($limit, page: $page);
            $caseIds = $lines->getCollection()->pluck('return_case_id')->unique();
            $decisions = ReturnEvent::query()->whereIn('id', ReturnEvent::query()
                ->where('action', 'client_decision')->whereIn('return_case_id', $caseIds)
                ->groupBy('return_case_id')->selectRaw('MAX(id)'))->get()->keyBy('return_case_id');

            return [
                'clientId' => (string) $client, 'warehouseId' => (string) $warehouse,
                'items' => $lines->getCollection()->map(function (ReturnLine $line) use ($decisions, $rejection): array {
                    $case = $line->returnCase;
                    $decision = $decisions->get($case->id);
                    $ready = $rejection || ! $case->requires_client_decision || ($decision?->details['outcome'] ?? null) === 'approved';

                    return [
                        'caseId' => $case->public_id, 'lineId' => (string) $line->id,
                        'reference' => $case->external_reference, 'dispatchReference' => $case->dispatch->dispatchNumber(),
                        'sku' => $line->movement?->sku, 'lot' => $line->observations['lot'] ?? null,
                        'receivedUnits' => (int) $line->received_units,
                        'precondition' => $ready ? $this->precondition($case, $line, $decision, $rejection) : null,
                    ] + ($rejection ? [
                        'classification' => $line->classification, 'expectedUnits' => (int) $line->expected_units,
                    ] : []);
                })->all(),
                'page' => $page, 'nextPage' => $lines->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    public function locations(User $actor, int $client, int $warehouse, int $page, ?string $search): array
    {
        $this->intake->pair($actor, $client, $warehouse);
        $locations = Location::query()->where('warehouse_id', $warehouse)->where('active', true)
            ->when($search !== null, fn (Builder $query) => $query->whereLike('code', '%'.addcslashes($search, '\%_').'%'))
            ->orderBy('code')->orderBy('id')->simplePaginate(25, page: $page);

        return [
            'clientId' => (string) $client, 'warehouseId' => (string) $warehouse,
            'items' => $locations->getCollection()->filter(fn (Location $location): bool => ! in_array(
                $this->accreditation->operationalUse($location), [LocationUse::Blocked, LocationUse::Quarantine], true,
            ))->map(fn (Location $location): array => ['id' => (string) $location->id, 'code' => $location->code])->values()->all(),
            'page' => $page, 'nextPage' => $locations->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** The caller locks the actor and session until the canonical decision and receipt commit. */
    public function decide(User $actor, string $case, int $lineId, string $key, string $precondition, ?int $locationId, string $reason): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: false);
        $line = $record->lines()->lockForUpdate()->findOrFail($lineId);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $rejection = $locationId === null;
        $operation = $rejection ? self::REJECTION : self::OPERATION;
        $intent = $rejection ? [$operation, $case, $lineId, $precondition, $reason] : [$operation, $case, $lineId, $precondition, $locationId, $reason];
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

            return $this->receipt($record, $line, $receipt);
        }

        $decision = $this->lastDecision($record, currentRead: true);
        $eligible = $rejection
            ? array_key_exists($line->classification ?? '', ReturnLine::CLASSIFICATIONS)
            : $line->classification === 'conforming' && $line->inventory_movement_id !== null
                && (! $record->requires_client_decision || ($decision?->details['outcome'] ?? null) === 'approved');
        abort_unless($record->state === 'inspection' && $record->arrived_at !== null && $record->authorized_at !== null
            && $line->state === 'inspected' && $line->goods_receipt_id === null && $line->received_units > 0
            && $eligible && hash_equals($this->precondition($record, $line, $decision, $rejection), $precondition), 409);
        abort_if($record->events()->where('operation_key', $key)->sharedLock()->first(['id']) !== null, 409);

        $this->workflow->execute($actor, $record, 'decide', [
            'operation_key' => $key, 'line_id' => $lineId, 'outcome' => $rejection ? 'reject' : 'accept', 'reason' => $reason,
        ] + ($rejection ? [] : ['location_id' => $locationId]));
        $event = $record->events()->where('operation_key', $key)->where('action', 'decide')
            ->where('return_line_id', $lineId)->where('user_id', $actor->id)->sharedLock()->firstOrFail();
        $receipts->update(['completed_at' => $event->created_at]);

        return $this->receipt($record, $line, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, string $case, int $lineId, string $key, bool $rejection = false): array
    {
        $record = $this->intake->lockedCase($actor, $case, arrival: false);
        $line = $record->lines()->sharedLock()->findOrFail($lineId);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', $rejection ? self::REJECTION : self::OPERATION)
            ->where('subject_id', $lineId)->where('client_id', $record->client_id)->where('warehouse_id', $record->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($record, $line, $receipt);
    }

    private function lastDecision(ReturnCase $case, bool $currentRead = false): ?ReturnEvent
    {
        return $case->events()->where('action', 'client_decision')->reorder('id', 'desc')
            ->when($currentRead, fn ($events) => $events->lockForUpdate())->first();
    }

    private function precondition(ReturnCase $case, ReturnLine $line, ?ReturnEvent $decision, bool $rejection): string
    {
        $state = [
            $case->public_id, $case->client_id, $case->warehouse_id, $case->goods_dispatch_id, $case->external_reference,
            $case->state, $case->arrived_at, $case->authorized_at,
            $case->requires_client_decision, $decision?->id, $line->id, $line->state, $line->classification,
            $line->inventory_movement_id, $line->received_units, $line->goods_receipt_id, $line->observations, $line->updated_at,
        ];
        if ($rejection) {
            $state[] = $line->expected_units;
            $state[] = $line->evidence_hash;
        }

        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }

    private function receipt(ReturnCase $case, ReturnLine $line, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = $case->events()->where('operation_key', $receipt->operation_key)->where('action', 'decide')
            ->where('return_line_id', $line->id)->where('user_id', $receipt->actor_id)->sharedLock()->firstOrFail();
        $after = $event->details['after'] ?? [];
        if ($receipt->operation === self::REJECTION) {
            abort_unless(($after['state'] ?? null) === 'rejected' && ($event->details['outcome'] ?? null) === 'reject'
                && ($after['goods_receipt_id'] ?? null) === null && isset($after['received_units'], $after['expected_units'], $after['classification']), 404);

            return [
                'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'lineId' => (string) $line->id,
                'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
                'expectedUnits' => (int) $after['expected_units'], 'receivedUnits' => (int) $after['received_units'],
                'classification' => $after['classification'], 'state' => 'rejected',
                'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
            ];
        }
        abort_unless(($after['state'] ?? null) === 'accepted' && ($event->details['outcome'] ?? null) === 'accept'
            && isset($after['goods_receipt_id'], $after['received_units']), 404);
        $movement = InventoryMovement::query()->where('source_type', (new GoodsReceipt)->getMorphClass())
            ->where('source_id', $after['goods_receipt_id'])->where('movement_type', InventoryMovement::RECEIPT)
            ->where('client_id', $receipt->client_id)->where('to_warehouse_id', $receipt->warehouse_id)
            ->where('units_delta', $after['received_units'])->sharedLock()->sole();

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'lineId' => (string) $line->id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'receiptId' => 'entrada-'.$after['goods_receipt_id'], 'movementId' => (string) $movement->id,
            'locationId' => (string) $movement->to_location_id, 'receivedUnits' => (int) $after['received_units'], 'state' => 'accepted',
            'recordedAt' => $event->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
    }
}
