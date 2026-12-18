<?php

namespace App\Http\Controllers;

use App\Models\IntegrationConnection;
use App\Services\Integrations\BuyerOperationAccess;
use App\Services\Integrations\BuyerOperationContext;
use App\Services\Integrations\BuyerOperations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class IntegrationBuyerController extends Controller
{
    public function issue(Request $request, string $external, BuyerOperationAccess $access): JsonResponse
    {
        $data = $request->validate([
            'buyer_reference' => ['required', 'string', 'regex:/\A[A-Za-z0-9._-]{1,100}\z/'],
            'expires_in_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
            'can_request_return' => ['sometimes', 'boolean'],
        ]);
        $grant = $access->issue(
            $request->attributes->get(IntegrationConnection::class), $external, $data['buyer_reference'],
            (int) ($data['expires_in_hours'] ?? 24), $request->boolean('can_request_return'),
        );

        return response()->json($grant, 201, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function revoke(Request $request, string $external, BuyerOperationAccess $access): Response
    {
        $access->revoke($request->attributes->get(IntegrationConnection::class), $external);

        return response()->noContent();
    }

    public function show(Request $request, BuyerOperationAccess $access, BuyerOperations $operations): JsonResponse
    {
        $data = $access->withAuthorized((string) $request->bearerToken(), BuyerOperationAccess::READ, $operations->summary(...));

        return response()->json($data, headers: ['Cache-Control' => 'private, no-store']);
    }

    public function returns(Request $request, BuyerOperationAccess $access, BuyerOperations $operations): JsonResponse
    {
        $data = $access->withAuthorized((string) $request->bearerToken(), BuyerOperationAccess::RETURNS, $operations->returnRequests(...));

        return response()->json(['data' => $data], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function requestReturn(Request $request, BuyerOperationAccess $access, BuyerOperations $operations): JsonResponse
    {
        $data = $access->withAuthorized((string) $request->bearerToken(), BuyerOperationAccess::RETURNS,
            fn (BuyerOperationContext $context): array => $operations->requestReturn(
                $context, (string) $request->header('Idempotency-Key'), $request->only(['shipment_reference', 'reason', 'comment']),
            ));

        return response()->json($data, 202, ['Cache-Control' => 'private, no-store']);
    }
}
