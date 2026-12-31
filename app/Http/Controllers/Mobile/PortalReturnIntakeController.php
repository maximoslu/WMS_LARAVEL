<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalReturnIntake;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalReturnIntakeController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePortalReturnIntake $intake,
    ) {}

    public function index(Request $request, string $action = 'authorize'): JsonResponse
    {
        $actor = $this->actor($request->user(), $action);
        $query = $request->query();
        $id = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];
        $filters = array_key_exists('clientId', $query) || array_key_exists('warehouseId', $query) ? ['clientId' => $id, 'warehouseId' => $id] : [];
        $input = Validator::make($query, $filters + [
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ])->validate();

        return response()->json($this->intake->page(
            $actor, isset($input['clientId']) ? (int) $input['clientId'] : null, isset($input['warehouseId']) ? (int) $input['warehouseId'] : null,
            (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 25), $action === 'arrive',
        ));
    }

    public function store(Request $request, string $case): JsonResponse
    {
        [$key, $input] = $this->command($request, $case, 'authorize');

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->intake->authorize(
            $this->actor($actor), $case, $key, $input['precondition'], $input['reason'], $input['requiresClientDecision'],
        )));
    }

    public function arrive(Request $request, string $case): JsonResponse
    {
        [$key, $input] = $this->command($request, $case, 'arrive');

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->intake->arrive(
            $this->actor($actor, 'arrive'), $case, $key, $input['precondition'], $input['reason'],
        )));
    }

    public function decline(Request $request, string $case): JsonResponse
    {
        [$key, $input] = $this->command($request, $case, 'decline');

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->intake->decline(
            $this->actor($actor, 'decline'), $case, $key, $input['precondition'], $input['reason'],
        )));
    }

    private function command(Request $request, string $case, string $action): array
    {
        $this->actor($request->user(), $action);
        abort_unless(strtolower($case) === $case, 404);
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
        $authorization = $action === 'authorize';
        $decision = $authorization ? ['body.requiresClientDecision' => ['required', 'boolean:strict']] : [];
        $fields = $authorization ? 'precondition,reason,requiresClientDecision' : 'precondition,reason';
        $input = Validator::make(['body' => $body], $decision + [
            'body' => ['required', 'array:'.$fields],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ])->validate()['body'];

        return [$key, $input];
    }

    public function operation(Request $request, string $case, string $key, string $action = 'authorize'): JsonResponse
    {
        $this->actor($request->user(), $action);
        abort_unless(strtolower($case) === $case && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->intake->operation(
            $this->actor($actor, $action), $case, $key, $action,
        )));
    }

    private function actor(User $actor, string $action = 'authorize'): User
    {
        $flag = match ($action) {
            'authorize' => 'mobile.return_authorization',
            'arrive' => 'mobile.return_arrival',
            'decline' => 'mobile.return_decline',
        };
        abort_unless(config('mobile.variant') === 'grouped' && config($flag) === true, 404);
        $allowed = match ($action) {
            'authorize' => $this->mobile->canAuthorizeReturns($actor),
            'arrive' => $this->mobile->canRecordPortalReturnArrival($actor),
            'decline' => $this->mobile->canDeclineReturns($actor),
        };
        abort_unless($allowed, 403);

        return $actor;
    }
}
