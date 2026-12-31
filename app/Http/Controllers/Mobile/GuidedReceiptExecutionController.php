<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileGuidedReceiptExecution;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class GuidedReceiptExecutionController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobileGuidedReceiptExecution $execution,
    ) {}

    public function show(Request $request, int $task, bool $pallets = false): JsonResponse
    {
        $actor = $this->actor($request, $pallets);

        return response()->json($this->execution->show($actor, $task, $this->sessions->assignmentHash($request), $pallets));
    }

    public function execute(Request $request, int $task, bool $pallets = false): JsonResponse
    {
        $this->actor($request, $pallets);
        $key = $this->key($request->header('Idempotency-Key'), 422);
        abort_if(strlen($request->getContent()) > 4096, 413);
        abort_unless($request->isJson(), 422);
        $rules = [
            'action' => ['required', Rule::in(['start', 'issue', 'confirm', 'close'])],
            'assignmentId' => ['required', 'string', 'regex:'.self::UUID],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
        ];
        if ($request->json('action') === 'confirm') {
            $rules += [
                'precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
                'quantityUnits' => ['required', 'integer', 'min:1', 'max:4294967294'],
                'article' => ['required', 'string', 'max:120'],
                'location' => ['required', 'string', 'max:120'],
                'lot' => [$pallets ? 'required' : 'nullable', 'string', 'max:120'],
            ];
            if ($pallets) {
                $rules += [
                    'fullPallets' => ['required', 'integer', 'min:1', 'max:4294967294'],
                    'peakUnits' => ['required', 'integer', 'min:1', 'max:4294967294'],
                ];
            }
        }
        $body = $request->json()->all();
        foreach (['version', 'quantityUnits', 'fullPallets', 'peakUnits'] as $name) {
            abort_if(array_key_exists($name, $body) && ! is_int($body[$name]), 422);
        }
        $validation = ['body' => ['required', 'array:'.implode(',', array_keys($rules))]];
        foreach ($rules as $name => $rule) {
            $validation['body.'.$name] = $rule;
        }
        $data = Validator::make(['body' => $body], $validation)->validate()['body'];
        $receipt = $this->sessions->withLockedAssignmentContext($request, function (User $actor, string $family) use ($task, $key, $data, $pallets): array {
            $this->authorize($actor);

            return $this->execution->execute($actor, $task, $family, $data, $key, $pallets);
        });

        return response()->json($receipt);
    }

    public function operation(Request $request, int $task, string $key, bool $pallets = false): JsonResponse
    {
        $actor = $this->actor($request, $pallets);

        return response()->json($this->execution->operation($actor, $task, $this->key($key, 404), $pallets));
    }

    private function actor(Request $request, bool $pallets): User
    {
        abort_unless($this->execution->enabled($pallets), 404);
        $actor = $request->user();
        $this->authorize($actor);

        return $actor;
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->hasRole(Role::ALMACEN) && $this->mobile->hasOperationalScope($actor), 403);
    }

    private function key(?string $value, int $status): string
    {
        if ($value === null || preg_match(self::UUID, $value) !== 1) {
            throw new MobileProblem($status, $status === 404 ? 'not_found' : 'invalid_idempotency_key');
        }

        return $value;
    }
}
