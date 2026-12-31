<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Client;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Bookings\BookingStatusChanges;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalBookingCancellation
{
    public const OPERATION = 'portal.bookings.cancel';

    private const TABLE = 'mobile_portal_booking_cancellation_receipts';

    private const AUDIT_EVENT = 'booking_cancelled';

    public function __construct(
        private readonly BookingStatusChanges $status,
        private readonly AuditLogService $audit,
    ) {}

    public function context(User $actor, int $id): array
    {
        $booking = $this->booking($actor, $id);

        return MobileBookingSnapshot::context($booking) + [
            'state' => $booking->status,
            'precondition' => $booking->canClientCancel() ? MobileBookingSnapshot::precondition($booking) : null,
        ];
    }

    /** The caller locks the actor and session until the canonical cancellation and proof commit. */
    public function cancel(User $actor, int $id, string $key, string $precondition): array
    {
        $booking = $this->booking($actor, $id, lock: true);
        $receipts = DB::table(self::TABLE)->where('operation_key', $key);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $id, $precondition], JSON_THROW_ON_ERROR));
        try {
            DB::table(self::TABLE)->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $booking->client_id,
                'booking_id' => $id, 'warehouse_id' => $booking->warehouse_id, 'fingerprint' => $fingerprint,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $booking->client_id, 404);
            if ((int) $receipt->booking_id !== $id || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($booking, $receipt);
        }

        abort_unless($booking->canClientCancel() && hash_equals(MobileBookingSnapshot::precondition($booking), $precondition), 409);
        $previousState = $booking->status;
        abort_unless($this->status->apply($actor, $booking, ['status' => Booking::STATUS_CANCELLED]), 409);
        $event = $this->audit->record(
            self::AUDIT_EVENT, 'bookings', 'Reserva de agenda cancelada por su titular desde Mobile.',
            auditable: $booking, user: $actor, clientId: $booking->client_id,
            oldValues: ['status' => $previousState], newValues: ['status' => Booking::STATUS_CANCELLED],
            metadata: ['warehouse_id' => $booking->warehouse_id], correlationId: $key, source: 'mobile',
        );
        $receipts->update(['completed_at' => $event->occurred_at]);

        return $this->receipt($booking, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $id, string $key): array
    {
        $booking = $this->booking($actor, $id, lock: true);
        $receipt = DB::table(self::TABLE)->where('operation_key', $key)->where('booking_id', $id)
            ->where('client_id', $booking->client_id)->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($booking, $receipt);
    }

    private function booking(User $actor, int $id, bool $lock = false): Booking
    {
        $booking = Booking::query()->where('client_id', $actor->client_id)
            ->when($lock, fn (Builder $bookings) => $bookings->lockForUpdate())->findOrFail($id);
        if ($lock) {
            abort_unless(Client::query()->whereKey($booking->client_id)->where('active', true)->sharedLock()->first(['id']) !== null, 404);
        }

        return $booking;
    }

    private function receipt(Booking $booking, object $receipt): array
    {
        abort_if($receipt->completed_at === null, 404);
        $event = AuditLog::query()->where('event', self::AUDIT_EVENT)->where('source', 'mobile')
            ->where('auditable_type', $booking->getMorphClass())->where('auditable_id', $booking->id)
            ->where('user_id', $receipt->actor_id)->where('client_id', $receipt->client_id)->where('correlation_id', $receipt->operation_key)
            ->sharedLock()->firstOrFail();
        $warehouse = $event->metadata['warehouse_id'] ?? null;
        abort_unless(($event->new_values['status'] ?? null) === Booking::STATUS_CANCELLED
            && ($warehouse === null ? $receipt->warehouse_id === null : (int) $warehouse === (int) $receipt->warehouse_id), 404);

        return [
            'operationKey' => $receipt->operation_key, 'bookingId' => (string) $booking->id, 'clientId' => (string) $receipt->client_id,
            'warehouseId' => $receipt->warehouse_id === null ? null : (string) $receipt->warehouse_id, 'state' => Booking::STATUS_CANCELLED,
            'recordedAt' => $event->occurred_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->operation_key,
        ];
    }
}
