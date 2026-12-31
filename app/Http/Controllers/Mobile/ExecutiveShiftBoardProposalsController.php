<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\ShiftBoard\ShiftBoardProposals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ExecutiveShiftBoardProposalsController
{
    private const ID = '/\A[1-9][0-9]{0,17}\z/';

    public function __invoke(Request $request, MobileSessionService $sessions, MobileAccess $mobile, TaskAccess $tasks, ShiftBoardProposals $proposals): JsonResponse
    {
        return response()->json($sessions->withLockedActor($request, function (User $actor) use ($request, $mobile, $tasks, $proposals): array {
            abort_unless($mobile->shiftBoardProposalsEnabled(), 404);
            abort_unless($mobile->canReadShiftBoardProposals($actor), 403);
            $input = Validator::make(['query' => $request->query()], [
                'query' => ['required', 'array:clientId,warehouseId,type,page,limit'],
                'query.clientId' => ['required', 'string', 'regex:'.self::ID],
                'query.warehouseId' => ['required', 'string', 'regex:'.self::ID],
                'query.type' => ['sometimes', 'required', Rule::in(array_keys(ShiftBoardProposals::TYPES))],
                'query.page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
                'query.limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            ])->validate()['query'];
            $clientId = (int) $input['clientId'];
            $warehouseId = (int) $input['warehouseId'];
            abort_unless($mobile->allowsShiftBoardPair($actor, $clientId, $warehouseId)
                && $tasks->compatibleWarehouse($clientId, $warehouseId, lock: true), 404);

            return $proposals->readPair($actor, $clientId, $warehouseId, $input['type'] ?? null, (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 30));
        }));
    }
}
