<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileReceiptQuarantineRelease;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ReceiptQuarantineReleaseController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobileReceiptQuarantineRelease $quarantine,
    ) {}

    public function context(Request $request, int $case): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        $actor = $request->user();

        return response()->json($this->quarantine->context($actor, $this->mobile->visibleReceipts($actor), $client, $warehouse, $case));
    }

    public function release(Request $request, int $case): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 16384, 413);
        abort_unless($request->isJson(), 422);
        $body = $request->json()->all();
        if (is_string($body['reason'] ?? null)) {
            $body['reason'] = trim($body['reason']);
        }
        $input = Validator::make(['body' => $body], [
            'body' => ['required', 'array:precondition,reason'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.reason' => ['required', 'string', 'max:1000'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($client, $warehouse, $case, $key, $input): array {
            abort_unless($this->mobile->canReleaseReceiptQuarantine($actor), 403);

            return $this->quarantine->release(
                $actor, $this->mobile->visibleReceipts($actor), $client, $warehouse, $case, $key, $input['precondition'], $input['reason'],
            );
        }));
    }

    public function operation(Request $request, int $case, string $key): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($client, $warehouse, $case, $key): array {
            abort_unless($this->mobile->canReleaseReceiptQuarantine($actor), 403);

            return $this->quarantine->operation($actor, $this->mobile->visibleReceipts($actor), $client, $warehouse, $case, $key);
        }));
    }

    private function pair(Request $request): array
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.receipt_quarantine_read') === true
            && config('mobile.receipt_quarantine_release') === true, 404);
        abort_unless($this->mobile->canReleaseReceiptQuarantine($request->user()), 403);
        $input = Validator::make($request->query(), [
            'clientId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'warehouseId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
        ])->validate();

        return [(int) $input['clientId'], (int) $input['warehouseId']];
    }
}
