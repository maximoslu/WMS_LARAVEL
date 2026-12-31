<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Bookings\BookingSubmission;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileBookingPlanning;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class BookingPlanningController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const ID = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobileBookingPlanning $planning,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request->user());
        [$clientId, $page] = $this->query($request);

        return response()->json($this->planning->queue($actor, $clientId, $page));
    }

    public function warehouses(Request $request): JsonResponse
    {
        $actor = $this->actor($request->user());
        [$clientId, $page] = $this->query($request);

        return response()->json($this->planning->warehouses($actor, $clientId, $page));
    }

    public function store(Request $request, int $bookingId): JsonResponse
    {
        $this->actor($request->user());
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 422);

        $body = $request->json()->all();
        if (is_string($body['reason'] ?? null)) {
            $body['reason'] = trim($body['reason']);
        }
        $input = Validator::make(['body' => $body], [
            'body' => ['required', 'array:warehouseId,precondition,reason,timeFrom,timeTo,loadingDock,palletsExpected'],
            'body.warehouseId' => self::ID,
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
            'body.palletsExpected' => ['sometimes', 'nullable', 'integer:strict', 'min:0', 'max:2147483647'],
        ])->validate()['body'];
        $names = [
            'timeFrom' => 'scheduled_time_from', 'timeTo' => 'scheduled_time_to',
            'loadingDock' => 'loading_dock', 'palletsExpected' => 'pallets_expected',
        ];
        $fields = [];
        foreach ($names as $wire => $wms) {
            if (array_key_exists($wire, $body)) {
                $fields[$wms] = $body[$wire];
            }
        }
        $rules = array_intersect_key(BookingSubmission::rules(true), array_flip($names));
        foreach (['scheduled_time_from', 'scheduled_time_to'] as $field) {
            $rules[$field][0] = 'required';
        }
        $slot = Validator::make($fields, $rules)->validate();

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->planning->assign(
            $this->actor($actor), $bookingId, $key, $input['precondition'], (int) $input['warehouseId'], $slot, $input['reason'],
        )));
    }

    public function operation(Request $request, int $bookingId, string $key): JsonResponse
    {
        $this->actor($request->user());
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->planning->operation(
            $this->actor($actor), $bookingId, $key,
        )));
    }

    /** @return array{int, int} */
    private function query(Request $request): array
    {
        $data = Validator::make($request->query(), [
            'clientId' => self::ID, 'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ])->validate();

        return [(int) $data['clientId'], (int) ($data['page'] ?? 1)];
    }

    private function actor(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.booking_planning') === true, 404);
        abort_unless($this->mobile->canPlanBookings($actor), 403);

        return $actor;
    }
}
