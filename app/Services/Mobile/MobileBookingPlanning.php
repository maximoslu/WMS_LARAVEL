<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobileBookingPlanning
{
    public const OPERATION = 'bookings.plan';

    private const AUDIT_EVENT = 'booking_operational_slot_assigned';

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $tasks,
        private readonly AuditLogService $audit,
    ) {}

    public function queue(User $actor, int $clientId, int $page): array
    {
        $this->requireScopedClient($actor, $clientId);
        $bookings = $this->bookings($actor)->where('bookings.client_id', $clientId)->whereNull('warehouse_id')
            ->where('status', Booking::STATUS_REQUESTED)->whereNull('approved_at')
            ->orderBy('scheduled_date')->orderBy('id')->simplePaginate(25, page: $page);

        return [
            'clientId' => (string) $clientId, 'page' => $page,
            'nextPage' => $bookings->hasMorePages() && $page < 1000 ? $page + 1 : null,
            'items' => $bookings->getCollection()->map(fn (Booking $booking): array => MobileBookingSnapshot::context($booking) + [
                'precondition' => MobileBookingSnapshot::precondition($booking),
            ])->all(),
        ];
    }

    public function warehouses(User $actor, int $clientId, int $page): array
    {
        $this->requireScopedClient($actor, $clientId);
        $naves = $this->scopedWarehouses($actor, $clientId)->orderBy('name')->orderBy('id')->simplePaginate(25, page: $page);

        return [
            'clientId' => (string) $clientId, 'page' => $page,
            'nextPage' => $naves->hasMorePages() && $page < 1000 ? $page + 1 : null,
            'items' => $naves->getCollection()->map(fn (Warehouse $warehouse): array => [
                'id' => (string) $warehouse->id, 'name' => $warehouse->name, 'code' => $warehouse->code,
            ])->all(),
        ];
    }

    /** The caller locks the actor and session until the slot and receipt commit. */
    public function assign(User $actor, int $id, string $key, string $precondition, int $warehouseId, array $slot, string $reason): array
    {
        $booking = $this->bookings($actor)->lockForUpdate()->findOrFail($id);
        $clientId = (int) $booking->client_id;
        Client::query()->whereKey($clientId)->where('active', true)->sharedLock()->firstOrFail(['id']);
        User::query()->whereKey($booking->requested_by)->where('client_id', $clientId)
            ->whereHas('role', fn (Builder $role) => $role->where('slug', Role::CLIENTE))->sharedLock()->firstOrFail(['id']);
        $destination = $this->scopedWarehouses($actor, $clientId)->sharedLock()->findOrFail($warehouseId);
        abort_unless($this->tasks->allows($actor, $clientId, $destination->id, lock: true), 404);

        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        ksort($slot);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $id, $precondition, $warehouseId, $slot, $reason], JSON_THROW_ON_ERROR));
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $clientId,
                'warehouse_id' => $warehouseId, 'operation' => self::OPERATION, 'subject_id' => $id,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === $clientId, 404);
            if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $id
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($booking, $receipt);
        }

        abort_unless($booking->status === Booking::STATUS_REQUESTED && $booking->warehouse_id === null
            && $booking->approved_at === null && hash_equals(MobileBookingSnapshot::precondition($booking), $precondition), 409);
        $old = MobileBookingSnapshot::context($booking);
        $booking->update(['warehouse_id' => $warehouseId] + $slot);
        $new = MobileBookingSnapshot::context($booking->refresh());
        $event = $this->audit->record(
            self::AUDIT_EVENT, 'bookings', 'Nave y franja operativa registradas desde Mobile.',
            auditable: $booking, user: $actor, clientId: $clientId,
            oldValues: $old, newValues: $new + ['state' => Booking::STATUS_REQUESTED],
            metadata: ['warehouse_id' => $warehouseId, 'reason' => $reason], correlationId: $key, source: 'mobile',
        );
        $receipts->update(['completed_at' => $event->occurred_at]);

        return $this->receipt($booking, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $id, string $key): array
    {
        $booking = $this->bookings($actor)->lockForUpdate()->findOrFail($id);
        abort_if($booking->warehouse_id === null, 404);
        abort_unless($this->tasks->allows($actor, (int) $booking->client_id, (int) $booking->warehouse_id, lock: true), 404);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('actor_id', $actor->id)->where('client_id', $booking->client_id)->where('warehouse_id', $booking->warehouse_id)
            ->where('subject_id', $id)->sharedLock()->firstOrFail();

        return $this->receipt($booking, $receipt);
    }

    private function requireScopedClient(User $actor, int $clientId): void
    {
        abort_unless($this->scopedWarehouses($actor, $clientId)->exists(), 404);
    }

    /** @return Builder<Warehouse> */
    private function scopedWarehouses(User $actor, int $clientId): Builder
    {
        $scopes = $this->mobile->bookingApprovalScopes($actor)->where('client_id', $clientId)->selectRaw('1')
            ->whereColumn('operational_task_scopes.warehouse_id', 'warehouses.id');

        return Warehouse::query()->where('active', true)
            ->where(fn (Builder $warehouses) => $warehouses->whereNull('client_id')->orWhere('client_id', $clientId))
            ->whereExists($scopes);
    }

    /** @return Builder<Booking> */
    private function bookings(User $actor): Builder
    {
        $scopes = $this->mobile->bookingApprovalScopes($actor)->selectRaw('1')
            ->whereColumn('operational_task_scopes.client_id', 'bookings.client_id')
            ->where(fn (Builder $pairs) => $pairs->whereNull('bookings.warehouse_id')
                ->orWhereColumn('operational_task_scopes.warehouse_id', 'bookings.warehouse_id'));

        return Booking::query()->whereExists($scopes)->whereHas('client', fn (Builder $query) => $query->where('active', true))
            ->whereHas('requestedBy', fn (Builder $requester) => $requester->whereColumn('users.client_id', 'bookings.client_id')
                ->whereHas('role', fn (Builder $role) => $role->where('slug', Role::CLIENTE)));
    }

    private function receipt(Booking $booking, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = AuditLog::query()->where('event', self::AUDIT_EVENT)->where('source', 'mobile')
            ->where('auditable_type', $booking->getMorphClass())->where('auditable_id', $booking->id)
            ->where('user_id', $receipt->actor_id)->where('client_id', $receipt->client_id)
            ->where('correlation_id', $receipt->operation_key)->sharedLock()->firstOrFail();
        $new = $event->new_values ?? [];
        abort_unless(($new['state'] ?? null) === Booking::STATUS_REQUESTED
            && ($new['warehouseId'] ?? null) === (string) $receipt->warehouse_id, 404);

        return $new + [
            'operationKey' => $receipt->operation_key, 'recordedAt' => $event->occurred_at->utc()->toIso8601ZuluString(),
            'correlationId' => $receipt->correlation_id,
        ];
    }
}
