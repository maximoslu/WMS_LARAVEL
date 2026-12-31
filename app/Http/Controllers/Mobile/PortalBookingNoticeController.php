<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalBookingNotices;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PortalBookingNoticeController
{
    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MobilePortalBookingNotices $notices,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request): JsonResponse {
            $this->authorize($actor);
            abort_unless(array_diff(array_keys($request->query()), ['page', 'limit', 'unread']) === [], 422);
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
            abort_unless(preg_match(MobilePortalBookingNotices::NOTICE_ID, $notice) === 1, 404);
            abort_unless($request->query() === [] && $request->isJson(), 422);
            MobileApiResponse::requireEmptyJsonObject($request);

            return response()->json($this->notices->markAsRead($actor, $notice));
        });
    }

    private function authorize(User $actor): void
    {
        abort_unless($this->access->portalBookingNoticesEnabled(), 404);
        abort_unless($this->access->canReadPortalBookingNotices($actor), 403);
    }
}
