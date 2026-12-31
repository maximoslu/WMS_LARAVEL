<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\EnsureClientPortalAccess;
use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalCaseNotices;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PortalCaseNoticeController
{
    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MobilePortalCaseNotices $notices,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request): JsonResponse {
            $this->authorize($actor);
            $input = $request->validate([
                'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
                'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
                'unread' => ['sometimes', Rule::in(['0', '1'])],
            ]);

            return response()->json($this->notices->page(
                $actor, (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 20), $request->boolean('unread'),
            ));
        });
    }

    public function markAsRead(Request $request, string $notice): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request, $notice): JsonResponse {
            $this->authorize($actor);
            abort_unless(strtolower($notice) === $notice, 404);
            abort_unless(preg_match('/\A[ \t\r\n]*\{[ \t\r\n]*\}[ \t\r\n]*\z/', $request->getContent()) === 1, 422);

            return response()->json($this->notices->markAsRead($actor, $notice));
        });
    }

    private function authorize(User $actor): void
    {
        abort_unless(config('mobile.portal_case_notices_read') === true && config('mobile.portal_cases_read') === true, 404);
        abort_unless(EnsureClientPortalAccess::allows($actor), 403);
        abort_unless(EnsureClientPortalSelfService::allowsClient($actor->client), 404);
        abort_unless($this->access->canReadPortalCaseNotices($actor), 403);
    }
}
