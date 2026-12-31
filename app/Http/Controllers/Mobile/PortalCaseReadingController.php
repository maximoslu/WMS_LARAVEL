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
use Illuminate\Http\Response;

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
            $this->validateCaseId($case);
            [$page, $limit] = $this->pagination($request, 30);

            return response()->json($this->cases->thread($actor, $case, $page, $limit));
        });
    }

    public function attachments(Request $request, string $case): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request, $case): JsonResponse {
            $this->authorize($actor, attachments: true);
            $this->validateCaseId($case);
            [$page, $limit] = $this->pagination($request, 20);

            return response()->json($this->cases->attachments($actor, $case, $page, $limit));
        });
    }

    public function attachment(Request $request, string $case, string $attachment): Response
    {
        $file = $this->sessions->withLockedActor($request, function (User $actor) use ($case, $attachment): array {
            $this->authorize($actor, attachments: true);
            $this->validateCaseId($case);

            return $this->cases->attachment($actor, $case, $attachment);
        });

        return response($file['bytes'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Length' => strlen($file['bytes']),
            'Content-Disposition' => 'attachment; filename="adjunto.'.$file['extension'].'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validateCaseId(string $case): void
    {
        abort_unless(preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $case) === 1, 404);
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

    private function authorize(User $actor, bool $attachments = false): void
    {
        abort_unless(config('mobile.portal_cases_read') === true
            && (! $attachments || config('mobile.portal_case_attachments_read') === true), 404);
        abort_unless(EnsureClientPortalAccess::allows($actor), 403);
        abort_unless(EnsureClientPortalSelfService::allowsClient($actor->client), 404);
        abort_unless($this->access->canReadPortalCases($actor), 403);
    }
}
