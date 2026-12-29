<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\ShiftBoard\ShiftBoard;
use App\Services\ShiftBoard\ShiftBoardAssignments;
use App\Services\ShiftBoard\ShiftBoardProposals;
use App\Services\Stock\PutawayPilot;
use App\Support\WmsNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ShiftBoardController extends Controller
{
    public function __construct(private readonly TaskAccess $access) {}

    public function __invoke(Request $request, ShiftBoard $board, PutawayPilot $putawayPilot): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate($this->filterRules());

        return response()->view('shift-board.index', [
            ...$board->read($actor, array_filter($filters, fn ($value) => $value !== null && $value !== '')),
            'putawayPilot' => $putawayPilot->enabled() && ! $request->attributes->getBoolean('shift_board_demo'),
            'demo' => $request->attributes->getBoolean('shift_board_demo'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function proposals(Request $request, ShiftBoardProposals $proposals): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'client_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', Rule::in(array_keys(ShiftBoardProposals::TYPES))],
        ]);

        return response()->view('shift-board.proposals', [
            ...$proposals->read($actor, array_filter($filters, fn ($value) => $value !== null && $value !== '')),
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function assignment(Request $request, int $task, ShiftBoardAssignments $assignments): Response
    {
        $return = $this->boardContext($request);

        return response()->view('shift-board.assignment', [
            ...$assignments->context($this->actor($request), $task),
            'demo' => $request->attributes->getBoolean('shift_board_demo'),
            'returnUrl' => $this->boardUrl($return),
            'assignmentContext' => $return === [] ? [] : ['board' => $return],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function assign(Request $request, int $task, ShiftBoardAssignments $assignments): JsonResponse|RedirectResponse
    {
        $actor = $this->actor($request);
        $command = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'action' => ['required', Rule::in(['assign', 'reassign'])],
            'version' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'assignee_id' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:action,reassign'],
        ]);

        $return = $this->boardContext($request);
        try {
            $receipt = $assignments->execute($actor, $task, $command);
        } catch (HttpException $exception) {
            if ($request->expectsJson() || $exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return redirect()->route('shift-board.assignment', ['task' => $task] + ($return === [] ? [] : ['board' => $return]))
                ->withErrors(['assignment' => $exception->getMessage()])->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json($receipt)->header('Cache-Control', 'private, no-store');
        }

        return redirect()->to($this->boardUrl($return))
            ->with('shift_board_status', 'Responsable actualizado en la tarea #'.$receipt['task_id'].'.');
    }

    private function filterRules(): array
    {
        return [
            'client_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'assignee_id' => ['nullable', 'integer', 'min:1'],
            'state' => ['nullable', Rule::in(array_keys(ShiftBoard::STATES))],
            'priority' => ['nullable', Rule::in(array_keys(ShiftBoard::PRIORITIES))],
            'assignment' => ['nullable', Rule::in(array_keys(ShiftBoard::ASSIGNMENTS))],
            'queue' => ['nullable', Rule::in(array_keys(ShiftBoard::QUEUES))],
        ];
    }

    private function boardContext(Request $request): array
    {
        $return = $request->query('board');
        if (! is_array($return)) {
            return [];
        }

        $validator = Validator::make($return, $this->filterRules() + [
            'page' => ['integer', 'min:1'],
            'workload_page' => ['integer', 'min:1'],
        ]);

        return $validator->fails() ? [] : array_filter($validator->validated());
    }

    private function boardUrl(array $return): string
    {
        return route('shift-board.index', $return).($return === [] ? '' : '#tareas');
    }

    private function actor(Request $request): User
    {
        abort_unless($request->user(), 401);

        $actor = $this->access->actor($request->user());
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);

        return $actor;
    }
}
