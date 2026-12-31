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
                'items' => array_map($this->summary(...), $page->items()),
                'page' => $page->currentPage(),
                'nextPage' => $page->hasMorePages() && $page->currentPage() < 1000 ? $page->currentPage() + 1 : null,
            ]);
        });
    }

    public function show(Request $request, string $publicId, MobileSessionService $sessions, MobileAccess $access, ClientReturns $returns): JsonResponse
    {
        return $sessions->withLockedActor($request, function (User $actor) use ($publicId, $access, $returns): JsonResponse {
            abort_unless($access->hasPortalReturnDetailPermission($actor), 403);
            abort_unless(EnsureClientPortalSelfService::allowsReturns($actor->client), 404);
            $entry = $returns->detail($actor, $publicId);

            return response()->json([
                'summary' => $this->summary($entry),
                'orderReference' => $entry['order'],
                'expeditionReference' => $entry['expedition'],
                'arrivedAt' => $this->timestamp($entry['arrived_at']),
                'closedAt' => $this->timestamp($entry['closed_at']),
                'lines' => array_map(static fn (array $line): array => [
                    'article' => $line['description'],
                    'expectedUnits' => (int) $line['expected_units'],
                    'receivedUnits' => $line['received_units'] === null ? null : (int) $line['received_units'],
                    'stateLabel' => $line['state_label'],
                ], $entry['lines']),
                'communications' => array_map(fn (array $communication): array => [
                    'message' => $communication['message'],
                    'decision' => $communication['kind'] === 'client_decision'
                        && in_array($communication['outcome'], ['approved', 'declined'], true) ? $communication['outcome'] : null,
                    'createdAt' => $this->timestamp($communication['created_at']),
                ], $entry['communications']),
            ]);
        });
    }

    private function summary(array $entry): array
    {
        return [
            'id' => $entry['public_id'],
            'reference' => $entry['reference'],
            'state' => $entry['state'],
            'stateLabel' => $entry['state_label'],
            'linesCount' => (int) $entry['lines_count'],
            'createdAt' => $this->timestamp($entry['created_at']),
        ];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
