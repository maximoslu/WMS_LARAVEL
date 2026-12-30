<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePackingConfirmation;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PackingConfirmationController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePackingConfirmation $packing,
    ) {}

    public function context(Request $request, int $job): JsonResponse
    {
        return response()->json($this->packing->context($this->actor($request), $job));
    }

    public function confirm(Request $request, int $job): JsonResponse
    {
        $this->actor($request);
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 1024, 413);
        abort_unless($request->isJson(), 422);
        $input = $request->json()->all();
        $precondition = $input['precondition'] ?? null;
        abort_unless(array_keys($input) === ['precondition'] && is_string($precondition)
            && preg_match('/\A[0-9a-f]{64}\z/', $precondition) === 1, 422);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($job, $key, $precondition): array {
            $this->authorize($actor);

            return $this->packing->confirm($actor, $job, $key, $precondition);
        }));
    }

    public function operation(Request $request, int $job, string $key): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);

        return response()->json($this->packing->operation($actor, $job, $key));
    }

    private function actor(Request $request): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.packing_read') === true
            && config('mobile.packing_confirm') === true, 404);
        $actor = $request->user();
        $this->authorize($actor);

        return $actor;
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->hasRole(Role::ALMACEN) && $this->mobile->canReadPacking($actor), 403);
    }
}
