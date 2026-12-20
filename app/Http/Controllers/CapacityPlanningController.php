<?php

namespace App\Http\Controllers;

use App\Models\CapacityScenario;
use App\Models\Client;
use App\Models\Item;
use App\Models\User;
use App\Models\WarehousePlanRevision;
use App\Services\CapacityPlanning\CapacityCalibration;
use App\Services\CapacityPlanning\CapacityProjection;
use App\Services\CapacityPlanning\ObservedOperations;
use App\Services\CapacityPlanning\WarehouseCapacity;
use App\Services\Logistics\ClientLogisticsProfile;
use App\Services\WarehouseVisual\VisualAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CapacityPlanningController extends Controller
{
    public function __construct(
        private readonly VisualAccess $access,
        private readonly ClientLogisticsProfile $profiles,
    ) {}

    public function index(Request $request): View
    {
        $actor = $this->actor($request);
        $warehouses = $this->warehouses($actor)->orderBy('name')->get(['id', 'name', 'code', 'client_id']);
        $plans = WarehousePlanRevision::query()->whereIn('warehouse_id', $warehouses->modelKeys())->orderByDesc('version')
            ->get(['id', 'warehouse_id', 'scenario', 'version'])->groupBy('warehouse_id')
            ->map(fn ($versions) => $versions->unique('scenario')->sortBy('scenario'));
        $clients = $this->clients($actor)->orderBy('name')->get(['id', 'name']);
        $scenarios = CapacityScenario::query()->where('created_by', $actor->id)->latest('id')->limit(30)
            ->get(['id', 'name', 'created_at']);

        return view('capacity-planning.index', compact('warehouses', 'plans', 'clients', 'scenarios'));
    }

    public function items(Request $request, int $client): array
    {
        $owner = $this->clients($this->actor($request))->findOrFail($client);
        $filter = $request->validate(['sku' => 'nullable|string|max:100']);

        $items = Item::query()->where('client_id', $owner->id)->where('active', true)
            ->when(filled($filter['sku'] ?? null), fn (Builder $query) => $query->where('sku', $filter['sku']))
            ->orderBy('sku')->limit(100)->get();

        return [
            'client_mode' => $this->profiles->resolve($owner)['merchandise']['mode'],
            'items' => $items->map(function (Item $item) use ($owner): array {
                $profile = $this->profiles->resolve($owner, $item)['merchandise'];

                return $item->only(['id', 'sku', 'description']) + [
                    'mode' => $profile['mode'],
                    'units_per_pallet' => $profile['units_per_pallet'],
                ];
            }),
        ];
    }

    public function store(Request $request, WarehouseCapacity $capacity, CapacityProjection $engine, ObservedOperations $history): RedirectResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'client_id' => 'nullable|integer|min:1',
            'item_id' => 'nullable|integer|min:1',
            'mode' => 'required|in:pallets,units',
            'units_per_pallet' => 'required|integer|min:1|max:100000',
            'lots' => 'required|integer|min:1|max:128',
            'length_mm' => 'required|integer|min:1|max:30000',
            'width_mm' => 'required|integer|min:1|max:30000',
            'height_mm' => 'required|integer|min:1|max:30000',
            'weight_g' => 'nullable|integer|min:1|max:100000000',
            'orientation' => 'required|in:upright,flat',
            'location_type' => 'required|string|max:40',
            'family' => 'nullable|string|max:100',
            'zone' => 'nullable|string|max:100',
            'excluded_zone' => 'nullable|string|max:100',
            'allow_future_scope' => 'nullable|boolean',
            'mix_lots' => 'nullable|boolean',
            'initial' => 'required|integer|min:0|max:1000000',
            'receipts' => 'required|integer|min:0|max:1000000',
            'shipments' => 'required|integer|min:0|max:1000000',
            'starts_on' => 'required|date_format:Y-m-d',
            'days' => 'required|integer|min:1|max:60',
            'workers' => 'required|integer|min:1|max:250',
            'equipment' => 'required|integer|min:1|max:250',
            'shift_minutes' => 'required|integer|min:1|max:1440',
            'cutoff_minutes' => 'required|integer|min:1|max:1440|lte:shift_minutes',
            'unload_minutes' => 'required|numeric|min:0.1|max:600',
            'pick_minutes' => 'required|numeric|min:0.1|max:600',
            'speed_m_min' => 'required|numeric|min:1|max:300',
            'routes' => 'nullable|array|max:500',
            'routes.*' => 'array:metres,reference',
            'routes.*.metres' => 'nullable|numeric|min:0.1|max:100000|required_with:routes.*.reference',
            'routes.*.reference' => 'nullable|string|max:160|required_with:routes.*.metres',
            'warehouse_ids' => 'required|array|list|min:1|max:5',
            'warehouse_ids.*' => 'required|integer|min:1|distinct',
            'layouts' => 'nullable|array|max:500',
            'layouts.*' => 'nullable|integer|min:1',
        ]);
        $allowedIds = array_flip($data['warehouse_ids']);
        $data['layouts'] = array_intersect_key($data['layouts'] ?? [], $allowedIds);
        $data['routes'] = array_intersect_key($data['routes'] ?? [], $allowedIds);
        $data['allow_future_scope'] = $request->boolean('allow_future_scope');
        $data['mix_lots'] = $request->boolean('mix_lots');
        $data = $this->readProfile($actor, $data);
        $warehouses = $this->warehouses($actor)->whereKey($data['warehouse_ids'])->orderBy('id')->get();
        abort_unless($warehouses->count() === count($data['warehouse_ids']), 404);

        $scenario = DB::transaction(function () use ($warehouses, $data, $actor, $capacity, $engine, $history): CapacityScenario {
            $projection = [];
            foreach ($warehouses as $warehouse) {
                $requested = $data['layouts'][$warehouse->id] ?? null;
                $plans = WarehousePlanRevision::query()->where('warehouse_id', $warehouse->id);
                $plan = $requested === null
                    ? $plans->where('scenario', '')->latest('version')->first()
                    : $plans->findOrFail($requested);
                $route = $data['routes'][$warehouse->id] ?? [];
                $siteInputs = $data + ['route_m' => $route['metres'] ?? null, 'route_reference' => $route['reference'] ?? null];
                $site = $engine->project($siteInputs, $capacity->snapshot($warehouse), $warehouse->client_id, $plan?->only(['scenario', 'version', 'geometry']));
                $projection[] = $site + ['name' => $warehouse->name, 'route' => $route, 'history' => $history->compare($warehouse, $data)];
            }

            return CapacityScenario::query()->create([
                'created_by' => $actor->id,
                'name' => $data['name'],
                'assumptions' => $data,
                'projection' => $projection,
            ]);
        }, 3);

        return redirect()->route('capacity-planning.show', $scenario);
    }

    public function show(Request $request, int $scenario): View
    {
        $actor = $this->actor($request);
        $record = $this->scenario($actor, $scenario);
        $compareId = $request->validate(['compare' => 'nullable|integer|min:1'])['compare'] ?? null;
        $compare = $compareId ? $this->scenario($actor, (int) $compareId) : null;
        $history = CapacityScenario::query()->where('created_by', $actor->id)->whereKeyNot($scenario)
            ->latest('id')->limit(30)->get(['id', 'name', 'created_at']);

        return view('capacity-planning.show', ['scenario' => $record, 'compare' => $compare, 'history' => $history]);
    }

    public function calibrationTemplate(Request $request, int $scenario, int $warehouse): StreamedResponse
    {
        $record = $this->scenario($this->actor($request), $scenario);
        $site = $this->calibrationSite($record, $warehouse);

        return response()->streamDownload(function () use ($record, $site): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, CapacityCalibration::HEADER, separator: ';', escape: '');
            foreach ($site['days'] as $day) {
                fputcsv($file, [$record->id, $site['warehouse_id'], $day['date'], '', '', ''], separator: ';', escape: '');
            }
            fclose($file);
        }, "calibracion-$scenario-$warehouse.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function calibrate(Request $request, int $scenario, int $warehouse, CapacityCalibration $calibration): View
    {
        $record = $this->scenario($this->actor($request), $scenario);
        $site = $this->calibrationSite($record, $warehouse);
        $validated = $request->validate([
            'sample' => 'required|file|max:128',
            'source' => 'required|in:synthetic,observed',
        ]);
        $file = fopen($validated['sample']->getPathname(), 'r');
        abort_if($file === false, 422, 'No se pudo leer la muestra CSV.');
        try {
            $report = $calibration->compare($record, $site, $file, $validated['source']);
        } finally {
            fclose($file);
        }

        return view('capacity-planning.calibration', ['scenario' => $record, 'site' => $site, 'report' => $report]);
    }

    private function calibrationSite(CapacityScenario $record, int $warehouse): array
    {
        $site = collect($record->projection)->firstWhere('warehouse_id', $warehouse);
        abort_if($site === null, 404);

        return $site;
    }

    private function scenario(User $actor, int $id): CapacityScenario
    {
        $scenario = CapacityScenario::query()->where('created_by', $actor->id)->findOrFail($id);
        $data = $scenario->assumptions;
        abort_unless($this->warehouses($actor)->whereKey($data['warehouse_ids'])->count() === count($data['warehouse_ids']), 404);
        if (! empty($data['client_id'])) {
            abort_unless($this->clients($actor)->whereKey($data['client_id'])->exists(), 404);
        }

        return $scenario;
    }

    private function readProfile(User $actor, array $data): array
    {
        $data['profile_source'] = 'scenario';
        $data['equivalence_source'] = 'scenario';
        if (! empty($data['item_id']) && empty($data['client_id'])) {
            throw ValidationException::withMessages(['item_id' => 'Selecciona primero el cliente del artículo.']);
        }
        if (empty($data['client_id'])) {
            return $data;
        }

        $client = $this->clients($actor)->findOrFail($data['client_id']);
        $data['client_name'] = $client->name;
        $item = empty($data['item_id']) ? null : Item::query()->where('client_id', $client->id)->where('active', true)->findOrFail($data['item_id']);
        $profile = $this->profiles->resolve($client, $item);
        $merchandise = $profile['merchandise'];
        $mode = $merchandise['mode'];
        if ($mode !== 'units_and_pallets' && $mode !== $data['mode']) {
            throw ValidationException::withMessages(['mode' => 'El modo de entrada debe coincidir con el perfil logístico del WMS.']);
        }
        $data['profile_source'] = $merchandise['source'] === 'item' ? 'wms_item' : 'wms_client';
        $data['logistics_profile'] = [
            'schema_version' => $profile['schema_version'],
            'version' => $profile['version'],
            'sources' => $profile['sources'],
            'article_measurements' => $merchandise['article_measurements'],
            'presentations' => $merchandise['presentations'],
            'rotation_policy' => $profile['traceability']['rotation_policy'],
        ];
        if ($item !== null) {
            $data['item_sku'] = $item->sku;
        }
        if ($merchandise['units_per_pallet'] > 0) {
            $data['units_per_pallet'] = $merchandise['units_per_pallet'];
            $data['equivalence_source'] = 'wms_item';
        }

        return $data;
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor?->active, 403);

        return $actor;
    }

    private function warehouses(User $actor): Builder
    {
        return $this->access->warehouses($actor)->when(! $this->access->unrestricted($actor),
            fn (Builder $query) => $query->whereNotNull('client_id'));
    }

    private function clients(User $actor): Builder
    {
        return Client::query()->where('active', true)
            ->when(! $this->access->unrestricted($actor), fn (Builder $query) => $query->whereIn('id', $this->warehouses($actor)->select('client_id')));
    }
}
