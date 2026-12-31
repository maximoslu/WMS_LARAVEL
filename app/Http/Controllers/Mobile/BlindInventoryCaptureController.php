<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileBlindInventoryCapture;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;
use stdClass;

final class BlindInventoryCaptureController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobileBlindInventoryCapture $capture,
    ) {}

    public function context(Request $request, string $count, string $line): JsonResponse
    {
        $actor = $this->actor($request);

        return response()->json($this->capture->context($actor, $count, $line));
    }

    public function store(Request $request, string $count, string $line): JsonResponse
    {
        $this->actor($request);
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match(self::UUID, $key) === 1, 422);
        $input = $this->input($request);
        $correlation = MobileApiResponse::correlation($request);
        $result = $this->sessions->withLockedActor($request, function (User $actor) use ($count, $line, $input, $key, $correlation): array {
            abort_unless($this->mobile->canCaptureBlindCounts($actor), 403);

            return $this->capture->capture($actor, $count, $line, $input, $key, $correlation);
        });

        return response()->json($result);
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);

        return response()->json($this->capture->operation($actor, $key));
    }

    private function actor(Request $request): User
    {
        abort_unless(config('mobile.blind_capture') === true, 404);
        $actor = $request->user();
        abort_unless($this->mobile->canCaptureBlindCounts($actor), 403);

        return $actor;
    }

    private function input(Request $request): array
    {
        abort_if(strlen($request->getContent()) > 700000, 413);
        abort_unless($request->isJson(), 422);

        try {
            $body = json_decode($request->getContent(), false, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MobileProblem(422, 'validation_failed');
        }
        $rules = [
            'version' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'round' => ['required', 'integer', 'in:1,2'],
            'location' => ['required', 'string', 'max:100'],
            'item' => ['required', 'string', 'max:191'],
            'label' => ['nullable', 'string', 'max:191'],
            'lot' => ['nullable', 'string', 'max:191'],
            'physical' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'serials' => ['nullable', 'string', 'max:605000'],
        ];
        abort_unless($body instanceof stdClass && array_diff_key(get_object_vars($body), $rules) === []
            && is_int($body->version ?? null) && is_int($body->round ?? null) && is_int($body->physical ?? null), 422);
        $data = $request->validate($rules);
        $normalized = [];
        foreach (array_keys($rules) as $field) {
            $normalized[$field] = $data[$field] ?? null;
        }

        return $normalized;
    }
}
