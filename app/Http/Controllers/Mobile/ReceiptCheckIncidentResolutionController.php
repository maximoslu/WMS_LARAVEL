<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileReceiptCheckIncidentResolution;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ReceiptCheckIncidentResolutionController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileReceiptCheckIncidentResolution $resolutions,
    ) {}

    public function show(Request $request, int $task): JsonResponse
    {
        $context = $this->sessions->withLockedActor($request, function (User $actor) use ($request, $task): array {
            $this->authorize($request, $actor);

            return $this->resolutions->context($actor, $task);
        });

        return response()->json($context);
    }

    public function store(Request $request, int $task): JsonResponse
    {
        $receipt = $this->sessions->withLockedActor($request, function (User $actor) use ($request, $task): array {
            $this->authorize($request, $actor);
            $key = $request->header('Idempotency-Key');
            if (! is_string($key) || preg_match(self::UUID, $key) !== 1) {
                throw new MobileProblem(422, 'invalid_idempotency_key');
            }
            abort_unless($request->isJson(), 422);
            $body = $request->json()->all();
            abort_unless(is_int($body['version'] ?? null), 422);
            $input = Validator::make(['body' => $body], [
                'body' => ['required', 'array:version,precondition,reason'],
                'body.version' => ['required', 'integer', 'min:1', 'max:'.MobileReceiptCheckIncidentResolution::MAX_INPUT_VERSION],
                'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
                'body.reason' => ['required', 'string', 'max:1000'],
            ])->validate()['body'];

            return $this->resolutions->resolve($actor, $task, $input, $key);
        });

        return response()->json($receipt);
    }

    public function operation(Request $request, int $task, string $key): JsonResponse
    {
        $receipt = $this->sessions->withLockedActor($request, function (User $actor) use ($request, $task, $key): array {
            $this->authorize($request, $actor);
            abort_unless(preg_match(self::UUID, $key) === 1, 404);

            return $this->resolutions->operation($actor, $task, $key);
        });

        return response()->json($receipt);
    }

    private function authorize(Request $request, User $actor): void
    {
        abort_unless(MobileReceiptCheckIncidentResolution::enabled(), 404);
        abort_unless(MobileReceiptCheckIncidentResolution::allowsActor($actor), 403);
        abort_unless($request->query() === [], 422);
    }
}
