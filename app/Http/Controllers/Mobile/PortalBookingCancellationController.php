<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalBookingCancellation;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalBookingCancellationController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePortalBookingCancellation $cancellation,
    ) {}

    public function context(Request $request, int $bookingId): JsonResponse
    {
        return response()->json($this->cancellation->context($this->actor($request->user()), $bookingId));
    }

    public function store(Request $request, int $bookingId): JsonResponse
    {
        $this->actor($request->user());
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 1024, 413);
        abort_unless($request->isJson(), 422);
        $input = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:precondition'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->cancellation->cancel(
            $this->actor($actor), $bookingId, $key, $input['precondition'],
        )));
    }

    public function operation(Request $request, int $bookingId, string $key): JsonResponse
    {
        $this->actor($request->user());
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->cancellation->operation(
            $this->actor($actor), $bookingId, $key,
        )));
    }

    private function actor(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.portal_booking_cancellation') === true, 404);
        abort_unless($this->mobile->canCancelPortalBookings($actor), 403);

        return $actor;
    }
}
