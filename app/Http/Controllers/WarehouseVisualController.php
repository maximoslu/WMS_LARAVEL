<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\WarehouseVisual\PlanGeometry;
use App\Services\WarehouseVisual\VisualAccess;
use App\Services\WarehouseVisual\VisualActivity;
use App\Services\WarehouseVisual\VisualInventory;
use App\Services\WarehouseVisual\WarehouseDesigner;
use App\Services\WarehouseVisual\WarehouseLocationReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class WarehouseVisualController extends Controller
{
    public function __construct(
        private readonly VisualAccess $access,
        private readonly VisualInventory $inventory,
        private readonly LocationAccreditation $accreditation,
    ) {}

    public function index(Request $request): View
    {
        $actor = $this->actor($request);
        $warehouses = $this->access->warehouses($actor)
            ->orderByRaw('exists (select 1 from warehouse_plan_revisions where warehouse_id = warehouses.id and scenario = ?) desc', [''])
            ->orderBy('name')->get(['id', 'code', 'name']);

        return view('warehouse-visual.index', ['warehouses' => $warehouses]);
    }

    public function map(Request $request, int $warehouse): JsonResponse
    {
        $actor = $this->actor($request);
        $site = $this->access->warehouses($actor)->findOrFail($warehouse);
        $filters = $request->validate([
            'client' => 'nullable|integer|min:1',
            'sku' => 'nullable|string|max:100',
            'lot' => 'nullable|string|max:100',
            'label' => 'nullable|string|max:100',
            'abc' => 'nullable|in:A,B,C',
            'scenario' => 'nullable|string|max:64',
            'version' => 'nullable|integer|min:1',
        ]);
        $scenario = $filters['scenario'] ?? '';
        abort_if(strtolower(Str::ascii(trim($scenario))) === WarehouseDesigner::DRAFT || strtolower(Str::ascii(trim($scenario))) === WarehouseLocationReset::BACKUP, 404);
        $revisions = WarehousePlanRevision::query()->where('warehouse_id', $site->id);
        $versions = (clone $revisions)->where('scenario', $scenario)->orderByDesc('version')->pluck('version');
        $plans = (clone $revisions)->where('scenario', '<>', WarehouseDesigner::DRAFT)->where('scenario', $scenario)->orderByDesc('version');
        $plan = isset($filters['version']) ? $plans->where('version', $filters['version'])->firstOrFail() : $plans->first();
        abort_if($scenario !== '' && $plan === null, 404);
        $locations = $this->inventory->locations($site);
        $occupancy = $this->inventory->occupancy($actor, $site, $locations, $filters);
        $clientsWithStock = collect($occupancy)->pluck('clients')->flatten()->unique()->all();

        return response()->json([
            'warehouse' => $site->only(['id', 'code', 'name']),
            'clients' => $this->access->clients($actor, $site)->whereKey($clientsWithStock)->orderBy('name')->get(['id', 'name']),
            'locations' => $locations,
            'occupancy' => (object) $occupancy,
            'geometry' => $plan ? array_diff_key($plan->geometry, ['catalog_changes' => true]) : null,
            'scenario' => $scenario,
            'scenarios' => (clone $revisions)->whereNotIn('scenario', ['', WarehouseDesigner::DRAFT, WarehouseLocationReset::BACKUP])->distinct()->orderBy('scenario')->pluck('scenario'),
            'version' => $plan?->version ?? 0,
            'versions' => $versions,
            'created_at' => $plan?->created_at?->toIso8601String(),
            'can_configure' => $this->accreditation->canConfigure($actor, $site),
            'can_view_capacity' => $this->access->canReadCapacity($actor, $site),
            'designer_managed' => $scenario === '' && ($plan?->controlsCatalog() ?? false),
        ]);
    }

    public function capacity(Request $request, int $warehouse, OperationalCapacity $capacity): JsonResponse
    {
        $actor = $this->actor($request);
        $site = $this->access->warehouses($actor)->findOrFail($warehouse);
        abort_unless($this->access->canReadCapacity($actor, $site), 403);

        $snapshot = DB::transaction(function () use ($actor, $site, $capacity): array {
            if (! $this->access->unrestricted($actor)) {
                abort_if(StockPallet::query()->withPhysicalStock()->where('client_id', '<>', $site->client_id)
                    ->whereIn('location_id', $site->locations()->select('id'))->exists(), 403);
                abort_if(DB::table('stock_putaways')->join('operational_tasks', 'operational_tasks.id', '=', 'stock_putaways.operational_task_id')
                    ->where('operational_tasks.client_id', '<>', $site->client_id)
                    ->whereIn('held_location_id', $site->locations()->select('id'))->exists(), 403);
            }

            return $capacity->snapshot($site);
        });

        return response()->json($snapshot)->header('Cache-Control', 'private, no-store');
    }

    public function detail(Request $request, int $warehouse, int $location): JsonResponse
    {
        $actor = $this->actor($request);
        $site = $this->access->warehouses($actor)->findOrFail($warehouse);
        $entry = $site->locations()->findOrFail($location);
        $request->validate(['page' => 'nullable|integer|min:1|max:1000']);

        $detail = DB::transaction(function () use ($actor, $site, $entry): array {
            $occupancy = $this->inventory->occupancy($actor, $site, $entry->newCollection([$entry]));

            return $this->inventory->detail($actor, $site, $entry) + ['occupancy' => $occupancy[$entry->id]];
        });

        return response()->json($detail);
    }

    public function activity(Request $request, int $warehouse, VisualActivity $activity): JsonResponse
    {
        $actor = $this->actor($request);
        $site = $this->access->warehouses($actor)->findOrFail($warehouse);
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'until' => 'nullable|date_format:Y-m-d',
            'abc' => 'nullable|in:A,B,C',
            'metric' => 'nullable|in:events,units',
        ]);

        return response()->json($activity->data($actor, $site, $filters));
    }

    public function store(Request $request, int $warehouse, PlanGeometry $geometry): JsonResponse
    {
        $actor = $this->actor($request);
        $site = $this->access->warehouses($actor)->findOrFail($warehouse);
        abort_unless($this->accreditation->canConfigure($actor, $site), 403);
        $data = $request->validate([
            'scenario' => 'nullable|string|max:64',
            'version' => 'required|integer|min:0',
            'geometry' => 'required|array',
        ]);
        $scenario = trim($data['scenario'] ?? '');
        abort_if(in_array(strtolower(Str::ascii($scenario)), [WarehouseDesigner::DRAFT, WarehouseLocationReset::BACKUP], true), 422, 'Escenario reservado al Diseñador de nave.');

        return DB::transaction(function () use ($actor, $site, $scenario, $geometry, $data): JsonResponse {
            $site = Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($site->id);
            abort_unless($this->accreditation->canConfigure($actor, $site), 403);
            abort_if($scenario === '' && WarehousePlanRevision::currentPublished($site->id)?->controlsCatalog(),
                409, 'El plano operativo se publica desde el Diseñador de nave.');
            $latest = (int) WarehousePlanRevision::query()->where('warehouse_id', $site->id)->where('scenario', $scenario)->max('version');
            abort_if((int) $data['version'] !== $latest, 409, 'El plano cambió. Abre la versión vigente antes de guardar.');
            $validated = $geometry->validate($data['geometry'], Location::query()->where('warehouse_id', $site->id)->pluck('id')->all());
            $revision = WarehousePlanRevision::query()->create([
                'warehouse_id' => $site->id,
                'scenario' => $scenario,
                'version' => $latest + 1,
                'created_by' => $actor->id,
                'geometry' => $validated,
            ]);

            return response()->json(['version' => $revision->version, 'scenario' => $scenario], 201);
        }, 3);
    }

    public function previewImport(Request $request, int $warehouse, PlanGeometry $geometry): JsonResponse
    {
        $actor = $this->actor($request);
        $site = $this->access->warehouses($actor)->findOrFail($warehouse);
        abort_unless($this->accreditation->canConfigure($actor, $site), 403);
        $data = $request->validate([
            'warehouse_code' => 'required|string',
            'unit' => 'required|in:mm',
            'geometry' => 'required|array:width,depth,height,source,features',
            'geometry.features' => 'present|array|list|max:2500',
            'geometry.features.*' => 'required|array:type,label,location_code,x,y,z,width,depth,height',
            'geometry.features.*.location_code' => 'nullable|string|max:100|required_if:geometry.features.*.type,slot|prohibited_unless:geometry.features.*.type,slot',
        ]);
        if ($data['warehouse_code'] !== $site->code) {
            throw ValidationException::withMessages(['warehouse_code' => 'El fichero pertenece a otra nave.']);
        }

        $locations = $site->locations()->pluck('id', 'code');
        $plan = $data['geometry'];
        foreach ($plan['features'] as $index => &$feature) {
            $code = $feature['location_code'] ?? null;
            if ($code !== null) {
                if (! $locations->has($code)) {
                    throw ValidationException::withMessages([
                        'geometry.features.'.$index.'.location_code' => 'Elemento '.($index + 1).': el código de ubicación no pertenece a esta nave.',
                    ]);
                }
                $feature['location_id'] = $locations[$code];
            }
            unset($feature['location_code']);
        }
        unset($feature);

        return response()->json(['geometry' => $geometry->validate($plan, $locations->values()->all())]);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor?->active, 403);

        return $actor;
    }
}
