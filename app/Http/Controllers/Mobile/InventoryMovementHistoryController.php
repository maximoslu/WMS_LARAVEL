<?php

namespace App\Http\Controllers\Mobile;

use App\Models\InventoryMovement;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileInventoryMovementHistory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InventoryMovementHistoryController
{
    public function __construct(private readonly MobileAccess $mobile, private readonly MobileInventoryMovementHistory $history) {}

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.inventory_movement_history') === true, 404);
        $actor = $request->user();
        abort_unless($this->mobile->canReadExecutive($actor), 403);
        $input = $request->validate([
            'clientId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'warehouseId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'from' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'type' => ['sometimes', 'required', 'string', Rule::in(InventoryMovement::types())],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $to = isset($input['to']) ? CarbonImmutable::parse($input['to'], 'UTC') : CarbonImmutable::today('UTC');
        $from = isset($input['from']) ? CarbonImmutable::parse($input['from'], 'UTC') : $to->subDays(30);
        if ($from > $to || $from->addDays(90) < $to) {
            throw ValidationException::withMessages(['from' => 'Indica un intervalo de hasta 90 días entre las dos fechas.']);
        }

        return response()->json($this->history->page($actor, (int) $input['clientId'], (int) $input['warehouseId'], $from, $to,
            $input['type'] ?? null, (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 20)));
    }
}
