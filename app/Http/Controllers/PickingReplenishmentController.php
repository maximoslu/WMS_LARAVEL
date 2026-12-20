<?php

namespace App\Http\Controllers;

use App\Models\PickingReplenishment;
use App\Models\PickingReplenishmentRule;
use App\Services\Stock\PickingReplenishments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PickingReplenishmentController extends Controller
{
    public function __construct(private readonly PickingReplenishments $replenishments) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'item_id' => ['required', 'integer', 'min:1'],
            'reserve_location_id' => ['required', 'integer', 'min:1', 'different:picking_location_id'],
            'picking_location_id' => ['required', 'integer', 'min:1'],
            'minimum_units' => ['required', 'integer', 'min:0', 'lt:maximum_units'],
            'maximum_units' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'operator_id' => ['nullable', 'integer', 'min:1'],
            'automatic' => ['sometimes', 'boolean'],
        ]);
        $this->replenishments->save($request->user(), $data);

        return $this->board($data['client_id'], $data['warehouse_id'], 'Regla de reposición guardada.');
    }

    public function plan(Request $request, PickingReplenishmentRule $rule): RedirectResponse
    {
        $data = $request->validate(['operation_key' => ['required', 'uuid']]);
        $job = $this->replenishments->plan($request->user(), $rule, $data['operation_key']);

        return $this->board($rule->client_id, $rule->warehouse_id, 'Reposición '.$job->id.' disponible.');
    }

    public function assign(Request $request, PickingReplenishment $job): RedirectResponse
    {
        $data = $request->validate(['operator_id' => ['required', 'integer', 'min:1']]);
        $this->replenishments->assign($request->user(), $job, (int) $data['operator_id']);

        return $this->board($job->rule->client_id, $job->rule->warehouse_id, 'Reposición asignada a la PDA.');
    }

    public function close(Request $request, PickingReplenishment $job): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:verify,cancel,recovered_at_origin'],
            'movement_id' => ['required_if:action,verify', 'prohibited_unless:action,verify', 'nullable', 'integer', 'min:1'],
            'reason' => ['required_if:action,cancel,recovered_at_origin', 'prohibited_if:action,verify', 'nullable', 'string', 'max:500'],
        ]);
        $this->replenishments->close($request->user(), $job, isset($data['movement_id']) ? (int) $data['movement_id'] : null, $data['reason'] ?? null,
            $data['action'] === 'recovered_at_origin');

        return $this->board($job->rule->client_id, $job->rule->warehouse_id,
            $data['action'] === 'verify' ? 'Reposición conciliada con su comprobante.' : 'Reposición cancelada.');
    }

    private function board(int $client, int $warehouse, string $status): RedirectResponse
    {
        return to_route('picking.index', ['scope' => $client.':'.$warehouse, 'stage' => 'replenishment'])->with('status', $status);
    }
}
