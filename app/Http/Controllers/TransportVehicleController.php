<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\TransportVehicle;
use App\Services\Audit\AuditLogService;
use App\Support\VehicleType;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class TransportVehicleController extends Controller
{
    public function index(Request $request): View
    {
        $this->office($request);

        return view('dispatch-manifests.vehicles', [
            'vehicles' => TransportVehicle::query()->orderByDesc('active')->orderBy('plate')->paginate(20),
            'vehicle' => new TransportVehicle(['active' => true, 'vehicle_type' => 'rigid', 'monge' => false]),
            'history' => collect(),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function edit(Request $request, TransportVehicle $vehicle): View
    {
        $this->office($request);

        return view('dispatch-manifests.vehicles', [
            'vehicles' => null,
            'vehicle' => $vehicle,
            'history' => AuditLog::query()->where('auditable_type', $vehicle->getMorphClass())
                ->where('auditable_id', $vehicle->id)->latest('id')->paginate(15),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function store(Request $request, AuditLogService $audit): RedirectResponse
    {
        return $this->save($request, new TransportVehicle, $audit);
    }

    public function update(Request $request, TransportVehicle $vehicle, AuditLogService $audit): RedirectResponse
    {
        return $this->save($request, $vehicle, $audit);
    }

    private function save(Request $request, TransportVehicle $vehicle, AuditLogService $audit): RedirectResponse
    {
        $this->office($request);
        $request->merge(['plate' => strtoupper(preg_replace('/\s+/', '', $request->string('plate')->toString()))]);
        $data = $request->validate([
            'plate' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', Rule::unique('transport_vehicles')->ignore($vehicle)],
            'vehicle_type' => ['required', Rule::in(array_keys(VehicleType::OPTIONS))],
            'owner_name' => ['required', 'string', 'max:180'],
            'owner_tax_id' => ['nullable', 'string', 'max:30'],
            'monge' => ['required', 'boolean'],
            'pallet_capacity' => ['nullable', 'integer', 'between:1,65535'],
            'payload_kg' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $vehicle, $audit, $data): void {
            if ($vehicle->exists) {
                $vehicle = TransportVehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            }
            $previous = $vehicle->only(array_keys($data));
            $vehicle->fill($data)->save();
            $audit->record(
                'transport_vehicle_saved', 'transport', 'Ficha de vehículo guardada.',
                auditable: $vehicle, user: $request->user(),
                oldValues: $previous, newValues: $vehicle->only(array_keys($data)),
            );
        }, 3);

        return to_route('transport-vehicles.index')->with('status', 'Vehículo guardado. Los documentos emitidos conservan sus datos.');
    }

    private function office(Request $request): void
    {
        abort_unless($request->user()?->active && $request->user()->client_id === null, 403);
    }
}
