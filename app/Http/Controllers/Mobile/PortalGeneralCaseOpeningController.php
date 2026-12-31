<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\EnsureClientPortalAccess;
use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\Client;
use App\Models\PortalCase;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalCaseOpening;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PortalGeneralCaseOpeningController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const CLIENT_ID = 'regex:/\A[1-9][0-9]{0,18}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MobilePortalCaseOpening $opening,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $this->assertEnabled();
        $key = (string) $request->header('Idempotency-Key');
        if (preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 415);
        abort_unless($request->query() === [], 422);
        $input = Validator::make(['opening' => $request->json()->all()], [
            'opening' => ['required', 'array:clientId,category,subject,body'],
            'opening.clientId' => ['required', 'string', self::CLIENT_ID],
            'opening.category' => ['required', 'string', Rule::in(array_keys(PortalCase::CATEGORIES))],
            'opening.subject' => ['required', 'string', 'max:'.PortalCase::SUBJECT_LIMIT],
            'opening.body' => ['required', 'string', 'max:'.PortalCase::MESSAGE_LIMIT],
        ])->validate()['opening'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->opening->open(
            $this->authorize($actor, $input['clientId']), $key, $input['category'], $input['subject'], $input['body'],
        )), 201);
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        $this->assertEnabled();
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);
        $query = Validator::make(['query' => $request->query()], [
            'query' => ['required', 'array:clientId'],
            'query.clientId' => ['required', 'string', self::CLIENT_ID],
        ])->validate()['query'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->opening->operation(
            $this->authorize($actor, $query['clientId']), $key,
        )));
    }

    private function assertEnabled(): void
    {
        abort_unless($this->access->portalCaseOpeningEnabled(), 404);
    }

    private function authorize(User $actor, string $clientId): User
    {
        $client = Client::query()->whereKey($actor->client_id)->sharedLock()->first();
        $actor->setRelation('client', $client);
        abort_unless(EnsureClientPortalAccess::allows($actor), 403);
        abort_unless(EnsureClientPortalSelfService::allowsClient($client) && (string) $client->id === $clientId, 404);
        abort_unless($this->access->canOpenPortalGeneralCase($actor), 403);

        return $actor;
    }
}
