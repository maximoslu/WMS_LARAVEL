<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Bookings\BookingStatusChanges;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobileBookingApproval
{
    public const OPERATION = 'bookings.approve';

    public const REJECTION = 'bookings.reject';

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $tasks,
        private readonly BookingStatusChanges $status,
        private readonly AuditLogService $audit,
    ) {}

    public function context(User $actor, int $id, bool $rejection = false): array
    {
        $booking = $this->booking($actor, $id);
        abort_unless($this->hasClientRequester($booking), 404);

        return [
            'bookingId' => (string) $booking->id, 'reference' => $booking->referenceCode(),
            'clientId' => (string) $booking->client_id, 'warehouseId' => (string) $booking->warehouse_id,
            'scheduledDate' => $booking->scheduled_date->toDateString(),
            'timeFrom' => $booking->scheduled_time_from === null ? null : substr($booking->scheduled_time_from, 0, 5),
            'timeTo' => $booking->scheduled_time_to === null ? null : substr($booking->scheduled_time_to, 0, 5),
            'loadingDock' => $booking->loading_dock, 'palletsExpected' => $booking->pallets_expected,
            'precondition' => $this->awaitingDecision($actor, $booking, $rejection ? Booking::STATUS_REJECTED : Booking::STATUS_APPROVED)
                ? $this->precondition($booking) : null,
        ];
    }

    /** The caller locks the actor and session until the canonical decision commits. */
    public function decide(User $actor, int $id, string $key, string $precondition, ?string $rejectionReason = null): array
    {
        $booking = $this->booking($actor, $id, lock: true);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $rejection = $rejectionReason !== null;
        $operation = $rejection ? self::REJECTION : self::OPERATION;
        $state = $rejection ? Booking::STATUS_REJECTED : Booking::STATUS_APPROVED;
        $intent = $rejection ? [$operation, $id, $precondition, $rejectionReason] : [$operation, $id, $precondition];
        $fingerprint = hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR));
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $booking->client_id,
                'warehouse_id' => $booking->warehouse_id, 'operation' => $operation, 'subject_id' => $id,
                'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $booking->client_id
                && (int) $receipt->warehouse_id === (int) $booking->warehouse_id, 404);
            if ($receipt->operation !== $operation || (int) $receipt->subject_id !== $id
                || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($booking, $receipt);
        }

        abort_unless($this->hasClientRequester($booking, lock: true), 404);
        abort_unless($this->awaitingDecision($actor, $booking, $state) && hash_equals($this->precondition($booking), $precondition), 409);
        abort_unless($this->status->apply($actor, $booking, ['status' => $state]), 409);
        $event = $this->audit->record(
            $rejection ? 'booking_rejected' : 'booking_approved', 'bookings',
            $rejection ? 'Solicitud de agenda rechazada desde Mobile.' : 'Solicitud de agenda autorizada desde Mobile.',
            auditable: $booking, user: $actor, clientId: $booking->client_id,
            oldValues: ['status' => Booking::STATUS_REQUESTED], newValues: ['status' => $state],
            metadata: ['warehouse_id' => $booking->warehouse_id] + ($rejection ? ['reason' => $rejectionReason] : []),
            correlationId: $key, source: 'mobile',
        );
        $receipts->update(['completed_at' => $event->occurred_at]);

        return $this->receipt($booking, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $id, string $key, bool $rejection = false): array
    {
        $booking = $this->booking($actor, $id, lock: true);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', $rejection ? self::REJECTION : self::OPERATION)
            ->where('subject_id', $id)->where('client_id', $booking->client_id)->where('warehouse_id', $booking->warehouse_id)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($booking, $receipt);
    }

    private function booking(User $actor, int $id, bool $lock = false): Booking
    {
        $scope = $this->mobile->bookingApprovalScopes($actor)->selectRaw('1')
            ->whereColumn('operational_task_scopes.client_id', 'bookings.client_id')
            ->whereColumn('operational_task_scopes.warehouse_id', 'bookings.warehouse_id');
        $booking = Booking::query()->whereExists($scope)
            ->when($lock, fn (Builder $bookings) => $bookings->lockForUpdate())->findOrFail($id);
        abort_unless($this->tasks->allows($actor, $booking->client_id, $booking->warehouse_id, $lock), 404);
        if ($lock) {
            $scopedPair = $this->mobile->bookingApprovalScopes($actor)->where('client_id', $booking->client_id)
                ->where('warehouse_id', $booking->warehouse_id)->lockForUpdate()->first(['id']);
            abort_unless($scopedPair !== null, 404);
            $client = Client::query()->whereKey($booking->client_id)->where('active', true)->sharedLock()->first(['id']);
            $warehouse = Warehouse::query()->whereKey($booking->warehouse_id)->where('active', true)
                ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $booking->client_id))
                ->sharedLock()->first(['id']);
            abort_unless($client !== null && $warehouse !== null, 404);
        }

        return $booking;
    }

    private function hasClientRequester(Booking $booking, bool $lock = false): bool
    {
        return User::query()->whereKey($booking->requested_by)->where('client_id', $booking->client_id)
            ->whereHas('role', fn (Builder $role) => $role->where('slug', Role::CLIENTE))
            ->when($lock, fn (Builder $users) => $users->sharedLock())->first(['id']) !== null;
    }

    private function awaitingDecision(User $actor, Booking $booking, string $state): bool
    {
        return $booking->status === Booking::STATUS_REQUESTED && $booking->approved_at === null
            && in_array($state, $this->status->allowedStatusesFor($actor, $booking), true);
    }

    private function precondition(Booking $booking): string
    {
        return hash('sha256', json_encode($booking->only([
            'id', 'booking_code', 'client_id', 'warehouse_id', 'requested_by', 'status', 'type', 'scheduled_date',
            'scheduled_time_from', 'scheduled_time_to', 'loading_dock', 'pallets_expected', 'updated_at',
        ]), JSON_THROW_ON_ERROR));
    }

    private function receipt(Booking $booking, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $rejection = $receipt->operation === self::REJECTION;
        $event = AuditLog::query()->where('event', $rejection ? 'booking_rejected' : 'booking_approved')->where('source', 'mobile')
            ->where('auditable_type', $booking->getMorphClass())->where('auditable_id', $booking->id)
            ->where('user_id', $receipt->actor_id)->where('client_id', $receipt->client_id)->where('correlation_id', $receipt->operation_key)
            ->where('metadata->warehouse_id', (int) $receipt->warehouse_id)->sharedLock()->firstOrFail();

        return [
            'operationKey' => $receipt->operation_key, 'bookingId' => (string) $booking->id, 'clientId' => (string) $receipt->client_id,
            'warehouseId' => (string) $receipt->warehouse_id, 'state' => $rejection ? Booking::STATUS_REJECTED : Booking::STATUS_APPROVED,
            'recordedAt' => $event->occurred_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
    }
}
