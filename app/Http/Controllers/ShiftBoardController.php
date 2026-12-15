<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\ShiftBoard\ShiftBoard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class ShiftBoardController extends Controller
{
    public function __invoke(Request $request, TaskAccess $access, ShiftBoard $board): Response
    {
        abort_unless($request->user(), 401);

        $actor = $access->actor($request->user());
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);

        $filters = $request->validate([
            'client_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'assignee_id' => ['nullable', 'integer', 'min:1'],
            'state' => ['nullable', Rule::in(array_keys(ShiftBoard::STATES))],
            'priority' => ['nullable', Rule::in(array_keys(ShiftBoard::PRIORITIES))],
            'assignment' => ['nullable', Rule::in(array_keys(ShiftBoard::ASSIGNMENTS))],
        ]);

        return response()->view('shift-board.index', [
            ...$board->read($actor, array_filter($filters, fn ($value) => $value !== null && $value !== '')),
            'demo' => $request->attributes->getBoolean('shift_board_demo'),
        ])->header('Cache-Control', 'private, no-store');
    }
}
