<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Client;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Bookings\BookingSubmission;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalBookingSubmission
{
    public const OPERATION = 'portal.bookings.submit';

    private const TABLE = 'mobile_portal_booking_submission_receipts';

    private const AUDIT_EVENT = 'booking_submitted';

    public function __construct(
        private readonly BookingSubmission $submission,
        private readonly AuditLogService $audit,
    ) {}

    /** The caller locks the actor and session until the request and its receipt commit. */
    public function submit(User $actor, string $key, array $input): array
    {
        $clientId = $this->activeClientId($actor);
        $receipts = DB::table(self::TABLE)->where('operation_key', $key);
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $input], JSON_THROW_ON_ERROR));
        try {
            DB::table(self::TABLE)->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $clientId,
                'fingerprint' => $fingerprint,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === $clientId, 404);
            if (! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($actor, $receipt);
        }

        $booking = $this->submission->submit($actor, $input);
        $event = $this->audit->record(
            self::AUDIT_EVENT, 'bookings', 'Solicitud de agenda registrada por el titular desde Mobile.',
            auditable: $booking, user: $actor, clientId: $clientId,
            newValues: [
                'status' => Booking::STATUS_REQUESTED, 'type' => $booking->type,
                'scheduled_date' => $booking->scheduled_date->toDateString(), 'booking_code' => $booking->referenceCode(),
            ],
            correlationId: $key, source: 'mobile',
        );
        $receipts->update(['booking_id' => $booking->id, 'completed_at' => $event->occurred_at]);

        return $this->receipt($actor, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, string $key): array
    {
        $clientId = $this->activeClientId($actor);
        $receipt = DB::table(self::TABLE)->where('operation_key', $key)->where('client_id', $clientId)
            ->where('actor_id', $actor->id)->sharedLock()->firstOrFail();

        return $this->receipt($actor, $receipt);
    }

    private function activeClientId(User $actor): int
    {
        $client = Client::query()->whereKey($actor->client_id)->where('active', true)->sharedLock()->firstOrFail(['id']);

        return (int) $client->id;
    }

    private function receipt(User $actor, object $receipt): array
    {
        abort_if($receipt->completed_at === null || $receipt->booking_id === null, 404);
        $booking = Booking::query()->where('requested_by', $actor->id)->where('client_id', $receipt->client_id)
            ->sharedLock()->findOrFail($receipt->booking_id);
        $event = AuditLog::query()->where('event', self::AUDIT_EVENT)->where('source', 'mobile')
            ->where('auditable_type', $booking->getMorphClass())->where('auditable_id', $booking->id)
            ->where('user_id', $actor->id)->where('client_id', $receipt->client_id)->where('correlation_id', $receipt->operation_key)
            ->sharedLock()->firstOrFail();
        $record = $event->new_values ?? [];
        abort_unless(($record['status'] ?? null) === Booking::STATUS_REQUESTED
            && isset($record['booking_code'], $record['type'], $record['scheduled_date']), 404);

        return [
            'operationKey' => $receipt->operation_key, 'bookingId' => (string) $booking->id,
            'clientId' => (string) $receipt->client_id, 'state' => Booking::STATUS_REQUESTED,
            'reference' => $record['booking_code'], 'type' => $record['type'], 'scheduledDate' => $record['scheduled_date'],
            'recordedAt' => $event->occurred_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->operation_key,
        ];
    }
}
