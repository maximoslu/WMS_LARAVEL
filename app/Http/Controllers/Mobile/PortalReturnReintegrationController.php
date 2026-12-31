<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalReturnReintegration;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalReturnReintegrationController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const ID = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePortalReturnReintegration $reintegration,
    ) {}

    public function index(Request $request, bool $rejection = false): JsonResponse
    {
        $actor = $this->actor($request->user(), $rejection);
        $input = $this->query($request, ['limit' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        return response()->json($this->reintegration->page(
            $actor, (int) $input['clientId'], (int) $input['warehouseId'], (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 25), $rejection,
        ));
    }

    public function locations(Request $request): JsonResponse
    {
        $actor = $this->actor($request->user());
        $input = $this->query($request, ['query' => ['sometimes', 'required', 'string', 'max:120']]);

        return response()->json($this->reintegration->locations(
            $actor, (int) $input['clientId'], (int) $input['warehouseId'], (int) ($input['page'] ?? 1), $input['query'] ?? null,
        ));
    }

    public function store(Request $request, string $case, int $line, bool $rejection = false): JsonResponse
    {
        $this->actor($request->user(), $rejection);
        abort_unless(strtolower($case) === $case, 404);
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 422);
        $body = $request->json()->all();
        if (is_string($body['reason'] ?? null)) {
            $body['reason'] = trim($body['reason']);
        }
        $input = Validator::make(['body' => $body], [
            'body' => ['required', $rejection ? 'array:precondition,reason' : 'array:precondition,locationId,reason'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ] + ($rejection ? [] : ['body.locationId' => self::ID]))->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->reintegration->decide(
            $this->actor($actor, $rejection), $case, $line, $key, $input['precondition'], $rejection ? null : (int) $input['locationId'], $input['reason'],
        )));
    }

    public function operation(Request $request, string $case, int $line, string $key, bool $rejection = false): JsonResponse
    {
        $this->actor($request->user(), $rejection);
        abort_unless(strtolower($case) === $case && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->reintegration->operation(
            $this->actor($actor, $rejection), $case, $line, $key, $rejection,
        )));
    }

    private function query(Request $request, array $extra): array
    {
        return Validator::make($request->query(), [
            'clientId' => self::ID, 'warehouseId' => self::ID, 'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ] + $extra)->validate();
    }

    private function actor(User $actor, bool $rejection = false): User
    {
        $flag = $rejection ? 'mobile.return_rejection' : 'mobile.return_reintegration';
        abort_unless(config('mobile.variant') === 'grouped' && config($flag) === true, 404);
        abort_unless($rejection ? $this->mobile->canRejectPortalReturns($actor) : $this->mobile->canReintegratePortalReturns($actor), 403);

        return $actor;
    }
}
