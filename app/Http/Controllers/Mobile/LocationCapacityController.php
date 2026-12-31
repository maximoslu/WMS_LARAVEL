<?php

namespace App\Http\Controllers\Mobile;

use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileLocationCapacity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LocationCapacityController
{
    public function __invoke(Request $request, MobileAccess $mobile, MobileLocationCapacity $capacity): JsonResponse
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.location_capacity') === true, 404);
        $actor = $request->user();
        abort_unless($actor->client_id === null && $mobile->canReadExecutive($actor), 403);
        $input = $request->validate([
            'clientId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'warehouseId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'query' => ['sometimes', 'required', 'string', 'max:80'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json($capacity->page($actor, (int) $input['clientId'], (int) $input['warehouseId'], $input['query'] ?? null,
            (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 20)));
    }
}
