<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLocationCapacityRequest;
use App\Models\Client;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\LocationEligibility;
use App\Services\Locations\Eligibility\LocationMeasures;
use App\Services\Locations\LocationCatalogService;
use App\Services\Locations\LocationManagementSelection;
use App\Services\WarehouseVisual\DesignerLocationCapacity;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class LocationCapacityController extends Controller
{
    public function __construct(private readonly LocationAccreditation $accreditation) {}

    public function edit(Request $request, Location $location, LocationCatalogService $catalog, LocationEligibility $eligibility): View|Response
    {
        if ($request->query('ficha') !== 'almacen') {
            abort_unless($request->user()->canManageWarehouseStructures(), 403);
        }

        abort_if($location->retired(), 404);
        $location->loadMissing('warehouse');
        abort_unless($this->accreditation->canConfigure($request->user(), $location->warehouse), 404);

        $setting = $this->accreditation->settings($location);
        $facts = $setting?->facts ?? [];
        $profileAccredited = collect(LocationAccreditation::FIELDS)->keys()->every(
            fn (string $field): bool => in_array($facts[$field]['status'] ?? null, ['accredited', 'not_applicable'], true),
        ) && collect(LocationAccreditation::MEASURES)->keys()->contains(
            fn (string $field): bool => ($facts[$field]['status'] ?? null) === 'accredited',
        );

        $data = [
            'location' => $location,
            'locationLabel' => $location->fullDisplayLabel(),
            'setting' => $setting,
            'types' => $catalog->typeOptions(),
            'profileAccredited' => $profileAccredited,
        ];

        if ($request->query('ficha') === 'almacen') {
            return response()->view('locations.capacity-sheet', $data)
                ->header('Cache-Control', 'private, no-store');
        }

        $preview = null;
        $input = [];
        if ($request->has('preview')) {
            $input = $request->validate([
                'client' => ['required', 'integer', 'min:1'],
                'type' => ['required', Rule::in(array_keys($catalog->typeOptions()))],
                'family' => ['nullable', 'string', 'max:80'],
                'load' => ['nullable', 'array:'.implode(',', array_keys(LocationAccreditation::MEASURES))],
                'load.*' => ['nullable', 'integer', 'min:0', 'max:9007199254740991'],
                'occupied' => ['nullable', 'array:'.implode(',', array_keys(LocationAccreditation::MEASURES))],
                'occupied.*' => ['nullable', 'integer', 'min:0', 'max:9007199254740991'],
                'length' => ['nullable', 'integer', 'min:1'],
                'width' => ['nullable', 'integer', 'min:1'],
                'height' => ['nullable', 'integer', 'min:1'],
                'orientation' => ['nullable', Rule::in(array_keys(LocationAccreditation::ORIENTATIONS))],
            ]);

            $amounts = static fn (array $values): array => array_map(static fn ($value) => $value === null ? null : (int) $value, $values);
            $load = new LocationMeasures(
                $amounts($input['load'] ?? []),
                isset($input['length']) ? (int) $input['length'] : null,
                isset($input['width']) ? (int) $input['width'] : null,
                isset($input['height']) ? (int) $input['height'] : null,
                $input['orientation'] ?? null,
            );
            $preview = $eligibility->proposals(
                (int) $input['client'], $location->warehouse_id, [$location->id], [$input['type']],
                $input['family'] ?? null, $load,
                $this->accreditation->reader(fn () => new LocationMeasures($amounts($input['occupied'] ?? []))),
            )[$location->id];
        }

        return view('locations.capacity', $data + [
            'preview' => $preview,
            'previewInput' => $input,
            'catalogContext' => $this->catalogContext($request),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function update(UpdateLocationCapacityRequest $request, Location $location, LocationCapacityLock $lock, AuditLogService $audit): RedirectResponse
    {
        $facts = $request->facts();
        $version = $request->integer('version');
        $actor = $request->user();
        abort_unless($actor->canManageWarehouseStructures(), 403);

        $location->getConnection()->transaction(function () use ($location, $lock, $audit, $facts, $version, $actor): void {
            $warehouse = Warehouse::query()->whereKey($location->warehouse_id)->sharedLock()->first();
            abort_unless($warehouse && $this->accreditation->canConfigure($actor, $warehouse, lock: true), 404);

            $current = $lock->acquire([$location->id], $warehouse->id)->first();
            abort_unless($current, 404);

            $setting = $this->accreditation->settings($current, true);
            if (($setting?->version ?? 0) !== $version) {
                throw ValidationException::withMessages(['version' => 'Otro usuario cambió la configuración. Abre de nuevo la ficha antes de guardar.']);
            }

            $clients = $facts['clients']['value'] ?? null;
            if ($clients !== null) {
                $warehouseClient = $warehouse->client_id;
                if (($warehouseClient !== null && $clients !== [(int) $warehouseClient])
                    || Client::query()->whereKey($clients)->where('active', true)->count() !== count($clients)) {
                    throw ValidationException::withMessages(['facts.clients.value' => 'Seleccione clientes activos y compatibles con la nave.']);
                }
            }

            $old = $setting?->facts ?? [];
            $new = $this->accreditation->attribute($facts, $old, $actor);
            foreach (['type', 'logistic_units', 'designer_geometry'] as $field) {
                if (($old[$field]['source'] ?? null) === DesignerLocationCapacity::SOURCE) {
                    $new[$field] = $old[$field];
                }
            }
            if (Arr::sortRecursive($new) === Arr::sortRecursive($old)) {
                return;
            }

            $setting ??= new LocationCapacitySetting(['location_id' => $location->id]);
            $setting->fill(['facts' => $new, 'version' => $version + 1])->save();
            $audit->record(
                'location_capacity_updated', 'locations', 'Configuración de capacidad de ubicación actualizada.',
                auditable: $current, user: $actor, clientId: $warehouse->client_id,
                oldValues: $old, newValues: $new,
                metadata: ['warehouse_id' => $current->warehouse_id, 'version' => $setting->version],
            );
        }, 3);

        $catalog = $this->catalogContext($request);

        return to_route('locations.capacity.edit', [$location] + ($catalog === [] ? [] : ['catalog' => $catalog]))
            ->with('status', 'Acreditaciones guardadas.');
    }

    private function catalogContext(Request $request): array
    {
        return collect((array) $request->input('catalog', []))
            ->only([...LocationManagementSelection::FILTER_FIELDS, 'page'])
            ->filter(fn ($value): bool => is_scalar($value))
            ->map(fn ($value): string => mb_substr((string) $value, 0, 100))
            ->all();
    }
}
