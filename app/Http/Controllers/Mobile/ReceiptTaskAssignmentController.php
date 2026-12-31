<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileReceiptTaskAssignment;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ReceiptTaskAssignmentController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobileReceiptTaskAssignment $assignment,
    ) {}

    public function context(Request $request, int $task): JsonResponse
    {
        $actor = $this->authorize($request->user());
        $input = Validator::make($request->query(), ['page' => ['sometimes', 'integer', 'min:1', 'max:1000']])->validate();

        return response()->json($this->assignment->context($actor, $task, (int) ($input['page'] ?? 1)));
    }

    public function store(Request $request, int $task): JsonResponse
    {
        $this->authorize($request->user());
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 1024, 413);
        abort_unless($request->isJson(), 422);
        $input = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:version,operatorId'],
            'body.version' => ['required', 'integer:strict', 'min:1', 'max:4294967294'],
            'body.operatorId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($task, $key, $input): array {
            $this->authorize($actor);

            return $this->assignment->assign($actor, $task, $key, $input['version'], (int) $input['operatorId']);
        }));
    }

    public function operation(Request $request, int $task, string $key): JsonResponse
    {
        $this->authorize($request->user());
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($task, $key): array {
            $this->authorize($actor);

            return $this->assignment->operation($actor, $task, $key);
        }));
    }

    public function reassignmentContext(Request $request, int $task): JsonResponse
    {
        $actor = $this->authorizeReassignment($request->user());
        $input = Validator::make($request->query(), ['page' => ['sometimes', 'integer', 'min:1', 'max:1000']])->validate();

        return response()->json($this->assignment->reassignmentContext($actor, $task, (int) ($input['page'] ?? 1)));
    }

    public function reassign(Request $request, int $task): JsonResponse
    {
        $this->authorizeReassignment($request->user());
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 422);
        $input = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:version,operatorId,reason'],
            'body.version' => ['required', 'integer:strict', 'min:1', 'max:4294967294'],
            'body.operatorId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($task, $key, $input): array {
            $this->authorizeReassignment($actor);

            return $this->assignment->reassign($actor, $task, $key, $input['version'], (int) $input['operatorId'], trim($input['reason']));
        }));
    }

    public function reassignmentOperation(Request $request, int $task, string $key): JsonResponse
    {
        $this->authorizeReassignment($request->user());
        abort_unless(preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($task, $key): array {
            $this->authorizeReassignment($actor);

            return $this->assignment->reassignmentOperation($actor, $task, $key);
        }));
    }

    private function authorizeReassignment(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.task_supervisor_reassignment') === true, 404);
        abort_unless($this->mobile->canReassignReceiptTasks($actor), 403);

        return $actor;
    }

    private function authorize(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.task_supervisor_assignment') === true, 404);
        abort_unless($this->mobile->canAssignReceiptTasks($actor), 403);

        return $actor;
    }
}
