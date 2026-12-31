<?php

namespace App\Http\Controllers\Mobile;

use App\Models\OperationalTask;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileReceiptTaskCreation;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ReceiptTaskCreationController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const ID = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobileReceiptTaskCreation $creation,
    ) {}

    public function options(Request $request): JsonResponse
    {
        $this->authorize($request->user());
        $input = Validator::make($request->query(), [
            'clientId' => self::ID, 'warehouseId' => self::ID,
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:25'],
            'query' => ['sometimes', 'required', 'string', 'min:2', 'max:64'],
        ])->validate();

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->creation->options(
            $this->authorize($actor), (int) $input['clientId'], (int) $input['warehouseId'],
            (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 25), $input['query'] ?? null,
        )));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request->user());
        $key = (string) $request->header('Idempotency-Key');
        if (preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 422);
        $input = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:clientId,warehouseId,receiptId,priority'],
            'body.clientId' => self::ID, 'body.warehouseId' => self::ID,
            'body.receiptId' => ['required', 'string', 'regex:/\Aentrada-[1-9][0-9]{0,18}\z/'],
            'body.priority' => ['required', 'string', Rule::in(array_keys(OperationalTask::PRIORITIES))],
        ])->validate()['body'];
        $receiptId = filter_var(substr($input['receiptId'], strlen('entrada-')), FILTER_VALIDATE_INT);
        abort_unless(is_int($receiptId), 422);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->creation->create(
            $this->authorize($actor), (int) $input['clientId'], (int) $input['warehouseId'], $receiptId, $input['priority'], $key,
        )), 201);
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        $this->authorize($request->user());
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->creation->operation(
            $this->authorize($actor), $key,
        )));
    }

    private function authorize(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.task_supervisor_creation') === true, 404);
        abort_unless($this->mobile->canCreateReceiptTasks($actor), 403);

        return $actor;
    }
}
