<?php

namespace App\Http\Controllers\Mobile;

use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePickingPlanning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PickingPlanningController
{
    public function __construct(private readonly MobileAccess $mobile, private readonly MobilePickingPlanning $planning) {}

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($this->planning->enabled(), 404);
        $actor = $request->user();
        abort_unless($this->mobile->hasOperationalScope($actor), 403);
        $data = $request->validate([
            'clientId' => ['required', 'integer', 'min:1'],
            'warehouseId' => ['required', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json($this->planning->page(
            $actor, (int) $data['clientId'], (int) $data['warehouseId'],
            (int) ($data['page'] ?? 1), (int) ($data['limit'] ?? 20),
        ));
    }
}
