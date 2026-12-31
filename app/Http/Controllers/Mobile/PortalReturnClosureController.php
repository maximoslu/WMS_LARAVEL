<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalReturnClosure;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalReturnClosureController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePortalReturnClosure $closure,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request->user());
        $id = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];
        $input = Validator::make($request->query(), [
            'clientId' => $id, 'warehouseId' => $id,
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ])->validate();

        return response()->json($this->closure->page(
            $actor, (int) $input['clientId'], (int) $input['warehouseId'],
            (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 25),
        ));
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
            'body' => ['required', 'array:precondition,reason'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->closure->close(
            $this->actor($actor), $case, $key, $input['precondition'], $input['reason'],
        )));
    }

    public function operation(Request $request, string $case, string $key): JsonResponse
    {
        abort_unless(strtolower($case) === $case && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->closure->operation(
            $this->actor($actor), $case, $key,
        )));
    }

    private function actor(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.return_closure') === true, 404);
        abort_unless($this->mobile->canClosePortalReturns($actor), 403);

        return $actor;
    }
}
