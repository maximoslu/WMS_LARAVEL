<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\PickingShortageCounts;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MobilePickingShortageReconciliation
{
    public const CAPABILITY = 'picking.shortages.reconcile';

    public const REPEAT_CAPABILITY = 'picking.shortages.repeat';

    public function __construct(
        private readonly MobilePickingShortageReader $reader,
        private readonly TaskAccess $access,
        private readonly BlindStockCount $counts,
        private readonly PickingShortageCounts $shortages,
    ) {}

    public static function enabled(bool $repeat = false): bool
    {
        return config('mobile.variant') === 'grouped'
            && config($repeat ? 'mobile.picking_shortage_repeat' : 'mobile.picking_shortage_reconcile') === true;
    }

    public static function allowsRole(User $actor): bool
    {
        return $actor->active && $actor->portal_permissions === null && $actor->hasRole(Role::ADMINISTRACION);
    }

    public function context(User $actor, string $reference, int $client, int $warehouse, bool $repeat = false): array
    {
        $id = $this->visibleId($actor, $reference, $client, $warehouse, $repeat);
        [$shortage, $count, $cursor] = $this->lockedContext($id, $reference, $client, $warehouse);
        abort_unless($this->access->compatibleWarehouse($client, $warehouse, lock: true), 404);
        $state = match (true) {
            $shortage->reconciled_at !== null => 'reconciled',
            $count?->status === StockInventorySession::STATUS_COMPLETED => 'count_closed',
            $count?->isInProgress() === true => 'counting',
            default => 'reported',
        };
        $precondition = null;
        if ($state === 'count_closed' && $count->completed_at !== null) {
            try {
                if (! $repeat) {
                    $this->counts->assertShortageCountCurrent($count);
                }
                $precondition = $this->precondition($shortage, $count, $cursor, $repeat);
            } catch (ValidationException) {
                // The closed count can remain visible while losing its eligibility to reconcile.
            }
        }

        return $this->identity($reference, $client, $warehouse) + [
            'state' => $state, 'countId' => $count?->uuid, 'countClosedAt' => $count?->completed_at?->utc()->toIso8601ZuluString(),
            'precondition' => $precondition,
        ];
    }

    /** The caller keeps the authenticated actor and session locked until the command and receipt commit. */
    public function execute(User $actor, string $reference, int $client, int $warehouse, array $input, string $key, bool $repeat = false): array
    {
        $operation = $repeat ? self::REPEAT_CAPABILITY : self::CAPABILITY;
        $id = $this->visibleId($actor, $reference, $client, $warehouse, $repeat);
        [$shortage, $count, $cursor] = $this->lockedContext($id, $reference, $client, $warehouse);
        // BlindStockCount::start needs the client exclusively. Acquire it in the same order as Web.
        if ($repeat) {
            abort_unless(Client::query()->where('active', true)->lockForUpdate()->find($client, ['id']) !== null, 404);
        }
        abort_unless($this->access->compatibleWarehouse($client, $warehouse, lock: true), 404);
        $fingerprint = hash('sha256', json_encode([$operation, $id, $reference, $input['countId'],
            $input['precondition'], $input['reason']], JSON_THROW_ON_ERROR));
        $receipts = $this->receipts($key);
        $receipt = (clone $receipts)->lockForUpdate()->first();
        if ($receipt !== null) {
            return $this->replay($receipt, $actor, $reference, $client, $warehouse, $id, $fingerprint, $operation);
        }
        if ($shortage->reconciled_at !== null || $count?->status !== StockInventorySession::STATUS_COMPLETED
            || $count->completed_at === null || $count->uuid !== $input['countId']
            || ! hash_equals($this->precondition($shortage, $count, $cursor, $repeat), $input['precondition'])) {
            throw new MobileProblem(409, 'picking_shortage_count_unavailable');
        }
        $created = DB::table('mobile_operation_receipts')->insertOrIgnore([
            'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $client, 'warehouse_id' => $warehouse,
            'operation' => $operation, 'subject_id' => $id, 'fingerprint' => $fingerprint,
            'correlation_id' => $key,
        ]);
        if ($created !== 1) {
            return $this->replay((clone $receipts)->lockForUpdate()->firstOrFail(), $actor, $reference, $client, $warehouse, $id, $fingerprint, $operation);
        }

        try {
            if ($repeat) {
                $this->shortages->repeat($actor, $count, $input['reason'], correlationId: $key, sourceChannel: 'mobile');
            } else {
                $this->shortages->reconcile($actor, $count, $input['reason'], correlationId: $key, sourceChannel: 'mobile');
            }
        } catch (ValidationException) {
            throw new MobileProblem(409, 'picking_shortage_count_unavailable');
        }
        $record = (clone $receipts)->lockForUpdate()->firstOrFail();
        $event = $this->receiptEvent($record, $reference);
        abort_unless($event !== null, 409);
        $receipts->update(['completed_at' => $event->occurred_at]);

        return $this->project($reference, $client, $warehouse, $key, $event);
    }

    public function operation(User $actor, string $reference, int $client, int $warehouse, string $key, bool $repeat = false): array
    {
        $id = $this->visibleId($actor, $reference, $client, $warehouse, $repeat);
        abort_unless($this->access->compatibleWarehouse($client, $warehouse, lock: true), 404);
        $receipt = $this->receipts($key)->where('operation', $repeat ? self::REPEAT_CAPABILITY : self::CAPABILITY)->where('subject_id', $id)
            ->where('actor_id', $actor->id)->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->whereNotNull('completed_at')->sharedLock()->firstOrFail();
        $event = $this->receiptEvent($receipt, $reference);
        abort_unless($event !== null, 404);

        return $this->project($reference, $client, $warehouse, $key, $event);
    }

    private function visibleId(User $actor, string $reference, int $client, int $warehouse, bool $repeat): int
    {
        abort_unless(self::enabled($repeat) && $this->reader->enabled(), 404);
        abort_unless(self::allowsRole($actor), 403);
        abort_unless($this->access->allows($actor, $client, $warehouse, lock: true), 404);

        return $this->reader->subjectId($actor, $reference, $client, $warehouse);
    }

    private function lockedContext(int $id, string $reference, int $client, int $warehouse): array
    {
        // The Web command and repetition lock the selected session before the cursor.
        $cursorQuery = DB::table('inventory_shortage_cursors')->where('reference', $reference);
        $candidate = (clone $cursorQuery)->value('stock_inventory_session_id');
        $count = $candidate === null ? null : StockInventorySession::query()->where('client_id', $client)
            ->where('mode', StockInventorySession::MODE_BLIND)->lockForUpdate()->find($candidate);
        $cursor = $cursorQuery->lockForUpdate()->first();
        $shortage = DB::table('guided_picking_shortages')->where('id', $id)->where('reference', $reference)
            ->where('client_id', $client)->where('warehouse_id', $warehouse)->lockForUpdate()->firstOrFail();
        $scope = $count?->scope_filters;
        $matches = $count !== null && $cursor !== null && (int) $cursor->stock_inventory_session_id === $count->id
            && $cursor->result === ($shortage->reconciled_at === null ? 'created' : 'reconciled')
            && ($scope['shortage_reference'] ?? null) === $reference && (int) ($scope['warehouse_id'] ?? 0) === $warehouse
            && (int) ($scope['shortage_location_id'] ?? 0) === (int) $shortage->location_id
            && (int) ($scope['shortage_item_id'] ?? 0) === (int) $shortage->item_id
            && (int) ($scope['shortage_stock_pallet_id'] ?? 0) === (int) $shortage->stock_pallet_id
            && (int) ($scope['missing_units'] ?? 0) === (int) $shortage->missing_units;

        return [$shortage, $matches ? $count : null, $cursor];
    }

    private function precondition(object $shortage, StockInventorySession $count, object $cursor, bool $repeat): string
    {
        return hash('sha256', json_encode([
            $shortage->id, $shortage->reference, $shortage->client_id, $shortage->warehouse_id, $shortage->location_id,
            $shortage->item_id, $shortage->stock_pallet_id, $shortage->missing_units, $shortage->released_units,
            $cursor->id, $cursor->updated_at, $count->uuid, $count->getRawOriginal('completed_at'),
            ...($repeat ? [self::REPEAT_CAPABILITY] : []),
        ], JSON_THROW_ON_ERROR));
    }

    private function receipts(string $key): Builder
    {
        return DB::table('mobile_operation_receipts')->where('operation_key', $key);
    }

    private function replay(object $receipt, User $actor, string $reference, int $client, int $warehouse, int $id, string $fingerprint, string $operation): array
    {
        abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === $client
            && (int) $receipt->warehouse_id === $warehouse, 404);
        if ($receipt->operation !== $operation || (int) $receipt->subject_id !== $id || ! hash_equals($receipt->fingerprint, $fingerprint)) {
            throw new MobileProblem(409, 'idempotency_conflict');
        }
        $event = $receipt->completed_at === null ? null : $this->receiptEvent($receipt, $reference);
        abort_unless($event !== null, 409);

        return $this->project($reference, $client, $warehouse, $receipt->operation_key, $event);
    }

    private function receiptEvent(object $receipt, string $reference): ?AuditLog
    {
        $event = $receipt->operation === self::REPEAT_CAPABILITY ? 'picking_shortage_count_repeated' : 'picking_shortage_count_reconciled';

        return AuditLog::query()->where('event', $event)->where('module', 'stock_inventory')
            ->where('source', 'mobile')->where('auditable_type', (new StockInventorySession)->getMorphClass())
            ->where('user_id', $receipt->actor_id)->where('client_id', $receipt->client_id)->where('correlation_id', $receipt->correlation_id)
            ->where('metadata->warehouse_id', $receipt->warehouse_id)->where('metadata->shortage_id', $receipt->subject_id)
            ->where('new_values->reference', $reference)->sharedLock()->first();
    }

    private function identity(string $reference, int $client, int $warehouse): array
    {
        return ['reference' => $reference, 'clientId' => (string) $client, 'warehouseId' => (string) $warehouse];
    }

    private function project(string $reference, int $client, int $warehouse, string $key, AuditLog $event): array
    {
        if ($event->event === 'picking_shortage_count_repeated') {
            return $this->identity($reference, $client, $warehouse) + [
                'previousCountId' => $event->metadata['previous_count_id'], 'previousCountClosedAt' => $event->metadata['previous_count_closed_at'],
                'countId' => $event->metadata['count_id'], 'countStartedAt' => $event->metadata['count_started_at'],
                'state' => 'counting', 'recordedAt' => $event->occurred_at->utc()->toIso8601ZuluString(),
                'operationKey' => $key, 'correlationId' => $event->correlation_id,
            ];
        }

        return $this->identity($reference, $client, $warehouse) + [
            'countId' => $event->metadata['count_id'], 'countClosedAt' => $event->metadata['count_closed_at'],
            'state' => 'reconciled', 'reconciledAt' => $event->metadata['reconciled_at'],
            'operationKey' => $key, 'correlationId' => $event->correlation_id,
        ];
    }
}
