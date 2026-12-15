<?php

namespace App\Http\Controllers;

use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\OperationalTasks\TaskOrigin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperationalTaskController extends Controller
{
    public function __construct(private readonly TaskAccess $access, private readonly TaskCommands $commands) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->access->actor($request->user());
        $filters = $request->validate([
            'available' => ['sometimes', 'boolean'],
            'client_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in([OperationalTask::PENDING, OperationalTask::IN_PROGRESS, OperationalTask::PAUSED, OperationalTask::INCIDENT, OperationalTask::CLOSED])],
        ]);
        $available = $request->boolean('available');
        unset($filters['available']);
        $tasks = $this->access->visible($actor, $available)->where(array_filter($filters, fn ($value) => $value !== null))
            ->orderBy('priority')->orderBy('created_at')->orderBy('id')->paginate(30)->withQueryString();

        return response()->json($tasks)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $task): JsonResponse
    {
        $actor = $this->access->actor($request->user());
        $record = $this->access->visible($actor)->with('steps')->findOrFail($task);

        return response()->json([
            'task' => $record,
            'assignment' => $this->commands->assignment($record, $actor, $this->sessionHash($request)),
            'next_step_id' => $record->nextStep()?->id,
            'events' => $record->events()->orderBy('id')->paginate(30),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'client_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'kind' => ['required', 'alpha_dash:ascii', 'max:40'],
            'source_type' => ['required', Rule::in(array_keys(TaskOrigin::SOURCES))],
            'source_id' => ['required', 'integer', 'min:1'],
            'occurrence' => ['required', 'alpha_dash:ascii', 'max:80'],
            'priority' => ['required', Rule::in(array_keys(OperationalTask::PRIORITIES))],
            'steps' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'steps.*' => ['required', 'array:kind,instruction,required,source_ref'],
            'steps.*.kind' => ['required', Rule::in(OperationalTaskStep::KINDS)],
            'steps.*.instruction' => ['required', 'string', 'max:255'],
            'steps.*.required' => ['required', 'boolean'],
            'steps.*.source_ref' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json($this->commands->create($request->user(), $data), 201);
    }

    public function acquire(Request $request, int $task): JsonResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
        ]);

        return response()->json($this->commands->acquire($request->user(), $task, $data, $this->sessionHash($request)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function renew(Request $request, int $task): JsonResponse
    {
        $data = $request->validate(['assignment_id' => ['required', 'uuid']]);

        return response()->json(['assignment' => $this->commands->renew($request->user(), $task, $data['assignment_id'], $this->sessionHash($request))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function execute(Request $request, int $task): JsonResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'action' => ['required', Rule::in(TaskCommands::ACTIONS)],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:action,pause,incident,resolve,release,reassign,reconcile_step'],
            'assignee_id' => ['nullable', 'integer', 'min:1', 'required_if:action,assign,reassign'],
            'step_id' => ['nullable', 'integer', 'min:1', 'required_if:action,start_step,confirm_step,reconcile_step'],
            'evidence_id' => ['nullable', 'integer', 'min:1'],
            'assignment_id' => ['nullable', 'uuid'],
            'resolution' => ['required_if:action,reconcile_step', Rule::in(['confirmed', 'not_executed'])],
        ]);

        return response()->json($this->commands->execute($request->user(), $task, $data, $this->sessionHash($request)))
            ->header('Cache-Control', 'private, no-store');
    }

    private function sessionHash(Request $request): string
    {
        return hash('sha256', $request->session()->getId());
    }

    public function scope(Request $request, int $user): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'enabled' => ['required', 'boolean'],
        ]);

        return response()->json($this->access->setScope($request->user(), $user, (int) $data['client_id'],
            (int) $data['warehouse_id'], (bool) $data['enabled']));
    }
}
