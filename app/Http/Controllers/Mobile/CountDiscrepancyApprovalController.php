<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileCountDiscrepancyApproval;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use JsonException;
use stdClass;

final class CountDiscrepancyApprovalController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileCountDiscrepancyApproval $approval,
        private readonly MobileSessionService $sessions,
    ) {}

    public function pending(Request $request): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json($this->approval->pending($request->user(), $client, $warehouse, (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 20)));
    }

    public function context(Request $request, string $count, string $line): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);

        $result = $this->sessions->withLockedActor($request, fn (User $actor): array => $this->approval->context($actor, $client, $warehouse, $count, $line));

        return response()->json($result);
    }

    public function approve(Request $request, string $count, string $line): JsonResponse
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
        abort_unless($body instanceof stdClass && array_diff_key(get_object_vars($body), array_flip(['version', 'precondition', 'reason'])) === [], 422);
        $input = Validator::make($request->json()->all(), [
            'version' => ['required', 'integer:strict', 'in:1'],
            'precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'reason' => ['required', 'string', 'max:2000'],
        ])->validate();
        $input['reason'] = trim($input['reason']);
        abort_if($input['reason'] === '', 422);
        $result = $this->sessions->withLockedActor($request, fn (User $actor): array => $this->approval->approve($actor, $client, $warehouse, $count, $line, $input, $key));

        return response()->json($result);
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        [$client, $warehouse] = $this->pair($request);
        abort_unless(preg_match(self::UUID, $key) === 1, 404);
        $result = $this->sessions->withLockedActor($request, fn (User $actor): array => $this->approval->operation($actor, $client, $warehouse, $key));

        return response()->json($result);
    }

    private function pair(Request $request): array
    {
        abort_unless($this->approval->enabled(), 404);
        abort_unless($this->approval->allowsRole($request->user()), 403);
        $input = Validator::make($request->query(), [
            'clientId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'warehouseId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
        ])->validate();

        return [(int) $input['clientId'], (int) $input['warehouseId']];
    }
}
