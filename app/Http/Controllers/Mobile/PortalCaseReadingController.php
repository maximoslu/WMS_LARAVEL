<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\EnsureClientPortalAccess;
use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalCaseReading;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PortalCaseReadingController
{
    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MobilePortalCaseReading $cases,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request): JsonResponse {
            $this->authorize($actor);
            [$page, $limit] = $this->pagination($request, 20);

            return response()->json($this->cases->page($actor, $page, $limit));
        });
    }

    public function show(Request $request, string $case): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request, $case): JsonResponse {
            $this->authorize($actor);
            abort_unless(preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $case) === 1, 404);
            [$page, $limit] = $this->pagination($request, 30);

            return response()->json($this->cases->thread($actor, $case, $page, $limit));
        });
    }

    /** @return array{int, int} */
    private function pagination(Request $request, int $defaultLimit): array
    {
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return [(int) ($input['page'] ?? 1), (int) ($input['limit'] ?? $defaultLimit)];
    }

    private function authorize(User $actor): void
    {
        abort_unless(config('mobile.portal_cases_read') === true, 404);
        abort_unless(EnsureClientPortalAccess::allows($actor), 403);
        abort_unless(EnsureClientPortalSelfService::allowsClient($actor->client), 404);
        abort_unless($this->access->canReadPortalCases($actor), 403);
    }
}
