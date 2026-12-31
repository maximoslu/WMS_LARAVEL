<?php

namespace App\Services\Bookings;

use App\Models\Booking;
use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\Rule;

final class BookingSubmission
{
    public function __construct(private readonly BookingNotificationService $notifications) {}

    public static function rules(bool $isInternal): array
    {
        return [
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'type' => ['required', Rule::in(Booking::types())],
            'scheduled_date' => ['required', 'date'],
            'scheduled_time_from' => [$isInternal ? 'nullable' : 'prohibited', 'date_format:H:i'],
            'scheduled_time_to' => [$isInternal ? 'nullable' : 'prohibited', 'date_format:H:i', 'after_or_equal:scheduled_time_from'],
            'contact_name' => [$isInternal ? 'nullable' : 'prohibited', 'string', 'max:255'],
            'contact_phone' => [$isInternal ? 'nullable' : 'prohibited', 'string', 'max:255'],
            'carrier_name' => [$isInternal ? 'nullable' : 'required', 'string', 'max:255'],
            'vehicle_plate' => [$isInternal ? 'nullable' : 'prohibited', 'string', 'max:255'],
            'driver_name' => [$isInternal ? 'nullable' : 'prohibited', 'string', 'max:255'],
            'pallets_expected' => [$isInternal ? 'nullable' : 'prohibited', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => [$isInternal ? 'nullable' : 'prohibited', 'string', 'max:5000'],
            'assigned_to' => [$isInternal ? 'nullable' : 'prohibited', 'integer', 'exists:users,id'],
            'warehouse_id' => [$isInternal ? 'nullable' : 'prohibited', 'integer', 'exists:warehouses,id'],
            'origin_destination' => [$isInternal ? 'nullable' : 'prohibited', 'string', 'max:255'],
            'document_reference' => [$isInternal ? 'nullable' : 'prohibited', 'string', 'max:255'],
            'loading_dock' => [$isInternal ? 'nullable' : 'prohibited', 'string', 'max:255'],
        ];
    }

    public function submit(User $user, array $validated): Booking
    {
        $clientId = $user->hasRole(Role::CLIENTE)
            ? (int) $user->client_id
            : (int) ($validated['client_id'] ?? 0);

        abort_if($clientId <= 0, 422, 'Debes seleccionar un cliente valido para el booking.');

        $payload = [
            'client_id' => $clientId,
            'requested_by' => $user->id,
            'status' => Booking::STATUS_REQUESTED,
            'type' => $validated['type'],
            'scheduled_date' => $validated['scheduled_date'],
            'scheduled_time_from' => $validated['scheduled_time_from'] ?? null,
            'scheduled_time_to' => $validated['scheduled_time_to'] ?? null,
            'contact_name' => $validated['contact_name'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'carrier_name' => $validated['carrier_name'] ?? null,
            'vehicle_plate' => $validated['vehicle_plate'] ?? null,
            'driver_name' => $validated['driver_name'] ?? null,
            'pallets_expected' => $validated['pallets_expected'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'origin_destination' => $validated['origin_destination'] ?? null,
            'document_reference' => $validated['document_reference'] ?? null,
            'loading_dock' => $validated['loading_dock'] ?? null,
        ];

        if ($user->canAccessRole(Role::ALMACEN)) {
            $payload['internal_notes'] = $validated['internal_notes'] ?? null;
            $payload['assigned_to'] = $validated['assigned_to'] ?? null;
            $payload['warehouse_id'] = $validated['warehouse_id'] ?? null;
        }

        $booking = Booking::query()->create($payload);

        $this->notifications->notifySubmitted($booking);

        return $booking;
    }
}
