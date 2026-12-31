<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileDispatchDeparture;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class DispatchDepartureController
{
    private const ID = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileDispatchDeparture $departures,
    ) {}

    public function index(Request $request): JsonResponse
    {
        [$client, $warehouse, $page] = $this->pair($request, paginated: true);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->departures
            ->queue($actor, $client, $warehouse, $page)));
    }

    public function context(Request $request, int $dispatchId): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->departures
            ->context($actor, $dispatchId, $client, $warehouse)));
    }

    public function store(Request $request, int $dispatchId): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || preg_match(self::UUID, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 1024, 413);
        abort_unless($request->isJson(), 422);
        $input = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:precondition'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->departures
            ->depart($actor, $dispatchId, $client, $warehouse, $key, $input['precondition'])));
    }

    public function operation(Request $request, int $dispatchId, string $key): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->departures
            ->operation($actor, $dispatchId, $client, $warehouse, $key)));
    }

    private function pair(Request $request, bool $paginated = false): array
    {
        abort_unless(MobileDispatchDeparture::enabled(), 404);
        abort_unless(MobileDispatchDeparture::allowsRole($request->user()), 403);
        $query = Validator::make(['query' => $request->query()], [
            'query' => ['required', $paginated ? 'array:clientId,warehouseId,page' : 'array:clientId,warehouseId'],
            'query.clientId' => self::ID,
            'query.warehouseId' => self::ID,
            'query.page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ])->validate()['query'];

        return [(int) $query['clientId'], (int) $query['warehouseId'], (int) ($query['page'] ?? 1)];
    }
}
