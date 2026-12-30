<?php

namespace App\Http\Controllers\Mobile;

use App\Services\Mobile\MobileCountDiscrepancies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CountDiscrepanciesController
{
    public function __construct(private readonly MobileCountDiscrepancies $discrepancies) {}

    public function index(Request $request): JsonResponse
    {
        [$clientId, $warehouseId, $page, $limit] = $this->input($request);

        return response()->json($this->discrepancies->index($request->user(), $clientId, $warehouseId, $page, $limit));
    }

    public function show(Request $request, string $count): JsonResponse
    {
        [$clientId, $warehouseId, $page, $limit] = $this->input($request);

        return response()->json($this->discrepancies->show($request->user(), $clientId, $warehouseId, $count, $page, $limit));
    }

    private function input(Request $request): array
    {
        abort_unless($this->discrepancies->enabled(), 404);
        abort_unless($this->discrepancies->allowsRole($request->user()), 403);

        $data = $request->validate([
            'clientId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'warehouseId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        return [(int) $data['clientId'], (int) $data['warehouseId'], (int) ($data['page'] ?? 1), (int) ($data['limit'] ?? 20)];
    }
}
