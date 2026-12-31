<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePackingParcelVoids;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class PackingParcelVoidController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const CODE = '/\APKG-[0-9A-F]{32}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePackingParcelVoids $corrections,
    ) {}

    public function index(Request $request, int $job): JsonResponse
    {
        $actor = $this->actor($request);
        $filters = Validator::make($request->query(), [
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'code' => ['sometimes', 'required', 'string', 'regex:'.self::CODE],
        ])->validate();

        return response()->json($this->corrections->corrections($actor, $job, (int) ($filters['page'] ?? 1), $filters['code'] ?? null));
    }

    public function store(Request $request, int $job, int $parcel): JsonResponse
    {
        $this->actor($request);
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 1024, 413);
        abort_unless($request->isJson(), 422);
        $input = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:code,precondition'],
            'body.code' => ['required', 'string', 'regex:'.self::CODE],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($job, $parcel, $key, $input): array {
            $this->authorize($actor);

            return $this->corrections->void($actor, $job, $parcel, $key, $input['code'], $input['precondition']);
        }));
    }

    public function operation(Request $request, int $job, string $key): JsonResponse
    {
        $this->actor($request);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($job, $key): array {
            $this->authorize($actor);

            return $this->corrections->operation($actor, $job, $key);
        }));
    }

    private function actor(Request $request): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.packing_read') === true
            && config('mobile.packing_parcel_void') === true, 404);
        $actor = $request->user();
        $this->authorize($actor);

        return $actor;
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->hasRole(Role::ALMACEN) && $this->mobile->canReadPacking($actor), 403);
    }
}
