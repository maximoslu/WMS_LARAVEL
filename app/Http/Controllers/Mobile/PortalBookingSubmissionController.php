<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Bookings\BookingSubmission;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalBookingSubmission;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalBookingSubmissionController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePortalBookingSubmission $submission,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $this->actor($request->user());
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 422);

        $body = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:type,scheduledDate,carrierName,notes'],
        ])->validate()['body'];
        $fields = [
            'type' => $body['type'] ?? null,
            'scheduled_date' => $body['scheduledDate'] ?? null,
            'carrier_name' => is_string($body['carrierName'] ?? null) ? trim($body['carrierName']) : ($body['carrierName'] ?? null),
            'notes' => $body['notes'] ?? null,
        ];
        $rules = array_intersect_key(BookingSubmission::rules(false), $fields);
        $rules['scheduled_date'][] = 'date_format:Y-m-d';
        $rules['carrier_name'][] = 'regex:/[^\p{Z}\s]/u';
        $input = Validator::make($fields, $rules)->validate();

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->submission->submit(
            $this->actor($actor), $key, $input,
        )), 201);
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        $this->actor($request->user());
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->submission->operation(
            $this->actor($actor), $key,
        )));
    }

    private function actor(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.portal_booking_submission') === true, 404);
        abort_unless($this->mobile->canSubmitPortalBookings($actor), 403);

        return $actor;
    }
}
