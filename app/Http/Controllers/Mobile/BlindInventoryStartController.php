<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileBlindInventoryStart;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use JsonException;
use stdClass;

final class BlindInventoryStartController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const ID_RULE = 'regex:/\A[1-9][0-9]{0,17}\z/';

    public function __construct(
        private readonly MobileBlindInventoryStart $inventory,
        private readonly MobileSessionService $sessions,
    ) {}

    public function options(Request $request): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        $input = Validator::make($request->query(), [
            'zonePage' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'operatorPage' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ])->validate();
        $result = $this->inventory->options(
            $request->user(), $client, $warehouse, (int) ($input['zonePage'] ?? 1), (int) ($input['operatorPage'] ?? 1), (int) ($input['limit'] ?? 20),
        );

        return response()->json($result);
    }

    public function store(Request $request): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match(self::UUID, $key) === 1, 422);
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 8192, 413);
        try {
            $body = json_decode($request->getContent(), false, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MobileProblem(422, 'validation_failed');
        }
        $rules = [
            'zone' => ['required', 'string', 'max:255'],
            'counterId' => ['required', 'string', self::ID_RULE, 'different:recounterId'],
            'recounterId' => ['required', 'string', self::ID_RULE],
        ];
        abort_unless($body instanceof stdClass && array_diff_key(get_object_vars($body), $rules) === [], 422);
        $input = Validator::make(get_object_vars($body), $rules)->validate();
        $result = $this->sessions->withLockedActor($request, fn (User $actor): array => $this->inventory->start($actor, $client, $warehouse, $input, $key));

        return response()->json($result, 201);
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);
        $result = $this->sessions->withLockedActor($request, fn (User $actor): array => $this->inventory->operation($actor, $client, $warehouse, $key));

        return response()->json($result);
    }

    private function pair(Request $request): array
    {
        abort_unless($this->inventory->enabled(), 404);
        abort_unless($this->inventory->allowsRole($request->user()), 403);
        $input = Validator::make($request->query(), [
            'clientId' => ['required', 'string', self::ID_RULE],
            'warehouseId' => ['required', 'string', self::ID_RULE],
        ])->validate();

        return [(int) $input['clientId'], (int) $input['warehouseId']];
    }
}
