<?php

namespace App\Services\Mobile;

use App\Models\Booking;

final class MobileBookingSnapshot
{
    public static function context(Booking $booking): array
    {
        return [
            'bookingId' => (string) $booking->id, 'reference' => $booking->referenceCode(),
            'clientId' => (string) $booking->client_id, 'warehouseId' => $booking->warehouse_id === null ? null : (string) $booking->warehouse_id,
            'scheduledDate' => $booking->scheduled_date->toDateString(),
            'timeFrom' => $booking->scheduled_time_from === null ? null : substr($booking->scheduled_time_from, 0, 5),
            'timeTo' => $booking->scheduled_time_to === null ? null : substr($booking->scheduled_time_to, 0, 5),
            'loadingDock' => $booking->loading_dock, 'palletsExpected' => $booking->pallets_expected,
        ];
    }

    public static function precondition(Booking $booking): string
    {
        return hash('sha256', json_encode($booking->only([
            'id', 'booking_code', 'client_id', 'warehouse_id', 'requested_by', 'status', 'type', 'scheduled_date',
            'scheduled_time_from', 'scheduled_time_to', 'loading_dock', 'pallets_expected', 'updated_at',
        ]), JSON_THROW_ON_ERROR));
    }
}
