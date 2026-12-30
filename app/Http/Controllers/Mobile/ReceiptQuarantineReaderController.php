<?php

namespace App\Http\Controllers\Mobile;

use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileReceiptQuarantineReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReceiptQuarantineReaderController
{
    public function __invoke(Request $request, MobileAccess $mobile, MobileReceiptQuarantineReader $reader): JsonResponse
    {
        abort_unless($reader->enabled(), 404);
        $actor = $request->user();
        abort_unless($mobile->hasOperationalScope($actor), 403);
        $data = $request->validate([
            'clientId' => ['required', 'integer', 'min:1'],
            'warehouseId' => ['required', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json($reader->page(
            $actor, $mobile->visibleReceipts($actor), (int) $data['clientId'], (int) $data['warehouseId'],
            (int) ($data['page'] ?? 1), (int) ($data['limit'] ?? 20),
        ));
    }
}
