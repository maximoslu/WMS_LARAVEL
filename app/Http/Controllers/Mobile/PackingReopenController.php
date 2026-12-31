<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePackingReopen;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class PackingReopenController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePackingReopen $reopen,
    ) {}

    public function context(Request $request, int $job): JsonResponse
    {
        return response()->json($this->reopen->context($this->actor($request), $job));
    }

    public function store(Request $request, int $job): JsonResponse
    {
        $this->actor($request);
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 422);
        $input = $request->json()->all();
        $precondition = $input['precondition'] ?? null;
        $reason = $input['reason'] ?? null;
        abort_unless(count($input) === 2 && is_string($precondition)
            && preg_match('/\A[0-9a-f]{64}\z/', $precondition) === 1 && is_string($reason), 422);
        $reason = trim($reason);
        abort_unless(preg_match('/[^\p{Z}\s]/u', $reason) === 1 && Str::length($reason) <= 1000, 422);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($job, $key, $precondition, $reason): array {
            $this->authorize($actor);

            return $this->reopen->reopen($actor, $job, $key, $precondition, $reason);
        }));
    }

    public function operation(Request $request, int $job, string $key): JsonResponse
    {
        $this->actor($request);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($job, $key): array {
            $this->authorize($actor);

            return $this->reopen->operation($actor, $job, $key);
        }));
    }

    private function actor(Request $request): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.packing_read') === true
            && config('mobile.packing_reopen') === true, 404);
        $actor = $request->user();
        $this->authorize($actor);

        return $actor;
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION) && $this->mobile->canReadPacking($actor), 403);
    }
}
