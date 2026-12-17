<?php

namespace App\Http\Controllers;

use App\Models\DispatchDeliveryIncident;
use App\Models\DispatchManifestShipment;
use App\Models\Role;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class CarrierDeliveryController extends Controller
{
    public function index(Request $request): View
    {
        $deliveries = $this->assigned($request)->with(['dispatch.client', 'manifest.transportService', 'incidents'])
            ->orderByRaw('CASE WHEN delivered_at IS NULL THEN 0 ELSE 1 END')->latest('id')->paginate(15);

        return view('dispatch-manifests.carrier', compact('deliveries') + ['delivery' => null]);
    }

    public function show(Request $request, int $shipment): View
    {
        $delivery = $this->assigned($request)->with(['dispatch.client', 'manifest.transportService', 'incidents'])->findOrFail($shipment);

        return view('dispatch-manifests.carrier', compact('delivery'));
    }

    public function deliver(Request $request, int $shipment, DispatchManifestWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['delivered_to' => ['required', 'string', 'max:120'], 'attestation' => ['accepted']]);
        $workflow->carrierDelivery($shipment, $request->user(), $data['delivered_to']);

        return to_route('carrier-deliveries.show', $shipment)->with('status', 'Entrega firmada y registrada.');
    }

    public function incident(Request $request, int $shipment, DispatchManifestWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'category' => ['required', Rule::in(array_keys(DispatchDeliveryIncident::CATEGORIES))],
            'details' => ['required', 'string', 'max:1500'],
        ]);
        $workflow->carrierIncident($shipment, $request->user(), $data);

        return to_route('carrier-deliveries.show', $shipment)->with('status', 'Incidencia registrada.');
    }

    private function assigned(Request $request): Builder
    {
        abort_unless($request->user()->active && $request->user()->hasRole(Role::ALMACEN), 403);

        return DispatchManifestShipment::query()->where('carrier_user_id', $request->user()->id)
            ->whereHas('dispatch', fn (Builder $query) => $query->whereNotNull('sent_at'))
            ->whereHas('manifest', fn (Builder $query) => $query
                ->when($request->user()->client_id !== null, fn ($manifest) => $manifest->where('client_id', $request->user()->client_id))
                ->whereExists(fn ($scopes) => $scopes->selectRaw('1')
                    ->from('operational_task_scopes')->where('user_id', $request->user()->id)->where('enabled', true)
                    ->whereColumn('client_id', 'dispatch_manifests.client_id')->whereColumn('warehouse_id', 'dispatch_manifests.warehouse_id'))
                ->whereExists(fn ($clients) => $clients->selectRaw('1')->from('clients')->where('active', true)
                    ->whereColumn('id', 'dispatch_manifests.client_id'))
                ->whereExists(fn ($warehouses) => $warehouses->selectRaw('1')->from('warehouses')->where('active', true)
                    ->whereColumn('id', 'dispatch_manifests.warehouse_id')->where(fn ($allowed) => $allowed
                        ->whereNull('client_id')->orWhereColumn('client_id', 'dispatch_manifests.client_id'))));
    }
}
