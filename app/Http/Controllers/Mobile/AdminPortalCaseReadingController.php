<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Client;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalCaseReading;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class AdminPortalCaseReadingController
{
    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MobilePortalCaseReading $cases,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request): JsonResponse {
            [$client, $page, $limit] = $this->filters($request, $actor, 20);

            return response()->json($this->cases->adminPage($actor, $client, $page, $limit));
        });
    }

    public function show(Request $request, string $case): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request, $case): JsonResponse {
            [$client, $page, $limit] = $this->filters($request, $actor, 30);
            abort_unless(preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $case) === 1, 404);

            return response()->json($this->cases->adminThread($actor, $client, $case, $page, $limit));
        });
    }

    /** @return array{Client, int, int} */
    private function filters(Request $request, User $actor, int $defaultLimit): array
    {
        abort_unless($this->access->adminPortalCaseReadingEnabled(), 404);
        abort_unless($this->access->canReadAdminPortalCases($actor), 403);

        $query = Validator::make(['query' => $request->query()], [
            'query' => ['required', 'array:clientId,page,limit'],
            'query.clientId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,18}\z/'],
            'query.page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'query.limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ])->validate()['query'];

        $client = $this->access->adminPortalCaseClients($actor)->findOrFail($query['clientId'], ['id']);

        return [$client, (int) ($query['page'] ?? 1), (int) ($query['limit'] ?? $defaultLimit)];
    }
}
