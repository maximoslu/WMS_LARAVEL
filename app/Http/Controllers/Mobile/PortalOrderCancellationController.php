<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Client;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalOrderCancellation;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalOrderCancellationController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MobilePortalOrderCancellation $cancellation,
    ) {}

    public function context(Request $request, string $orderId): JsonResponse
    {
        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->cancellation->context(
            $this->authorize($request, $actor), $orderId,
        )));
    }

    public function store(Request $request, string $orderId): JsonResponse
    {
        $receipt = $this->sessions->withLockedActor($request, function (User $actor) use ($request, $orderId): array {
            $this->authorize($request, $actor);
            $key = $request->header('Idempotency-Key');
            if (! is_string($key) || preg_match(self::UUID_V4, $key) !== 1) {
                throw new MobileProblem(422, 'invalid_idempotency_key');
            }
            abort_if(strlen($request->getContent()) > 1024, 413);
            abort_unless($request->isJson(), 422);
            $input = Validator::make(['body' => $request->json()->all()], [
                'body' => ['required', 'array:precondition'],
                'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            ])->validate()['body'];

            return $this->cancellation->cancel($actor, $orderId, $key, $input['precondition']);
        });

        return response()->json($receipt);
    }

    public function operation(Request $request, string $orderId, string $key): JsonResponse
    {
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->cancellation->operation(
            $this->authorize($request, $actor), $orderId, $key,
        )));
    }

    private function authorize(Request $request, User $actor): User
    {
        abort_unless($this->access->portalOrderCancellationEnabled(), 404);
        $client = Client::query()->whereKey($actor->client_id)->sharedLock()->first();
        $actor->setRelation('client', $client);
        abort_unless($this->access->canCancelPortalOrders($actor), 403);
        abort_unless($request->query() === [], 422);

        return $actor;
    }
}
