<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePickingExecution;
use App\Services\Mobile\MobilePickingPlanning;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PickingExecutionController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePickingPlanning $planning,
        private readonly MobilePickingExecution $execution,
    ) {}

    public function show(Request $request, string $run, bool $multi = false): JsonResponse
    {
        $actor = $this->actor($request, multi: $multi);

        return response()->json($this->execution->show($actor, $run, $this->sessions->assignmentHash($request), $multi));
    }

    public function acquire(Request $request, string $run, bool $multi = false): JsonResponse
    {
        $this->actor($request, multi: $multi);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        $input = $this->input($request, ['version' => $this->versionRule()]);
        $receipt = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $family) use ($run, $input, $key, $multi): array {
            $this->authorize($actor);

            return $this->execution->acquire($actor, $run, $family, $input['version'], $key, $multi);
        });

        return response()->json($receipt);
    }

    public function renew(Request $request, string $run, bool $multi = false): JsonResponse
    {
        $this->actor($request, multi: $multi);
        $input = $this->input($request, ['assignmentId' => ['required', 'string', 'regex:'.self::UUID]]);
        $assignment = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $family) use ($run, $input, $multi): array {
            $this->authorize($actor);

            return $this->execution->renew($actor, $run, $family, $input['assignmentId'], $multi);
        });

        return response()->json($assignment);
    }

    public function execute(Request $request, string $run, bool $multi = false): JsonResponse
    {
        $this->actor($request, multi: $multi);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        abort_if(strlen($request->getContent()) > 4096, 413);
        $rules = [
            'version' => $this->versionRule(),
            'assignmentId' => ['required', 'string', 'regex:'.self::UUID],
            'action' => ['required', Rule::in(['start', 'issue', 'confirm', 'close'])],
        ];
        $action = $request->json('action');
        if ($multi && in_array($action, ['issue', 'confirm'], true)) {
            $rules['stepId'] = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];
        }
        if ($action === 'confirm') {
            $rules += [
                'quantityUnits' => ['required', 'integer', 'min:1', 'max:2147483647'],
                'article' => ['required', 'string', 'max:191'],
                'location' => ['required', 'string', 'max:120'],
                'lot' => ['nullable', 'string', 'max:191'],
            ];
        }
        $input = $this->input($request, $rules);
        $receipt = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $family) use ($run, $key, $input, $multi): array {
            $this->authorize($actor);

            return $this->execution->execute($actor, $run, $family, $input, $key, $multi);
        });

        return response()->json($receipt);
    }

    public function recordShortage(Request $request, string $run): JsonResponse
    {
        $this->actor($request, shortage: true);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        $input = $this->input($request, [
            'version' => $this->versionRule(),
            'assignmentId' => ['required', 'string', 'regex:'.self::UUID],
            'quantityUnits' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'article' => ['required', 'string', 'max:191'],
            'location' => ['required', 'string', 'max:120'],
            'lot' => ['nullable', 'string', 'max:191'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $receipt = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $family) use ($run, $key, $input): array {
            $this->authorize($actor);

            return $this->execution->recordShortage($actor, $run, $family, $input, $key);
        });

        return response()->json($receipt);
    }

    public function shortageOperation(Request $request, string $run, string $key): JsonResponse
    {
        $actor = $this->actor($request, shortage: true);

        return response()->json($this->execution->shortageOperation($actor, $run, $this->key($key, 404)));
    }

    public function releaseContext(Request $request, string $run): JsonResponse
    {
        abort_unless($this->planning->releaseEnabled(), 404);
        abort_unless($request->query() === [], 422);

        return response()->json($this->sessions->withLockedAssignmentContext($request, function (User $actor, string $family) use ($run): array {
            $this->authorize($actor);

            return $this->execution->releaseContext($actor, $run, $family);
        }));
    }

    public function release(Request $request, string $run): JsonResponse
    {
        abort_unless($this->planning->releaseEnabled(), 404);
        $this->authorize($request->user());
        abort_unless($request->query() === [], 422);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        $input = $this->input($request, [
            'version' => $this->versionRule(), 'assignmentId' => ['required', 'string', 'regex:'.self::UUID],
            'reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ]);
        $input['reason'] = trim($input['reason']);

        return response()->json($this->sessions->withLockedAssignmentContext($request, function (User $actor, string $family) use ($run, $input, $key): array {
            $this->authorize($actor);

            return $this->execution->release($actor, $run, $family, $input, $key);
        }));
    }

    public function releaseOperation(Request $request, string $run, string $key): JsonResponse
    {
        abort_unless($this->planning->releaseEnabled(), 404);
        abort_unless($request->query() === [], 422);
        $key = $this->key($key, 404);

        return response()->json($this->sessions->withLockedActor($request, function (User $actor) use ($run, $key): array {
            $this->authorize($actor);

            return $this->execution->releaseOperation($actor, $run, $key);
        }));
    }

    public function operation(Request $request, string $run, string $key, bool $multi = false): JsonResponse
    {
        $actor = $this->actor($request, multi: $multi);

        return response()->json($this->execution->operation($actor, $run, $this->key($key, 404), $multi));
    }

    private function actor(Request $request, bool $shortage = false, bool $multi = false): User
    {
        abort_unless($multi ? $this->planning->multiExecutionEnabled()
            : (config('mobile.picking_confirm') === true && $this->planning->detailEnabled()
                && (! $shortage || config('mobile.picking_shortage') === true)), 404);
        $actor = $request->user();
        $this->authorize($actor);

        return $actor;
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->hasRole(Role::ALMACEN) && $this->mobile->hasOperationalScope($actor), 403);
    }

    private function input(Request $request, array $rules): array
    {
        abort_if(strlen($request->getContent()) > 4096, 413);
        abort_unless($request->isJson(), 422);
        $body = $request->json()->all();
        foreach (['version', 'quantityUnits'] as $name) {
            abort_if(array_key_exists($name, $body) && ! is_int($body[$name]), 422);
        }

        $validation = ['body' => ['required', 'array:'.implode(',', array_keys($rules))]];
        foreach ($rules as $name => $rule) {
            $validation['body.'.$name] = $rule;
        }

        return Validator::make(['body' => $body], $validation)->validate()['body'];
    }

    private function versionRule(): array
    {
        return ['required', 'integer', 'min:1', 'max:4294967294'];
    }

    private function key(?string $value, int $status): string
    {
        if ($value === null || preg_match(self::UUID, $value) !== 1) {
            throw new MobileProblem($status, $status === 404 ? 'not_found' : 'invalid_idempotency_key');
        }

        return $value;
    }
}
