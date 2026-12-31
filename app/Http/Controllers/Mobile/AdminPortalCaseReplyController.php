<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Client;
use App\Models\PortalCase;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileAdminPortalCaseReply;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class AdminPortalCaseReplyController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MobileAdminPortalCaseReply $replies,
    ) {}

    public function store(Request $request, string $case): JsonResponse
    {
        $this->assertEnabled();
        abort_unless(preg_match(self::UUID_V4, $case) === 1, 404);
        $key = (string) $request->header('Idempotency-Key');
        if (preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 415);
        $input = Validator::make(['reply' => $request->json()->all()], [
            'reply' => ['required', 'array:body,status,assignToMe'],
            'reply.body' => ['required', 'string', 'max:'.PortalCase::MESSAGE_LIMIT],
            'reply.status' => ['sometimes', 'required', 'string', Rule::in(array_keys(PortalCase::STATES))],
            'reply.assignToMe' => ['sometimes', 'required', 'boolean:strict'],
        ])->validate()['reply'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->replies->reply(
            $actor, $this->client($request, $actor), $case, $input, $key,
        )), 201);
    }

    public function operation(Request $request, string $case, string $key): JsonResponse
    {
        $this->assertEnabled();
        abort_unless(preg_match(self::UUID_V4, $case) === 1 && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->replies->operation(
            $actor, $this->client($request, $actor), $case, $key,
        )));
    }

    private function assertEnabled(): void
    {
        abort_unless($this->access->adminPortalCaseReadingEnabled() && config('mobile.admin_portal_case_reply') === true, 404);
    }

    private function client(Request $request, User $actor): Client
    {
        abort_unless($this->access->canReadAdminPortalCases($actor), 403);
        $query = Validator::make(['query' => $request->query()], [
            'query' => ['required', 'array:clientId'],
            'query.clientId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,18}\z/'],
        ])->validate()['query'];

        return $this->access->lockAdminPortalCaseClient($actor, $query['clientId']);
    }
}
