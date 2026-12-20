<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchManifestShipment;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\DispatchSimulations;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\GoodsDispatches\TransportDispatchLookup;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\TransportMode;
use App\Support\WmsNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class DispatchManifestController extends Controller
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly DispatchManifestWorkflow $workflow,
        private readonly TransportDispatchLookup $dispatches,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'scope' => ['nullable', 'string'],
            'carga' => ['nullable', Rule::in(['pending', 'loading', 'complete'])],
            'referencia' => ['nullable', 'string', 'max:60'],
        ]);
        $load = $filters['carga'] ?? null;
        $actor = $this->access->actor($request->user());
        $scopes = $this->scopes($actor);
        $canViewAll = $actor->client_id === null && $actor->canAccessRole(Role::ADMINISTRACION);
        if (($filters['scope'] ?? null) === 'all') {
            abort_unless($canViewAll, 404);

            return $this->globalIndex($request, $actor, $scopes);
        }
        $scope = $scopes->firstWhere('key', $request->query('scope', $scopes->first()['key'] ?? ''));
        abort_if($request->filled('scope') && $scope === null, 404);

        $manifests = $scope === null ? null : DispatchManifest::query()->with('transportService')
            ->where('client_id', $scope['client_id'])->where('warehouse_id', $scope['warehouse_id'])
            ->when($load === 'pending', fn ($query) => $query->whereNull('signed_at')->whereDoesntHave('units', fn ($unit) => $unit->whereNotNull('verified_at')))
            ->when($load === 'loading', fn ($query) => $query->whereNull('signed_at')->whereHas('units', fn ($unit) => $unit->whereNotNull('verified_at')))
            ->when($load === 'complete', fn ($query) => $query->whereNotNull('signed_at'))
            ->withCount([
                'shipments',
                'units',
                'units as verified_count' => fn ($query) => $query->whereNotNull('dispatch_manifest_units.verified_at'),
                'shipments as pending_departure_count' => fn ($query) => $query->whereHas('dispatch', fn ($dispatch) => $dispatch
                    ->where('client_id', $scope['client_id'])->whereNull('sent_at')
                    ->whereNotIn('status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_CANCELLED])),
            ])
            ->latest('departure_date')->latest('id')->paginate(20)->withQueryString();
        $services = $scope === null ? collect() : DispatchTransportService::query()->where('client_id', $scope['client_id'])
            ->where('warehouse_id', $scope['warehouse_id'])->orderBy('service')->get();
        $pending = $scope === null ? null : $this->dispatches->pending($scope['client_id'], $scope['warehouse_id'])
            ->paginate(25, ['*'], 'salidas')->withQueryString();
        $cutoffs = $scope === null ? null : $this->cutoffs($scope);
        $reference = mb_strtoupper(trim($filters['referencia'] ?? ''));
        $documents = $scope === null || $reference === '' ? null : $this->dispatches->search($scope['client_id'], $scope['warehouse_id'], $reference)
            ->paginate(20, ['*'], 'documentos')->withQueryString();

        return view('dispatch-manifests.index', compact('scopes', 'scope', 'manifests', 'services', 'pending', 'cutoffs', 'load', 'reference', 'documents', 'canViewAll') + [
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    private function globalIndex(Request $request, User $actor, Collection $scopes): View
    {
        $states = [
            'planned' => 'Sin salida asignada',
            'prepared' => 'Preparada',
            'loading' => 'Carga parcial',
            'loaded' => 'Cargada',
            'sent' => 'Expedida',
            'delivered' => 'Entregada',
            'cancelled' => 'Anulada',
        ];
        $filters = $request->validate([
            'client_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'carrier' => ['nullable', 'string', 'max:120'],
            'plate' => ['nullable', 'string', 'max:20'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'stage' => ['nullable', Rule::in(array_keys($states))],
            'referencia' => ['nullable', 'string', 'max:60'],
        ]);

        $stage = "CASE
            WHEN d.id IS NULL THEN 'planned'
            WHEN d.status = ? THEN 'cancelled'
            WHEN s.delivered_at IS NOT NULL THEN 'delivered'
            WHEN d.sent_at IS NOT NULL THEN 'sent'
            WHEN m.signed_at IS NOT NULL THEN 'loaded'
            WHEN EXISTS (SELECT 1 FROM dispatch_manifest_units u
                WHERE u.dispatch_manifest_shipment_id = s.id AND u.verified_at IS NOT NULL) THEN 'loading'
            ELSE 'prepared' END";
        $shipments = DB::table('dispatch_manifests as m')
            ->join('clients as c', 'c.id', '=', 'm.client_id')
            ->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->join('dispatch_transport_services as t', fn ($join) => $join->on('t.id', '=', 'm.transport_service_id')
                ->on('t.client_id', '=', 'm.client_id')->on('t.warehouse_id', '=', 'm.warehouse_id'))
            ->leftJoin('dispatch_manifest_shipments as s', 's.dispatch_manifest_id', '=', 'm.id')
            ->leftJoin('goods_dispatches as d', fn ($join) => $join->on('d.id', '=', 's.goods_dispatch_id')->on('d.client_id', '=', 'm.client_id'))
            ->leftJoin('merchandise_requests as p', fn ($join) => $join->on('p.id', '=', 'd.merchandise_request_id')->on('p.client_id', '=', 'm.client_id'))
            ->where(fn ($query) => $query->whereNull('s.id')->orWhereNotNull('d.id'))
            ->when($filters['client_id'] ?? null, fn ($query, $value) => $query->where('m.client_id', $value))
            ->when($filters['warehouse_id'] ?? null, fn ($query, $value) => $query->where('m.warehouse_id', $value))
            ->when($filters['carrier'] ?? null, fn ($query, $value) => $query->where(fn ($carrier) => $carrier
                ->where('t.carrier_name', 'like', '%'.trim($value).'%')->orWhere('t.service', 'like', '%'.trim($value).'%')))
            ->when($filters['plate'] ?? null, fn ($query, $value) => $query->where('m.vehicle_plate', 'like', '%'.mb_strtoupper(trim($value)).'%'))
            ->when($filters['date'] ?? null, fn ($query, $value) => $query->where('m.departure_date', $value))
            ->when($filters['referencia'] ?? null, function ($query, $value) {
                $reference = mb_strtoupper(trim($value));
                if (preg_match('/^SOL-(\d{1,18})$/D', $reference, $match) === 1) {
                    return $query->where('p.id', (int) $match[1]);
                }

                return $query->where('d.dispatch_number', 'like', '%'.$reference.'%');
            })
            ->select(['m.id as manifest_id', 's.id as shipment_id', 'm.client_id', 'm.warehouse_id',
                'c.name as client_name', 'w.name as warehouse_name', 'm.vehicle_plate', 'm.departure_date',
                't.mode', 't.carrier_name', 'd.dispatch_number', 'p.id as request_id'])
            ->selectRaw($stage.' as stage', [GoodsDispatch::STATUS_CANCELLED]);

        return view('dispatch-manifests.global', [
            'shipments' => DB::query()->fromSub($shipments, 'shipments')
                ->when($filters['stage'] ?? null, fn ($query, $value) => $query->where('stage', $value))
                ->orderByDesc('departure_date')->orderByDesc('manifest_id')->orderByDesc('shipment_id')
                ->paginate(25)->withQueryString(),
            'filters' => $filters,
            'states' => $states,
            'clients' => Client::query()->orderBy('name')->pluck('name', 'id'),
            'warehouses' => Warehouse::query()->orderBy('name')->pluck('name', 'id'),
            'operatingScopes' => $scopes->keyBy('key'),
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

    private function cutoffs(array $scope): array
    {
        $base = DispatchManifestShipment::query()->join('dispatch_manifests as m', 'm.id', '=', 'dispatch_manifest_shipments.dispatch_manifest_id')
            ->join('goods_dispatches as d', 'd.id', '=', 'dispatch_manifest_shipments.goods_dispatch_id')
            ->where('m.client_id', $scope['client_id'])->where('m.warehouse_id', $scope['warehouse_id'])
            ->whereColumn('d.client_id', 'm.client_id')->whereNotIn('d.status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_CANCELLED]);
        $now = now();
        $shipments = (clone $base)->whereNotNull('d.sent_at');
        $pending = (clone $base)->whereNull('d.sent_at');
        $delayed = (clone $pending)->where('m.cutoff_at', '<=', $now);
        $risk = (clone $pending)->whereBetween('m.cutoff_at', [$now, $now->copy()->addHour()])->where('m.cutoff_at', '>', $now);

        return [
            'total' => $shipments->count(),
            'on_time' => (clone $shipments)->whereColumn('d.sent_at', '<=', 'm.cutoff_at')->count(),
            'delayed_count' => $delayed->count(),
            'risk_count' => $risk->count(),
            'rows' => (clone $pending)->where('m.cutoff_at', '<=', $now->copy()->addHour())->orderBy('m.cutoff_at')
                ->limit(20)->get(['m.id', 'm.vehicle_plate', 'm.cutoff_at', 'd.dispatch_number', 'd.merchandise_request_id'])
                ->each(fn ($row) => $row->setAttribute('minutes_remaining', max(0, (int) ceil(
                    $now->diffInMinutes(CarbonImmutable::parse($row->cutoff_at), false)
                )))),
        ];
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

    private function scopes(User $actor): Collection
    {
        $saved = OperationalTaskScope::query()->where('enabled', true)
            ->when(! $actor->isSuperAdmin(), fn ($query) => $query->where('user_id', $actor->id))
            ->get(['client_id', 'warehouse_id'])->toBase();
        if ($actor->isSuperAdmin()) {
            $saved = $saved->concat(Warehouse::query()->where('active', true)->whereNotNull('client_id')
                ->get(['id as warehouse_id', 'client_id']));
        }
        $saved = $saved->unique(fn ($row) => $row->client_id.'-'.$row->warehouse_id);
        $clients = Client::query()->where('active', true)->whereIn('id', $saved->pluck('client_id'))->pluck('name', 'id');
        $warehouses = Warehouse::query()->where('active', true)->whereIn('id', $saved->pluck('warehouse_id'))->get()->keyBy('id');

        return $saved->filter(fn ($row) => isset($clients[$row->client_id], $warehouses[$row->warehouse_id])
            && ($actor->client_id === null || (int) $actor->client_id === (int) $row->client_id)
            && ($warehouses[$row->warehouse_id]->client_id === null || (int) $warehouses[$row->warehouse_id]->client_id === (int) $row->client_id))
            ->map(fn ($row) => [
                'key' => $row->client_id.'-'.$row->warehouse_id,
                'client_id' => (int) $row->client_id,
                'warehouse_id' => (int) $row->warehouse_id,
                'label' => $clients[$row->client_id].' · '.$warehouses[$row->warehouse_id]->name,
            ])->sortBy('label')->values();
    }
}
