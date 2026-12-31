<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileBookingOperations;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class BookingOperationsController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const PAIR_ID = '/\A[1-9][0-9]{0,17}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobileBookingOperations $bookings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($request): array {
            $this->authorize($actor);
            $query = Validator::make(['query' => $request->query()], [
                'query' => ['required', 'array:clientId,warehouseId,page'],
                'query.clientId' => ['required', 'string', 'regex:'.self::PAIR_ID],
                'query.warehouseId' => ['required', 'string', 'regex:'.self::PAIR_ID],
                'query.page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            ])->validate()['query'];

            return $this->bookings->queue($actor, (int) $query['clientId'], (int) $query['warehouseId'], (int) ($query['page'] ?? 1));
        }));
    }

    public function context(Request $request, int $bookingId): JsonResponse
    {
        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($request, $bookingId): array {
            $this->authorize($actor);
            abort_unless($request->query() === [], 422);

            return $this->bookings->context($actor, $bookingId);
        }));
    }

    public function store(Request $request, int $bookingId): JsonResponse
    {
        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($request, $bookingId): array {
            $this->authorize($actor);
            $key = $request->header('Idempotency-Key');
            if (! is_string($key) || preg_match(self::UUID_V4, $key) !== 1) {
                throw new MobileProblem(422, 'invalid_idempotency_key');
            }
            abort_if(strlen($request->getContent()) > 1024, 413);
            abort_unless($request->isJson() && $request->query() === [], 422);
            $input = Validator::make(['body' => $request->json()->all()], [
                'body' => ['required', 'array:action,precondition'],
                'body.action' => ['required', 'string', Rule::in(MobileBookingOperations::actions())],
                'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            ])->validate()['body'];

            return $this->bookings->transition($actor, $bookingId, $key, $input['action'], $input['precondition']);
        }));
    }

    public function operation(Request $request, int $bookingId, string $key): JsonResponse
    {
        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($request, $bookingId, $key): array {
            $this->authorize($actor);
            abort_unless($request->query() === [], 422);
            abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

            return $this->bookings->operation($actor, $bookingId, $key);
        }));
    }

    private function authorize(User $actor): void
    {
        abort_unless(MobileBookingOperations::enabled(), 404);
        abort_unless($this->mobile->canOperateBookings($actor), 403);
    }
}
