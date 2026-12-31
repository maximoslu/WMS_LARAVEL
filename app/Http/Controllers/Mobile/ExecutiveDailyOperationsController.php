<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Client;
use App\Models\DailyOperationDay;
use App\Models\DailyOperationLine;
use App\Models\User;
use App\Services\DailyOperations\DailyOperationTotalsService;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ExecutiveDailyOperationsController
{
    private const ID = '/\A[1-9][0-9]{0,17}\z/';

    public function __invoke(Request $request, MobileSessionService $sessions, MobileAccess $mobile, DailyOperationTotalsService $totals): JsonResponse
    {
        return response()->json($sessions->withLockedActor($request, function (User $actor) use ($request, $mobile, $totals): array {
            abort_unless($mobile->dailyOperationsEnabled(), 404);
            abort_unless($mobile->globalExecutive($actor), 403);
            $input = Validator::make(['query' => $request->query()], [
                'query' => ['required', 'array:clientId,date,page,limit'],
                'query.clientId' => ['required', 'string', 'regex:'.self::ID],
                'query.date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
                'query.page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
                'query.limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            ])->validate()['query'];
            $clientId = $input['clientId'];
            abort_unless(Client::query()->whereKey($clientId)->where('active', true)->sharedLock()->first(['id']) !== null, 404);

            $date = $input['date'] ?? CarbonImmutable::today('Europe/Madrid')->toDateString();
            $page = (int) ($input['page'] ?? 1);
            $limit = (int) ($input['limit'] ?? 30);
            $day = DailyOperationDay::query()->where('client_id', $clientId)->whereDate('operation_date', $date)
                ->with(['lines' => fn ($lines) => $lines->select(['day_id', 'section', 'pallets'])->whereIn('section', DailyOperationLine::sections())])
                ->first(['id', 'opening_pallets', 'stored_pallets_today', 'moved_pallets_today', 'expected_pallets_tomorrow']);
            $rows = $day?->lines ?? collect();

            return [
                'clientId' => $clientId,
                'date' => $date,
                'day' => $day === null ? null : [
                    'openingPallets' => $day->opening_pallets,
                    'storedPalletsToday' => $day->stored_pallets_today,
                    'movedPalletsToday' => $day->moved_pallets_today,
                    'expectedPalletsTomorrow' => $day->expected_pallets_tomorrow,
                    'sectionTotals' => $totals->sectionBreakdown($day),
                ],
                'items' => $rows->forPage($page, $limit)->map(fn (DailyOperationLine $line): array => [
                    'section' => $line->section,
                    'quantity' => $line->pallets,
                ])->values()->all(),
                'page' => $page,
                'nextPage' => $rows->count() > $page * $limit && $page < 1000 ? $page + 1 : null,
            ];
        }));
    }
}
