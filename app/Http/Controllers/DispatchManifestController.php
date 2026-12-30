<?php

namespace App\Http\Controllers;

use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\GoodsDispatches\DispatchBoard;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\DispatchSimulations;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\GoodsDispatches\TransportDispatchLookup;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\TransportMode;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class DispatchManifestController extends Controller
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly DispatchManifestWorkflow $workflow,
        private readonly TransportDispatchLookup $dispatches,
    ) {}

    public function index(Request $request, DispatchBoard $board): View
    {
        $actor = $this->access->actor($request->user());

        return view('dispatch-manifests.index', $board->data($request, $actor) + [
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function createService(Request $request): RedirectResponse
    {
        $request->merge(['holidays' => preg_split('/[\s,]+/', trim((string) $request->input('holiday_dates')), -1, PREG_SPLIT_NO_EMPTY)]);
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'mode' => ['required', Rule::in(array_keys(TransportMode::OPTIONS))],
            'carrier_name' => ['required_unless:mode,monge', 'nullable', 'string', 'max:120'],
            'carrier_tax_id' => ['required_unless:mode,monge', 'nullable', 'string', 'max:30'],
            'service' => ['required', 'string', 'max:100'],
            'zone' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'timezone', 'max:64'],
            'cutoff_time' => ['required', 'date_format:H:i'],
            'working_days' => ['required', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'holidays' => ['present', 'array', 'max:90'],
            'holidays.*' => ['required', 'date_format:Y-m-d', 'distinct'],
        ]);
        $this->authorizeScope($request, (int) $data['client_id'], (int) $data['warehouse_id']);
        $data['working_days'] = array_map('intval', $data['working_days']);
        if ($data['mode'] === 'monge') {
            $data['carrier_name'] = null;
            $data['carrier_tax_id'] = null;
        }
        DispatchTransportService::query()->create($data);

        return redirect()->route('dispatch-manifests.index', ['scope' => $data['client_id'].'-'.$data['warehouse_id']])
            ->with('status', 'Servicio de transporte guardado.');
    }

    public function createManifest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'transport_service_id' => ['required', 'integer', 'min:1'],
            'departure_date' => ['required', 'date_format:Y-m-d'],
            'vehicle_type' => ['required', Rule::in(['rigid', 'trailer'])],
            'vehicle_plate' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9 -]*$/D'],
            'trailer_plate' => ['required_if:vehicle_type,trailer', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9 -]*$/D'],
        ]);
        $service = DispatchTransportService::query()->findOrFail($data['transport_service_id']);
        $actor = $this->authorizeScope($request, $service->client_id, $service->warehouse_id);
        $transport = TransportMode::data($service->mode, [
            'tractor_plate' => $data['vehicle_plate'],
            'trailer_plate' => $data['trailer_plate'] ?? null,
            'carrier_name' => $service->carrier_name,
            'carrier_tax_id' => $service->carrier_tax_id,
        ], $data['vehicle_type'], true);
        $manifest = DispatchManifest::query()->create(array_replace($data, [
            'client_id' => $service->client_id,
            'warehouse_id' => $service->warehouse_id,
            'cutoff_at' => $service->cutoffFor($data['departure_date']),
            'vehicle_plate' => $transport['tractor_plate'],
            'trailer_plate' => $transport['trailer_plate'] ?? null,
            'created_by' => $actor->id,
        ]));

        return redirect()->route('dispatch-manifests.show', $manifest)->with('status', 'Manifiesto creado.');
    }

    public function show(Request $request, DispatchManifest $manifest, DispatchSimulations $simulations): View
    {
        $this->authorizeScope($request, $manifest->client_id, $manifest->warehouse_id);
        $manifest->load([
            'shipments' => fn ($shipment) => $shipment->whereHas('dispatch', fn ($dispatch) => $dispatch->where('client_id', $manifest->client_id)),
            'transportService.warehouse', 'shipments.manifest', 'shipments.units', 'shipments.dispatch.decaDocument',
            'shipments.dispatch.lines.allocations', 'shipments.carrier', 'shipments.incidents',
        ]);
        $pending = $manifest->signed_at === null ? $this->dispatches->pending($manifest->client_id, $manifest->warehouse_id)
            ->paginate(25, ['*'], 'salidas')->withQueryString() : null;

        $destinations = DispatchManifest::query()->where('client_id', $manifest->client_id)->where('warehouse_id', $manifest->warehouse_id)
            ->whereKeyNot($manifest->id)->whereNull('signed_at')->orderByDesc('departure_date')->get();
        $carriers = User::query()->where('active', true)->whereHas('role', fn ($role) => $role->where('slug', Role::ALMACEN))
            ->whereIn('id', OperationalTaskScope::query()->select('user_id')->where('enabled', true)
                ->where('client_id', $manifest->client_id)->where('warehouse_id', $manifest->warehouse_id))->orderBy('name')->get(['id', 'name']);

        $simulationEnabled = $simulations->available($simulations->profile($manifest));

        return view('dispatch-manifests.show', compact('manifest', 'pending', 'destinations', 'carriers', 'simulationEnabled') + [
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function reassign(Request $request, DispatchManifest $manifest, int $dispatch): RedirectResponse
    {
        $data = $request->validate([
            'destination_id' => ['required', 'integer', 'min:1'],
            'reconciled_codes' => ['nullable', 'string', 'max:12000'],
            'reason' => ['required', 'string', 'max:500'],
            'attestation' => ['accepted'],
        ]);
        $actor = $this->authorizeScope($request, $manifest->client_id, $manifest->warehouse_id);
        $codes = preg_split('/\s+/', trim($data['reconciled_codes'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $this->workflow->reassign($manifest, (int) $data['destination_id'], $dispatch, $codes, $data['reason'], $actor);

        return to_route('dispatch-manifests.show', $data['destination_id'])->with('status', 'Salida reasignada. Verifica los bultos en el vehículo de destino.');
    }

    public function carrier(Request $request, DispatchManifest $manifest, int $dispatch): RedirectResponse
    {
        $data = $request->validate(['carrier_user_id' => ['required', 'integer', 'min:1']]);
        $actor = $this->authorizeScope($request, $manifest->client_id, $manifest->warehouse_id);
        $this->workflow->assignCarrier($manifest, $dispatch, (int) $data['carrier_user_id'], $actor);

        return to_route('dispatch-manifests.show', $manifest)->with('status', 'Transportista asignado.');
    }

    public function assign(Request $request, DispatchManifest $manifest): RedirectResponse
    {
        $data = $request->validate([
            'dispatch_id' => ['required', 'integer', 'min:1'],
            'weight_kg' => ['nullable', 'numeric', 'gt:0', 'decimal:0,3', 'max:9999999'],
        ]);
        $actor = $this->authorizeScope($request, $manifest->client_id, $manifest->warehouse_id);
        $this->workflow->assign($manifest, (int) $data['dispatch_id'], $actor, filled($data['weight_kg'] ?? null) ? (string) $data['weight_kg'] : null);

        return to_route('dispatch-manifests.show', $manifest)->with('status', 'Expedición asignada al vehículo.');
    }

    public function unassign(Request $request, DispatchManifest $manifest, int $dispatch): RedirectResponse
    {
        $actor = $this->authorizeScope($request, $manifest->client_id, $manifest->warehouse_id);
        $this->workflow->unassign($manifest, $dispatch, $actor);

        return to_route('dispatch-manifests.show', $manifest)->with('status', 'Expedición devuelta al panel de pendientes.');
    }

    public function sign(Request $request, DispatchManifest $manifest): RedirectResponse
    {
        $data = $request->validate(['signed_name' => ['required', 'string', 'max:120'], 'attestation' => ['accepted']]);
        $actor = $this->authorizeScope($request, $manifest->client_id, $manifest->warehouse_id);
        $this->workflow->sign($manifest, $data['signed_name'], $actor);

        return to_route('dispatch-manifests.show', $manifest)->with('status', 'Carga firmada.');
    }

    public function depart(Request $request, DispatchManifest $manifest, int $dispatch, GoodsDispatchWorkflowService $dispatches): RedirectResponse
    {
        $actor = $this->authorizeScope($request, $manifest->client_id, $manifest->warehouse_id);
        $record = $manifest->shipments()->where('goods_dispatch_id', $dispatch)->firstOrFail()->dispatch;
        $dispatches->changeStatus($record, GoodsDispatch::STATUS_SENT, $actor, 'leave_pending', manifestId: $manifest->id);

        return to_route('dispatch-manifests.show', $manifest)->with('status', 'Expedición registrada. Los documentos disponibles figuran en el manifiesto.');
    }

    public function deliver(Request $request, DispatchManifest $manifest, int $dispatch): RedirectResponse
    {
        $data = $request->validate(['delivered_to' => ['required', 'string', 'max:120']]);
        $actor = $this->authorizeScope($request, $manifest->client_id, $manifest->warehouse_id);
        $this->workflow->deliver($manifest, $dispatch, $data['delivered_to'], $actor);

        return to_route('dispatch-manifests.show', $manifest)->with('status', 'Acuse de entrega registrado.');
    }

    public function downloadDeliveryNote(
        Request $request,
        int $client,
        int $warehouse,
        int $dispatch,
        GoodsDispatchController $dispatchController,
        GoodsDispatchWorkflowService $workflow,
        AuditLogService $audit,
    ) {
        $this->authorizeScope($request, $client, $warehouse);
        $record = $this->dispatches->issued($client, $warehouse, $dispatch);
        abort_if($record->merchandise_request_id !== null && ! $record->merchandiseRequest()->where('client_id', $client)->exists(), 404);
        $record->setRelation('decaDocument', TransportDispatchLookup::linkedDeca($record));

        return $dispatchController->deliveryNotePdf($request, $record, $workflow, $audit);
    }

    public function downloadDeca(
        Request $request,
        int $client,
        int $warehouse,
        int $dispatch,
        DecaController $decaController,
    ) {
        $this->authorizeScope($request, $client, $warehouse);
        $record = $this->dispatches->issued($client, $warehouse, $dispatch);
        $document = TransportDispatchLookup::linkedDeca($record);
        abort_if($document === null, 404);

        return $decaController->download($document);
    }

    private function authorizeScope(Request $request, int $clientId, int $warehouseId): User
    {
        $actor = $this->access->actor($request->user());
        abort_unless($this->access->allows($actor, $clientId, $warehouseId), 404);

        return $actor;
    }
}
