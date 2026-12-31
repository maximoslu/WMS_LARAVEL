<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileInboundAlertInbox;
use App\Services\Mobile\MobileSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class InboundAlertInboxController
{
    public function __construct(private readonly MobileInboundAlertInbox $inbox) {}

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'state' => ['sometimes', 'string', 'in:all,unread'],
        ]);

        return response()->json($this->inbox->list(
            $request->user(),
            (int) ($input['page'] ?? 1),
            (int) ($input['limit'] ?? 20),
            unreadOnly: ($input['state'] ?? 'all') === 'unread',
        ));
    }

    public function show(Request $request, string $notification): JsonResponse
    {
        return response()->json($this->inbox->open($request->user(), $notification));
    }

    public function markRead(Request $request, string $notification, MobileSessionService $sessions): Response
    {
        $input = json_decode($request->getContent());
        abort_unless($input instanceof stdClass && (array) $input === [], 422);

        $sessions->withLockedActor($request, fn (User $actor) => $this->inbox->markRead($actor, $notification));

        return response()->noContent();
    }
}
