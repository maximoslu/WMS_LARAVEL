<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ClientReturns;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PortalReturnController
{
    public function __invoke(Request $request, MobileSessionService $sessions, MobileAccess $access, ClientReturns $returns): JsonResponse
    {
        return $sessions->withLockedActor($request, function (User $actor) use ($request, $access, $returns): JsonResponse {
            abort_unless($access->hasPortalReturnsPermission($actor), 403);
            abort_unless(EnsureClientPortalSelfService::allowsReturns($actor->client), 404);
            $input = $request->validate([
                'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
                'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            ]);
            $page = $returns->list($actor, (int) ($input['limit'] ?? 20), (int) ($input['page'] ?? 1));

            return response()->json([
                'items' => array_map(static fn (array $entry): array => [
                    'id' => $entry['public_id'],
                    'reference' => $entry['reference'],
                    'state' => $entry['state'],
                    'stateLabel' => $entry['state_label'],
                    'linesCount' => (int) $entry['lines_count'],
                    'createdAt' => CarbonImmutable::parse($entry['created_at'])->utc()->format('Y-m-d\TH:i:s\Z'),
                ], $page->items()),
                'page' => $page->currentPage(),
                'nextPage' => $page->hasMorePages() && $page->currentPage() < 1000 ? $page->currentPage() + 1 : null,
            ]);
        });
    }
}
