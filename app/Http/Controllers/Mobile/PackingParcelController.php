<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePackingParcels;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\PackingStation;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PackingParcelController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePackingParcels $parcels,
    ) {}

    public function context(Request $request, int $job): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json($this->parcels->context($actor, $job, (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 20)));
    }

    public function store(Request $request, int $job): JsonResponse
    {
        $this->actor($request);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        $input = $this->input($request);
        try {
            $receipt = $this->sessions->withLockedActor($request, function (User $actor) use ($job, $input, $key): array {
                $this->authorize($actor);

                return $this->parcels->store($actor, $job, $input, $key);
            });
        } catch (UniqueConstraintViolationException) {
            throw new MobileProblem(409, 'idempotency_conflict');
        }

        return response()->json($receipt);
    }

    public function operation(Request $request, int $job, string $key): JsonResponse
    {
        $actor = $this->actor($request);

        return response()->json($this->parcels->operation($actor, $job, $this->key($key, 404)));
    }

    private function actor(Request $request): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.packing_read') === true
            && config('mobile.packing_parcel') === true, 404);
        $actor = $request->user();
        $this->authorize($actor);

        return $actor;
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->hasRole(Role::ALMACEN) && $this->mobile->canReadPacking($actor), 403);
    }

    private function input(Request $request): array
    {
        abort_if(strlen($request->getContent()) > 4096, 413);
        abort_unless($request->isJson(), 422);
        $data = $request->json()->all();
        foreach (['weightGrams', 'lengthMm', 'widthMm', 'heightMm'] as $field) {
            abort_unless(is_int($data[$field] ?? null), 422);
        }

        $mixed = array_key_exists('contents', $data);
        $line = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];
        $quantity = ['required', 'integer:strict', 'min:1', 'max:1000000'];
        $fields = $mixed ? 'contents' : 'lineId,quantityUnits';
        if ($mixed) {
            abort_unless(config('mobile.packing_parcel_mixed') === true, 404);
            $rules = [
                'body.contents' => ['required', 'array', 'list', 'min:2', 'max:25'],
                'body.contents.*' => ['required', 'array:lineId,quantityUnits'],
                'body.contents.*.lineId' => [...$line, 'distinct:strict'],
                'body.contents.*.quantityUnits' => $quantity,
            ];
        } else {
            $rules = ['body.lineId' => $line, 'body.quantityUnits' => $quantity];
        }

        $validated = Validator::make(['body' => $data], $rules + [
            'body' => ['required', 'array:'.$fields.',packaging,weightGrams,lengthMm,widthMm,heightMm'],
            'body.packaging' => ['required', Rule::in(array_keys(PackingStation::PACKAGING))],
            'body.weightGrams' => ['required', 'integer', 'min:1', 'max:10000000'],
            'body.lengthMm' => ['required', 'integer', 'min:1', 'max:12000'],
            'body.widthMm' => ['required', 'integer', 'min:1', 'max:12000'],
            'body.heightMm' => ['required', 'integer', 'min:1', 'max:12000'],
        ])->validate()['body'];

        if (! $mixed) {
            $validated['contents'] = [[
                'lineId' => $validated['lineId'],
                'quantityUnits' => $validated['quantityUnits'],
            ]];
        }

        return $validated;
    }

    private function key(?string $value, int $status): string
    {
        if ($value === null || preg_match(self::UUID, $value) !== 1) {
            throw new MobileProblem($status, $status === 404 ? 'not_found' : 'invalid_idempotency_key');
        }

        return $value;
    }
}
