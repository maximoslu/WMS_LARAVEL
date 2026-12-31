<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\ShiftBoard\ShiftBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ExecutiveShiftBoardController
{
    private const ID = '/\A[1-9][0-9]{0,17}\z/';

    public function __invoke(Request $request, MobileSessionService $sessions, MobileAccess $mobile, TaskAccess $tasks, ShiftBoard $board): JsonResponse
    {
        return response()->json($sessions->withLockedActor($request, function (User $actor) use ($request, $mobile, $tasks, $board): array {
            abort_unless($mobile->shiftBoardEnabled(), 404);
            abort_unless($mobile->canReadShiftBoard($actor), 403);
            $input = Validator::make(['query' => $request->query()], [
                'query' => ['required', 'array:clientId,warehouseId,queue,state,priority,assignment,page'],
                'query.clientId' => ['required', 'string', 'regex:'.self::ID],
                'query.warehouseId' => ['required', 'string', 'regex:'.self::ID],
                'query.queue' => ['sometimes', 'required', Rule::in(ShiftBoard::OPEN_QUEUES)],
                'query.state' => ['sometimes', 'required', Rule::in(array_diff(array_keys(ShiftBoard::STATES), ['closed']))],
                'query.priority' => ['sometimes', 'required', Rule::in(array_keys(ShiftBoard::PRIORITIES))],
                'query.assignment' => ['sometimes', 'required', Rule::in(array_keys(ShiftBoard::ASSIGNMENTS))],
                'query.page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            ])->validate()['query'];
            $clientId = (int) $input['clientId'];
            $warehouseId = (int) $input['warehouseId'];
            abort_unless($mobile->allowsShiftBoardPair($actor, $clientId, $warehouseId)
                && $tasks->compatibleWarehouse($clientId, $warehouseId, lock: true), 404);

            return $board->readPair($actor, $clientId, $warehouseId, $input['queue'] ?? 'open',
                array_intersect_key($input, array_flip(['state', 'priority', 'assignment'])), (int) ($input['page'] ?? 1));
        }));
    }
}
