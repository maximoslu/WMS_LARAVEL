<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalReturnDisposition;
use App\Services\Mobile\MobileReturnDisposition;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PortalReturnDispositionController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const ID = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePortalReturnDisposition $returns,
    ) {}

    public function index(Request $request, string $disposition = 'accept'): JsonResponse
    {
        $mode = MobileReturnDisposition::from($disposition);
        $actor = $this->actor($request->user(), $mode);
        $input = $this->query($request, ['limit' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        return response()->json($this->returns->page(
            $actor, (int) $input['clientId'], (int) $input['warehouseId'], (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 25), $mode,
        ));
    }

    public function locations(Request $request, string $disposition = 'accept'): JsonResponse
    {
        $mode = MobileReturnDisposition::from($disposition);
        $actor = $this->actor($request->user(), $mode);
        $input = $this->query($request, ['query' => ['sometimes', 'required', 'string', 'max:120']]);

        return response()->json($this->returns->locations(
            $actor, (int) $input['clientId'], (int) $input['warehouseId'], (int) ($input['page'] ?? 1), $input['query'] ?? null, $mode,
        ));
    }

    public function store(Request $request, string $case, int $line, string $disposition = 'accept'): JsonResponse
    {
        $mode = MobileReturnDisposition::from($disposition);
        $this->actor($request->user(), $mode);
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
            'body' => ['required', $mode->requiresLocation() ? 'array:precondition,locationId,reason' : 'array:precondition,reason'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ] + ($mode->requiresLocation() ? ['body.locationId' => self::ID] : []))->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->returns->decide(
            $this->actor($actor, $mode), $case, $line, $key, $input['precondition'],
            $mode->requiresLocation() ? (int) $input['locationId'] : null, $input['reason'], $mode,
        )));
    }

    public function operation(Request $request, string $case, int $line, string $key, string $disposition = 'accept'): JsonResponse
    {
        $mode = MobileReturnDisposition::from($disposition);
        $this->actor($request->user(), $mode);
        abort_unless(strtolower($case) === $case && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->returns->operation(
            $this->actor($actor, $mode), $case, $line, $key, $mode,
        )));
    }

    private function query(Request $request, array $extra): array
    {
        return Validator::make($request->query(), [
            'clientId' => self::ID, 'warehouseId' => self::ID, 'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ] + $extra)->validate();
    }

    private function actor(User $actor, MobileReturnDisposition $mode): User
    {
        abort_unless($mode->enabled(), 404);
        abort_unless($this->mobile->canManagePortalReturnDispositions($actor), 403);

        return $actor;
    }
}
