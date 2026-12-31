<?php

namespace App\Services\Bookings;

use App\Models\Booking;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class BookingStatusChanges
{
    public function __construct(private readonly BookingNotificationService $notifications) {}

    /**
     * @return list<string>
     */
    public function allowedStatusesFor(User $user, Booking $booking): array
    {
        if ($user->hasRole(Role::CLIENTE) && (int) $user->client_id === (int) $booking->client_id && $booking->canClientCancel()) {
            return [Booking::STATUS_CANCELLED];
        }

        $booking->loadMissing('requestedBy.role');

        if ($user->canAccessRole(Role::ALMACEN) && $booking->wasRequestedByClient()) {
            return $booking->status === Booking::STATUS_REQUESTED
                ? [Booking::STATUS_APPROVED, Booking::STATUS_REJECTED]
                : [];
        }

        if ($user->hasRole(Role::ALMACEN)) {
            return [
                Booking::STATUS_PLANNED,
                Booking::STATUS_IN_PROGRESS,
                Booking::STATUS_COMPLETED,
            ];
        }

        if ($user->canAccessRole(Role::ADMINISTRACION)) {
            return array_values(array_filter(
                Booking::statuses(),
                fn (string $status): bool => $status !== $booking->status
            ));
        }

        return [];
    }

    public function apply(User $user, Booking $booking, array $validated): bool
    {
        return DB::transaction(function () use ($user, $booking, $validated): bool {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            return $this->applyLocked($user, $locked, $validated);
        }, 3);
    }

    private function applyLocked(User $user, Booking $booking, array $validated): bool
    {
        $newStatus = $validated['status'];
        $previousStatus = $booking->status;

        abort_if(! in_array($newStatus, $this->allowedStatusesFor($user, $booking), true), 403);

        if ($previousStatus === $newStatus) {
            if ($user->canAccessRole(Role::ALMACEN) && array_key_exists('internal_notes', $validated)) {
                $booking->update(['internal_notes' => $validated['internal_notes']]);
            }

            return false;
        }

        $payload = [
            'status' => $newStatus,
        ];

        if ($user->canAccessRole(Role::ALMACEN) && array_key_exists('internal_notes', $validated)) {
            $payload['internal_notes'] = $validated['internal_notes'];
        }

        if ($newStatus === Booking::STATUS_APPROVED) {
            $payload['approved_by'] = $user->id;
            $payload['approved_at'] = $booking->approved_at ?? now();
        }

        if ($newStatus === Booking::STATUS_CANCELLED) {
            $payload['cancelled_by'] = $user->id;
            $payload['cancelled_at'] = $booking->cancelled_at ?? now();
        }

        if ($newStatus !== Booking::STATUS_CANCELLED) {
            $payload['cancelled_by'] = null;
            $payload['cancelled_at'] = null;
        }

        $booking->update($payload);
        $this->notifications->notifyStatusChanged($booking->fresh(), $previousStatus);

        return true;
    }
}
