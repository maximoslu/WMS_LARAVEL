<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileBookingApproval;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class BookingApprovalController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobileBookingApproval $approval,
    ) {}

    public function context(Request $request, int $bookingId, bool $rejection = false): JsonResponse
    {
        return response()->json($this->approval->context($this->actor($request->user(), $rejection), $bookingId, $rejection));
    }

    public function store(Request $request, int $bookingId, bool $rejection = false): JsonResponse
    {
        $this->actor($request->user(), $rejection);
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > ($rejection ? 8192 : 1024), 413);
        abort_unless($request->isJson(), 422);
        $body = $request->json()->all();
        $rules = [
            'body' => ['required', $rejection ? 'array:precondition,reason' : 'array:precondition'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
        ];
        if ($rejection) {
            if (is_string($body['reason'] ?? null)) {
                $body['reason'] = trim($body['reason']);
            }
            $rules['body.reason'] = ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'];
        }
        $input = Validator::make(['body' => $body], $rules)->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->approval->decide(
            $this->actor($actor, $rejection), $bookingId, $key, $input['precondition'], $input['reason'] ?? null,
        )));
    }

    public function operation(Request $request, int $bookingId, string $key, bool $rejection = false): JsonResponse
    {
        $this->actor($request->user(), $rejection);
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->approval->operation(
            $this->actor($actor, $rejection), $bookingId, $key, $rejection,
        )));
    }

    private function actor(User $actor, bool $rejection): User
    {
        $flag = $rejection ? 'mobile.booking_rejection' : 'mobile.booking_approval';
        abort_unless(config('mobile.variant') === 'grouped' && config($flag) === true, 404);
        abort_unless($rejection ? $this->mobile->canRejectBookings($actor) : $this->mobile->canApproveBookings($actor), 403);

        return $actor;
    }
}
