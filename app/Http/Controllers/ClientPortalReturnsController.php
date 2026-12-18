<?php

namespace App\Http\Controllers;

use App\Models\GoodsDispatch;
use App\Services\Returns\ClientReturns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class ClientPortalReturnsController extends Controller
{
    public function index(Request $request, ClientReturns $returns): View
    {
        return view('client.portal.returns', [
            'returns' => $returns->list($request->user()),
        ]);
    }

    public function show(Request $request, ClientReturns $returns, string $publicId): View
    {
        return view('client.portal.return-detail', [
            'case' => $returns->detail($request->user(), $publicId),
            'decisionKey' => (string) Str::uuid(),
        ]);
    }

    public function respond(Request $request, ClientReturns $returns, string $publicId): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:approved,declined'],
            'reason' => ['required', 'string', 'max:1000'],
            'operation_key' => ['required', 'uuid'],
        ]);
        $returns->respond($request->user(), $publicId, $data['outcome'], $data['reason'], $data['operation_key']);

        return to_route('client-portal.returns.show', $publicId)->with('status', 'Decisión comunicada a Administración.');
    }

    public function create(Request $request, ClientReturns $returns): View
    {
        $data = $request->validate(['dispatch_id' => ['nullable', 'integer', 'min:1']]);
        $actor = $request->user();
        $selected = $data['dispatch_id'] ?? null;

        return view('client.portal.return-request', [
            'options' => $selected ? $returns->requestOptions($actor, (int) $selected) : null,
            'dispatches' => GoodsDispatch::query()->where('client_id', $actor->client_id)->whereNotNull('stock_applied_at')
                ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])->latest('id')->limit(100)->get(),
            'operationKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, ClientReturns $returns): RedirectResponse
    {
        $data = $request->validate([
            'dispatch_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'operation_key' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*' => ['required', 'array:movement_id,quantity'],
            'lines.*.movement_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['nullable', 'integer', 'between:1,2147483647'],
        ]);
        $lines = array_values(array_filter($data['lines'], fn ($line) => filled($line['quantity'] ?? null)));
        $case = $returns->request($request->user(), (int) $data['dispatch_id'], $lines,
            $data['reason'], $data['operation_key'], $data['external_reference'] ?? null);

        return to_route('client-portal.returns.show', $case['public_id'])->with('status', 'Solicitud de devolución registrada.');
    }
}
