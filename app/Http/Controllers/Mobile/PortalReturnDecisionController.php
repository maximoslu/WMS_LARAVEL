<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalReturnDecision;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalReturnDecisionController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePortalReturnDecision $decision,
    ) {}

    public function context(Request $request, string $case): JsonResponse
    {
        abort_unless(strtolower($case) === $case, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->decision->context(
            $this->actor($actor), $case,
        )));
    }

    public function store(Request $request, string $case): JsonResponse
    {
        $this->actor($request->user());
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
        $input = Validator::make(['body' => $body], [
            'body' => ['required', 'array:precondition,outcome,reason'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.outcome' => ['required', 'in:approved,declined'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->decision->decide(
            $this->actor($actor), $case, $key, $input['precondition'], $input['outcome'], $input['reason'],
        )));
    }

    public function operation(Request $request, string $case, string $key): JsonResponse
    {
        abort_unless(strtolower($case) === $case && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->decision->operation(
            $this->actor($actor), $case, $key,
        )));
    }

    private function actor(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.portal_return_decision') === true, 404);
        abort_unless($this->mobile->portalOwner($actor), 403);
        abort_unless($this->mobile->canRecordPortalReturnDecision($actor), 404);

        return $actor;
    }
}
