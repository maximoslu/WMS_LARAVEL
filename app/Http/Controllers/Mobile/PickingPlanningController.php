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
        $this->authorize($request);
        $data = $request->validate([
            'clientId' => ['required', 'integer', 'min:1'],
            'warehouseId' => ['required', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json($this->planning->page(
            $request->user(), (int) $data['clientId'], (int) $data['warehouseId'],
            (int) ($data['page'] ?? 1), (int) ($data['limit'] ?? 20),
        ));
    }

    public function show(Request $request, string $run): JsonResponse
    {
        abort_unless($this->planning->detailEnabled(), 404);
        $this->authorize($request);
        $data = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json($this->planning->detail(
            $request->user(), $run, (int) ($data['page'] ?? 1), (int) ($data['limit'] ?? 20),
        ));
    }

    private function authorize(Request $request): void
    {
        abort_unless($this->planning->enabled(), 404);
        abort_unless($this->mobile->hasOperationalScope($request->user()), 403);
    }
}
