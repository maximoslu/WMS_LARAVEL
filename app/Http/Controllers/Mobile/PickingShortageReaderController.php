<?php

namespace App\Http\Controllers\Mobile;

use App\Services\Mobile\MobilePickingShortageReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PickingShortageReaderController
{
    public function __invoke(Request $request, string $reference, MobilePickingShortageReader $reader): JsonResponse
    {
        abort_unless($reader->enabled(), 404);
        abort_unless($reader->allowsRole($request->user()), 403);
        $data = $request->validate([
            'clientId' => ['required', 'integer', 'min:1'],
            'warehouseId' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json($reader->show($request->user(), $reference, (int) $data['clientId'], (int) $data['warehouseId']));
    }
}
