<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobilePickingShortageReconciliation;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PickingShortageReconciliationController
{
    private const ID = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobilePickingShortageReconciliation $reconciliation,
    ) {}

    public function context(Request $request, string $reference, bool $repeat = false): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request, $repeat);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->reconciliation
            ->context($actor, $reference, $client, $warehouse, $repeat)));
    }

    public function store(Request $request, string $reference, bool $repeat = false): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request, $repeat);
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 4096, 413);
        abort_unless($request->isJson(), 422);
        $input = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:countId,precondition,reason'],
            'body.countId' => ['required', 'string', 'regex:'.self::UUID],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ])->validate()['body'];
        $input['reason'] = trim($input['reason']);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->reconciliation
            ->execute($actor, $reference, $client, $warehouse, $input, $key, $repeat)));
    }

    public function operation(Request $request, string $reference, string $key, bool $repeat = false): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request, $repeat);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->reconciliation
            ->operation($actor, $reference, $client, $warehouse, $key, $repeat)));
    }

    private function pair(Request $request, bool $repeat): array
    {
        abort_unless(MobilePickingShortageReconciliation::enabled($repeat), 404);
        abort_unless(MobilePickingShortageReconciliation::allowsRole($request->user()), 403);
        $query = Validator::make(['query' => $request->query()], [
            'query' => ['required', 'array:clientId,warehouseId'],
            'query.clientId' => self::ID,
            'query.warehouseId' => self::ID,
        ])->validate()['query'];

        return [(int) $query['clientId'], (int) $query['warehouseId']];
    }
}
