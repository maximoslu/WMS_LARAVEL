<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\DispatchManifest;
use App\Models\DispatchManifestShipment;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsDispatchLineAllocation;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MobileDispatchDeparture
{
    public const OPERATION = 'dispatches.depart';

    private const AUDIT_EVENT = 'goods_dispatch_status_changed';

    public function __construct(
        private readonly TaskAccess $access,
        private readonly DispatchManifestWorkflow $manifests,
        private readonly GoodsDispatchWorkflowService $workflow,
    ) {}

    public static function enabled(): bool
    {
        $queue = config('queue.connections.database.queue');

        return config('mobile.variant') === 'grouped' && config('mobile.dispatch_departure') === true
            && config('deca.dispatch.enabled') === false && config('integrations.lab_enabled') === false
            && config('mail.default') === 'array' && config('queue.default') === 'database'
            && config('queue.connections.database.connection') === config('database.default')
            && config('queue.connections.database.table') === 'jobs' && is_string($queue)
            && preg_match('/\Amobile-dispatch-departure-rl[0-9a-f]{8,12}\z/', $queue) === 1;
    }

    public static function allowsRole(User $actor): bool
    {
        return $actor->active && $actor->portal_permissions === null && $actor->hasRole(Role::ADMINISTRACION);
    }

    public function queue(User $actor, int $client, int $warehouse, int $page): array
    {
        $this->authorizePair($actor, $client, $warehouse);
        $dispatches = GoodsDispatch::query()->where('client_id', $client)->where('status', GoodsDispatch::STATUS_PREPARING)
            ->whereNull('sent_at')->whereNull('stock_applied_at')->whereNull('warehouse_stock_applied_at')->whereNull('deca_document_id')
            ->whereHas('manifestShipment', fn (Builder $shipment) => $shipment->whereNull('delivered_at')
                ->whereHas('units', fn (Builder $units) => $units->where('quantity_units', '>', 0))
                ->whereHas('manifest', fn (Builder $manifest) => $manifest->where('client_id', $client)->where('warehouse_id', $warehouse)
                    ->whereNotNull('signed_at')->whereDoesntHave('units', fn (Builder $units) => $units->whereNull('verified_at'))))
            ->with(['manifestShipment' => fn ($shipment) => $shipment->withSum('units', 'quantity_units')->with('manifest')])
            ->orderBy('id')->simplePaginate(25, page: $page);

        return [
            'clientId' => (string) $client, 'warehouseId' => (string) $warehouse, 'page' => $page,
            'nextPage' => $dispatches->hasMorePages() && $page < 1000 ? $page + 1 : null,
            'items' => $dispatches->getCollection()->map(fn (GoodsDispatch $dispatch): array => $this->summary(
                $dispatch, $dispatch->manifestShipment->manifest, (int) $dispatch->manifestShipment->units_sum_quantity_units,
                GoodsDispatch::STATUS_PREPARING,
            ))->all(),
        ];
    }

    public function context(User $actor, int $id, int $client, int $warehouse): array
    {
        [$dispatch, $manifest] = $this->subject($actor, $id, $client, $warehouse);

        return $this->review($dispatch, $manifest);
    }

    /** The caller keeps the actor and session locked through the WMS mutation and receipt commit. */
    public function depart(User $actor, int $id, int $client, int $warehouse, string $key, string $precondition): array
    {
        [$dispatch, $manifest] = $this->subject($actor, $id, $client, $warehouse, lockPair: false);
        $fingerprint = $this->digest([self::OPERATION, $id, $manifest->id, $client, $warehouse, $precondition]);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $previous = (clone $receipts)->first();
        if ($previous !== null) {
            return $this->replay($actor, $dispatch, $manifest, $previous, $fingerprint);
        }

        try {
            $this->workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $actor, 'leave_pending',
                manifestId: $manifest->id, correlationId: $key,
                mobileDepartureReview: function (GoodsDispatch $locked) use ($actor, $manifest, $client, $warehouse, $precondition, $key, $fingerprint): array {
                    abort_unless((int) $locked->client_id === $client
                        && $this->access->compatibleWarehouse($client, $warehouse, lock: true), 404);
                    $current = DispatchManifest::query()->where('client_id', $client)->where('warehouse_id', $warehouse)
                        ->lockForUpdate()->findOrFail($manifest->id);
                    $this->assertCurrentLoading($locked);
                    $review = $this->review($locked, $current);
                    if ($review['precondition'] === null || ! hash_equals($review['precondition'], $precondition)) {
                        throw new MobileProblem(409, 'dispatch_departure_unavailable');
                    }
                    // Insert only after WMS has acquired the order, stock and dispatch locks.
                    DB::table('mobile_operation_receipts')->insert([
                        'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $client, 'warehouse_id' => $warehouse,
                        'operation' => self::OPERATION, 'subject_id' => $locked->id, 'fingerprint' => $fingerprint, 'correlation_id' => $key,
                    ]);

                    return [
                        'warehouse_id' => $warehouse, 'manifest_id' => $manifest->id, 'loaded_units' => $review['loadedUnits'],
                        'dispatch_reference' => $review['reference'],
                    ];
                });
        } catch (ValidationException) {
            throw new MobileProblem(409, 'dispatch_departure_unavailable');
        } catch (UniqueConstraintViolationException $exception) {
            $previous = (clone $receipts)->sharedLock()->first();
            if ($previous === null) {
                throw $exception;
            }

            return $this->replay($actor, $dispatch, $manifest, $previous, $fingerprint);
        }

        $record = (clone $receipts)->sharedLock()->first();
        $event = $record === null ? null : $this->event($dispatch, $manifest, $record);
        if ($event === null) {
            throw new MobileProblem(409, 'dispatch_departure_unavailable');
        }
        $receipts->update(['completed_at' => $event->occurred_at]);

        return $this->project($dispatch, $manifest, $record, $event);
    }

    public function operation(User $actor, int $id, int $client, int $warehouse, string $key): array
    {
        [$dispatch, $manifest] = $this->subject($actor, $id, $client, $warehouse);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $id)->where('actor_id', $actor->id)->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->sharedLock()->firstOrFail();

        return $this->receipt($dispatch, $manifest, $receipt);
    }

    private function authorizePair(User $actor, int $client, int $warehouse, bool $lockPair = true): void
    {
        abort_unless(self::enabled(), 404);
        abort_unless(self::allowsRole($actor), 403);
        abort_unless($this->access->allows($actor, $client, $warehouse, lock: true)
            && (! $lockPair || $this->access->compatibleWarehouse($client, $warehouse, lock: true)), 404);
    }

    private function subject(User $actor, int $id, int $client, int $warehouse, bool $lockPair = true): array
    {
        $this->authorizePair($actor, $client, $warehouse, $lockPair);
        $dispatch = GoodsDispatch::query()->where('client_id', $client)->findOrFail($id);
        $manifest = DispatchManifest::query()->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->whereHas('shipments', fn (Builder $shipment) => $shipment->where('goods_dispatch_id', $id))->firstOrFail();

        return [$dispatch, $manifest];
    }

    private function review(GoodsDispatch $dispatch, DispatchManifest $manifest): array
    {
        $shipment = DispatchManifestShipment::query()->where('dispatch_manifest_id', $manifest->id)
            ->where('goods_dispatch_id', $dispatch->id)->firstOrFail();
        $units = $shipment->units()->orderBy('id')->get();
        $loaded = (int) $units->sum('quantity_units');
        if (in_array($dispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)) {
            return $this->summary($dispatch, $manifest, $loaded, $dispatch->status);
        }
        $summary = $this->summary($dispatch, $manifest, $loaded, 'unavailable');
        if ($dispatch->status !== GoodsDispatch::STATUS_PREPARING || $dispatch->sent_at !== null
            || $dispatch->hasStockApplied() || $dispatch->hasWarehouseStockApplied() || $dispatch->deca_document_id !== null
            || $shipment->delivered_at !== null || $manifest->signed_at === null || $manifest->signed_by === null
            || ! filled($manifest->signed_name) || $loaded < 1 || $manifest->units()->whereNull('verified_at')->exists()) {
            return $summary;
        }

        try {
            $this->manifests->guardDeparture($dispatch, $manifest->id);
        } catch (ValidationException) {
            return $summary;
        }

        return array_replace($summary, [
            'state' => GoodsDispatch::STATUS_PREPARING,
            'precondition' => $this->digest([
                self::OPERATION, $dispatch->id, $dispatch->client_id, $dispatch->dispatchNumber(), $dispatch->status,
                $dispatch->merchandise_request_id, $dispatch->getRawOriginal('updated_at'), $dispatch->transport_mode,
                $dispatch->vehicle_type, $dispatch->transport_data,
                $manifest->id, $manifest->warehouse_id, $manifest->getRawOriginal('departure_date'),
                $manifest->getRawOriginal('signed_at'), $manifest->signed_by, $manifest->signed_name, $shipment->id,
                $units->map(fn ($unit) => $unit->getRawOriginal())->all(),
            ]),
        ]);
    }

    private function assertCurrentLoading(GoodsDispatch $dispatch): void
    {
        $lines = GoodsDispatchLine::query()->where('goods_dispatch_id', $dispatch->id)->orderBy('id')->sharedLock()->get();
        $allocations = GoodsDispatchLineAllocation::query()->whereIn('goods_dispatch_line_id', $lines->modelKeys())
            ->orderBy('id')->sharedLock()->get();
        // A pre-existing MySQL snapshot may outlive a competing Web transaction.
        if ($this->rows($lines) !== $this->rows($dispatch->lines)
            || $this->rows($allocations) !== $this->rows($dispatch->lines->flatMap->allocations)) {
            throw new MobileProblem(409, 'dispatch_departure_unavailable');
        }

        $order = $dispatch->merchandiseRequest;
        if ($order === null) {
            return;
        }
        $currentOrder = $order->newQuery()->whereKey($order->id)->sharedLock()->first();
        $currentDispatches = $order->goodsDispatches()->orderBy('id')->sharedLock()->get();
        $currentOrderLines = $order->lines()->orderBy('id')->sharedLock()->get();
        $currentDispatchLines = GoodsDispatchLine::query()->whereIn('goods_dispatch_id', $currentDispatches->modelKeys())
            ->orderBy('id')->sharedLock()->get();
        $currentAllocations = GoodsDispatchLineAllocation::query()->whereIn('goods_dispatch_line_id', $currentDispatchLines->modelKeys())
            ->orderBy('id')->sharedLock()->get();
        $orderDispatchLines = $order->goodsDispatches->flatMap->lines;
        if ($currentOrder?->getRawOriginal() !== $order->getRawOriginal()
            || $this->rows($currentOrderLines) !== $this->rows($order->lines)
            || $this->rows($currentDispatches) !== $this->rows($order->goodsDispatches)
            || $this->rows($currentDispatchLines) !== $this->rows($orderDispatchLines)
            || $this->rows($currentAllocations) !== $this->rows($orderDispatchLines->flatMap->allocations)) {
            throw new MobileProblem(409, 'dispatch_departure_unavailable');
        }
    }

    private function rows(Collection $rows): array
    {
        return $rows->sortBy('id')->map(fn ($row) => $row->getRawOriginal())->values()->all();
    }

    private function summary(GoodsDispatch $dispatch, DispatchManifest $manifest, int $loaded, string $state): array
    {
        return [
            'dispatchId' => (string) $dispatch->id, 'manifestId' => (string) $manifest->id,
            'clientId' => (string) $manifest->client_id, 'warehouseId' => (string) $manifest->warehouse_id,
            'reference' => $dispatch->dispatchNumber(), 'departureDate' => $manifest->departure_date->toDateString(),
            'signedAt' => $manifest->signed_at?->utc()->toIso8601ZuluString(), 'loadedUnits' => $loaded,
            'state' => $state, 'precondition' => null,
        ];
    }

    private function receipt(GoodsDispatch $dispatch, DispatchManifest $manifest, object $receipt): array
    {
        abort_unless($receipt->completed_at !== null && $receipt->operation_key === $receipt->correlation_id, 404);
        $event = $this->event($dispatch, $manifest, $receipt);
        abort_unless($event !== null, 404);

        return $this->project($dispatch, $manifest, $receipt, $event);
    }

    private function replay(User $actor, GoodsDispatch $dispatch, DispatchManifest $manifest, object $receipt, string $fingerprint): array
    {
        abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === $manifest->client_id
            && (int) $receipt->warehouse_id === $manifest->warehouse_id
            && $this->access->compatibleWarehouse($manifest->client_id, $manifest->warehouse_id, lock: true), 404);
        if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $dispatch->id || ! hash_equals($receipt->fingerprint, $fingerprint)) {
            throw new MobileProblem(409, 'idempotency_conflict');
        }

        return $this->receipt($dispatch, $manifest, $receipt);
    }

    private function event(GoodsDispatch $dispatch, DispatchManifest $manifest, object $receipt): ?AuditLog
    {
        return AuditLog::query()->where('event', self::AUDIT_EVENT)->where('module', 'goods_dispatches')->where('source', 'mobile')
            ->where('auditable_type', $dispatch->getMorphClass())->where('auditable_id', $dispatch->id)
            ->where('user_id', $receipt->actor_id)->where('client_id', $receipt->client_id)->where('correlation_id', $receipt->correlation_id)
            ->where('metadata->manifest_id', $manifest->id)->where('metadata->warehouse_id', $manifest->warehouse_id)
            ->where('old_values->status', GoodsDispatch::STATUS_PREPARING)->where('new_values->status', GoodsDispatch::STATUS_SENT)
            ->sharedLock()->first();
    }

    private function project(GoodsDispatch $dispatch, DispatchManifest $manifest, object $receipt, AuditLog $event): array
    {
        return [
            'dispatchId' => (string) $dispatch->id, 'manifestId' => (string) $manifest->id,
            'clientId' => (string) $receipt->client_id, 'warehouseId' => (string) $receipt->warehouse_id,
            'reference' => $event->metadata['dispatch_reference'], 'loadedUnits' => $event->metadata['loaded_units'],
            'previousState' => GoodsDispatch::STATUS_PREPARING, 'state' => GoodsDispatch::STATUS_SENT,
            'sentAt' => $event->metadata['sent_at'], 'operationKey' => $receipt->operation_key, 'correlationId' => $receipt->correlation_id,
        ];
    }

    private function digest(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
