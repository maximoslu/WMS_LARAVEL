<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\EnsureClientPortalAccess;
use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\Client;
use App\Models\PortalCase;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalCaseReply;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalCaseReplyController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MobilePortalCaseReply $replies,
    ) {}

    public function store(Request $request, string $case): JsonResponse
    {
        $this->enabled();
        abort_unless(preg_match(self::UUID_V4, $case) === 1, 404);
        $key = (string) $request->header('Idempotency-Key');
        if (preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 415);
        abort_unless($request->query() === [], 422);
        $input = Validator::make(['reply' => $request->json()->all()], [
            'reply' => ['required', 'array:body'],
            'reply.body' => ['required', 'string', 'max:'.PortalCase::MESSAGE_LIMIT],
        ])->validate()['reply'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->replies->reply(
            $this->authorize($actor), $case, $input['body'], $key,
        )), 201);
    }

    public function operation(Request $request, string $case, string $key): JsonResponse
    {
        $this->enabled();
        abort_unless(preg_match(self::UUID_V4, $case) === 1 && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->replies->operation(
            $this->authorize($actor), $case, $key,
        )));
    }

    private function enabled(): void
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.portal_case_reply') === true, 404);
    }

    private function authorize(User $actor): User
    {
        $client = Client::query()->whereKey($actor->client_id)->sharedLock()->first();
        $actor->setRelation('client', $client);
        abort_unless(EnsureClientPortalAccess::allows($actor), 403);
        abort_unless(EnsureClientPortalSelfService::allowsClient($client), 404);
        abort_unless($this->access->canReplyToPortalCases($actor), 403);

        return $actor;
    }
}
