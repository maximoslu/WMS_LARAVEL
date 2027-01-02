<?php

namespace App\Services\GoodsDispatches;

use App\Models\DispatchManifest;
use App\Models\DispatchManifestShipment;
use App\Models\DispatchManifestUnit;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\PdaDevice;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Deca\DispatchDecaService;
use App\Services\Integrations\IntegrationEvents;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\TransportMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DispatchManifestWorkflow
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly ManifestLoadSource $source,
        private readonly AuditLogService $audit,
    ) {}

    public function assign(DispatchManifest $manifest, int $dispatchId, User $actor, ?string $weightKg = null): void
    {
        DB::transaction(function () use ($manifest, $dispatchId, $actor, $weightKg): void {
            $dispatch = GoodsDispatch::query()->where('client_id', $manifest->client_id)->lockForUpdate()->findOrFail($dispatchId);
            $manifest = $this->lock($manifest, $actor);
            $assignment = DispatchManifestShipment::query()->where('goods_dispatch_id', $dispatchId)->lockForUpdate()->first();
            if ($assignment?->dispatch_manifest_id === $manifest->id) {
                return;
            }
            if ($assignment !== null || $manifest->signed_at !== null
                || $dispatch->status !== GoodsDispatch::STATUS_PREPARING || $dispatch->hasStockApplied()
                || $dispatch->deca_document_id !== null) {
                $this->invalid('dispatch', 'La salida preparada debe estar libre y el manifiesto sin firmar.');
            }

            $units = $this->source->units($dispatch, $manifest->warehouse_id, lock: true);
            if (DispatchManifestUnit::query()->whereIn('code', array_column($units, 'code'))->lockForUpdate()->first()) {
                $this->invalid('dispatch', 'Una unidad de la salida ya pertenece a un manifiesto.');
            }

            $service = $manifest->transportService;
            $transport = TransportMode::data($service->mode, [
                ...($dispatch->transport_data ?? []),
                'tractor_plate' => $manifest->vehicle_plate,
                'trailer_plate' => $manifest->trailer_plate,
                'carrier_name' => $service->carrier_name,
                'carrier_tax_id' => $service->carrier_tax_id,
                'articulated' => $manifest->vehicle_type === 'trailer',
                'special_authorization' => $dispatch->transport_data['special_authorization'] ?? false,
                'transport_date' => $manifest->departure_date->toDateString(),
                'weight_kg' => $weightKg ?? ($dispatch->transport_data['weight_kg'] ?? null),
            ], $manifest->vehicle_type, true);
            if (config('deca.dispatch.enabled')) {
                app(DispatchDecaService::class)->validate($transport, true);
            }

            $assignment = $manifest->shipments()->create([
                'goods_dispatch_id' => $dispatch->id,
                'assigned_by' => $actor->id,
                'previous_transport' => $dispatch->only('transport_mode', 'transport_data', 'vehicle_type', 'camion_propio'),
            ]);
            $assignment->units()->createMany($units);
            $dispatch->update([
                'transport_mode' => $service->mode,
                'vehicle_type' => $manifest->vehicle_type,
                'camion_propio' => TransportMode::own($service->mode),
                'transport_data' => $transport,
            ]);
            $this->record('assigned', 'Salida asignada al manifiesto.', $manifest, $dispatch, $actor);
        }, 3);
    }

    public function unassign(DispatchManifest $manifest, int $dispatchId, User $actor): void
    {
        DB::transaction(function () use ($manifest, $dispatchId, $actor): void {
            $dispatch = GoodsDispatch::query()->where('client_id', $manifest->client_id)->lockForUpdate()->findOrFail($dispatchId);
            $manifest = $this->lock($manifest, $actor);
            $assignment = $manifest->shipments()->where('goods_dispatch_id', $dispatchId)->firstOrFail();
            if ($manifest->signed_at !== null || $assignment->units()->whereNotNull('verified_at')->exists()) {
                $this->invalid('dispatch', 'La salida tiene lecturas o firma registradas y requiere conciliación.');
            }

            $dispatch->update($assignment->previous_transport);
            $assignment->delete();
            $this->record('unassigned', 'Salida retirada de un manifiesto antes de cargar.', $manifest, $dispatch, $actor);
        }, 3);
    }

    public function reassign(DispatchManifest $origin, int $destinationId, int $dispatchId, array $codes, string $reason, User $actor): void
    {
        DB::transaction(function () use ($origin, $destinationId, $dispatchId, $codes, $reason, $actor): void {
            $dispatch = GoodsDispatch::query()->where('client_id', $origin->client_id)->lockForUpdate()->findOrFail($dispatchId);
            abort_unless($this->access->allows($actor, $origin->client_id, $origin->warehouse_id, lock: true), 404);
            $manifests = DispatchManifest::query()->where('client_id', $origin->client_id)->where('warehouse_id', $origin->warehouse_id)
                ->whereKey([$origin->id, $destinationId])->orderBy('id')->lockForUpdate()->get();
            $target = $manifests->find($destinationId);
            abort_unless($manifests->count() === 2, 404);
            $origin = $manifests->find($origin->id);
            $shipment = $origin->shipments()->where('goods_dispatch_id', $dispatchId)->lockForUpdate()->firstOrFail();
            if ($origin->signed_at !== null || $target->signed_at !== null || $dispatch->sent_at !== null
                || $dispatch->hasStockApplied() || $dispatch->deca_document_id !== null) {
                $this->invalid('destination_id', 'La reasignación requiere dos manifiestos abiertos y una salida sin expedir.');
            }
            $readings = $shipment->units()->whereNotNull('verified_at')->orderBy('code')->get();
            $codes = array_map(ManifestLoadSource::scanCode(...), $codes);
            sort($codes);
            if ($codes !== $readings->pluck('code')->all()) {
                $this->invalid('reconciled_codes', 'Coteja todos los bultos leídos que se han descargado del vehículo de origen.');
            }

            $shipment->units()->update(['verified_at' => null, 'verified_by' => null, 'pda_device_id' => null]);
            $this->unassign($origin, $dispatchId, $actor);
            $this->assign($target, $dispatchId, $actor, isset($dispatch->transport_data['weight_kg']) ? (string) $dispatch->transport_data['weight_kg'] : null);
            $this->audit->record('dispatch_manifest_reassigned', 'goods_dispatches', 'Vehículo de salida reasignado tras conciliación.',
                auditable: $target, subject: $dispatch, user: $actor, clientId: $origin->client_id,
                metadata: ['origin' => $origin->id, 'destination' => $target->id, 'reason' => $reason,
                    'verified_readings' => $readings->map(fn (DispatchManifestUnit $unit) => [
                        ...$unit->only(['code', 'verified_by', 'pda_device_id']),
                        'verified_at' => $unit->verified_at->toIso8601String(),
                    ])->all()]);
        }, 3);
    }

    public function scan(DispatchManifest $manifest, string $input, User $actor, PdaDevice $device): string
    {
        return DB::transaction(function () use ($manifest, $input, $actor, $device): string {
            $manifest = $this->lock($manifest, $actor);
            $code = ManifestLoadSource::scanCode($input);
            $unit = $manifest->units()->where('dispatch_manifest_units.code', $code)->first();
            if ($unit === null) {
                $otherVehicle = DispatchManifestUnit::query()->where('code', $code)->whereHas('shipment.manifest', fn ($query) => $query
                    ->where('client_id', $manifest->client_id)->where('warehouse_id', $manifest->warehouse_id))->exists();
                $this->invalid('code', $otherVehicle ? 'El bulto corresponde a otro vehículo.' : 'El código no pertenece a este manifiesto.');
            }
            if ($unit->verified_at !== null) {
                return 'Lectura ya registrada. El total no cambia.';
            }
            if ($manifest->signed_at !== null) {
                $this->invalid('code', 'La carga ya está firmada.');
            }

            $unit->update(['verified_at' => now(), 'verified_by' => $actor->id, 'pda_device_id' => $device->id]);
            $this->audit->record(
                'dispatch_manifest_unit_scanned', 'goods_dispatches', 'Bulto verificado en la carga mediante PDA.',
                auditable: $manifest, subject: $unit->shipment->dispatch, user: $actor, clientId: $manifest->client_id,
                oldValues: ['status' => 'Pendiente de lectura'],
                newValues: ['status' => 'Verificado', 'quantity_units' => $unit->quantity_units],
                metadata: ['warehouse_id' => $manifest->warehouse_id, 'vehicle_plate' => $manifest->vehicle_plate, 'logistic_unit_code' => $unit->code],
                source: 'pda',
            );

            return 'Lectura registrada.';
        }, 3);
    }

    public function sign(DispatchManifest $manifest, string $name, User $actor, string $source = 'web'): void
    {
        DB::transaction(function () use ($manifest, $name, $actor, $source): void {
            $manifest = $this->lock($manifest, $actor);
            if ($manifest->signed_at !== null) {
                if ($manifest->signed_name !== $name) {
                    $this->invalid('signed_name', 'El manifiesto ya tiene una firma registrada.');
                }

                return;
            }
            if (! $manifest->units()->exists() || $manifest->units()->whereNull('dispatch_manifest_units.verified_at')->exists()) {
                $this->invalid('signed_name', 'Lee todos los bultos del manifiesto antes de firmar.');
            }

            $manifest->update(['signed_name' => $name, 'signed_by' => $actor->id, 'signed_at' => now()]);
            $this->record('signed', 'Carga verificada y firmada para el vehículo.', $manifest, null, $actor, $source);
        }, 3);
    }

    public function deliver(DispatchManifest $manifest, int $dispatchId, string $name, User $actor): void
    {
        DB::transaction(function () use ($manifest, $dispatchId, $name, $actor): void {
            $dispatch = GoodsDispatch::query()->where('client_id', $manifest->client_id)->lockForUpdate()->findOrFail($dispatchId);
            $manifest = $this->lock($manifest, $actor);
            $shipment = $manifest->shipments()->where('goods_dispatch_id', $dispatchId)->lockForUpdate()->firstOrFail();
            $this->saveDelivery($shipment, $dispatch, $name, $actor, 'web');
        }, 3);
    }

    public function assignCarrier(DispatchManifest $manifest, int $dispatchId, int $carrierId, User $actor): void
    {
        DB::transaction(function () use ($manifest, $dispatchId, $carrierId, $actor): void {
            $manifest = $this->lock($manifest, $actor);
            $shipment = $manifest->shipments()->where('goods_dispatch_id', $dispatchId)->lockForUpdate()->firstOrFail();
            $carrier = User::query()->with('role')->findOrFail($carrierId);
            abort_unless($carrier->hasRole(Role::ALMACEN) && $this->access->allows($carrier, $manifest->client_id, $manifest->warehouse_id), 404);
            if ($shipment->carrier_user_id === $carrier->id) {
                return;
            }
            if ($shipment->delivered_at !== null) {
                $this->invalid('carrier_user_id', 'La entrega ya está firmada.');
            }
            $shipment->forceFill(['carrier_user_id' => $carrier->id])->save();
            $this->audit->record('dispatch_manifest_carrier_assigned', 'goods_dispatches', 'Transportista asignado.',
                auditable: $manifest, subject: $shipment->dispatch, user: $actor, clientId: $manifest->client_id,
                metadata: ['carrier_user_id' => $carrier->id]);
        }, 3);
    }

    public function carrierDelivery(int $id, User $actor, string $name): void
    {
        DB::transaction(function () use ($id, $actor, $name): void {
            $shipment = $this->carrierShipment($id, $actor);
            $this->saveDelivery($shipment, $shipment->dispatch, $name, $actor, 'carrier');
        }, 3);
    }

    public function carrierIncident(int $id, User $actor, array $data): void
    {
        DB::transaction(function () use ($id, $actor, $data): void {
            $shipment = $this->carrierShipment($id, $actor);
            $key = strtolower($data['operation_key']);
            $existing = $shipment->incidents()->where('operation_key', $key)->first();
            if ($existing !== null) {
                abort_unless($existing->reported_by === $actor->id && $existing->category === $data['category']
                    && $existing->details === $data['details'], 409);

                return;
            }
            if ($shipment->delivered_at !== null) {
                $this->invalid('details', 'La entrega ya está cerrada.');
            }
            $shipment->incidents()->create(array_replace($data, ['operation_key' => $key, 'reported_by' => $actor->id]));
        }, 3);
    }

    private function carrierShipment(int $id, User $actor): DispatchManifestShipment
    {
        $shipment = DispatchManifestShipment::query()->where('carrier_user_id', $actor->id)->lockForUpdate()->findOrFail($id);
        $manifest = $shipment->manifest;
        abort_unless($actor->hasRole(Role::ALMACEN) && $shipment->dispatch->sent_at !== null
            && $this->access->allows($actor, $manifest->client_id, $manifest->warehouse_id), 404);

        return $shipment;
    }

    private function saveDelivery(DispatchManifestShipment $shipment, GoodsDispatch $dispatch, string $name, User $actor, string $source): void
    {
        if ($shipment->delivered_at !== null && $shipment->delivered_to === $name) {
            return;
        }
        if ($shipment->delivered_at !== null || $dispatch->sent_at === null) {
            $this->invalid('delivered_to', 'La entrega requiere una salida expedida y un único acuse.');
        }

        $shipment->update(['delivered_at' => now(), 'delivered_to' => $name, 'delivered_by' => $actor->id]);
        $this->record('delivered', 'Recepción de la expedición registrada.', $shipment->manifest, $dispatch, $actor, $source);
        app(IntegrationEvents::class)->recordShipmentChange($dispatch, $shipment->delivered_at->toISOString());
    }

    // Existing loading and shipping take the dispatch row lock before these checks.
    public function guardPreparationChange(GoodsDispatch $dispatch): void
    {
        if (DispatchManifestShipment::query()->where('goods_dispatch_id', $dispatch->id)->lockForUpdate()->first()) {
            $this->invalid('dispatch', 'La preparación está asignada a un manifiesto. Retírala antes de editar el albarán.');
        }
    }

    public function guardDeparture(GoodsDispatch $dispatch, ?int $expectedManifest = null): void
    {
        $shipment = DispatchManifestShipment::query()->where('goods_dispatch_id', $dispatch->id)->lockForUpdate()->first();
        if ($expectedManifest !== null && $shipment?->dispatch_manifest_id !== $expectedManifest) {
            $this->invalid('status', 'La salida ya no pertenece al manifiesto seleccionado.');
        }
        if ($shipment === null) {
            if (GuidedPickingRun::query()->where('goods_dispatch_id', $dispatch->id)->exists()) {
                $this->invalid('status', 'El albarán de picking requiere un manifiesto de carga firmado.');
            }

            return;
        }
        $manifest = DispatchManifest::query()->lockForUpdate()->findOrFail($shipment->dispatch_manifest_id);
        if ($manifest->signed_at === null) {
            $this->invalid('status', 'La carga del manifiesto debe verificarse y firmarse antes de expedir.');
        }
        $transport = $dispatch->transport_data ?? [];
        $service = $manifest->transportService;
        if ($dispatch->transport_mode !== $service->mode
            || $dispatch->vehicle_type !== $manifest->vehicle_type
            || ($transport['tractor_plate'] ?? null) !== $manifest->vehicle_plate
            || ($transport['trailer_plate'] ?? null) !== $manifest->trailer_plate
            || ($transport['transport_date'] ?? null) !== $manifest->departure_date->toDateString()
            || ($transport['carrier_name'] ?? null) !== $service->carrier_name
            || ($transport['carrier_tax_id'] ?? null) !== ($service->carrier_tax_id === null ? null : mb_strtoupper($service->carrier_tax_id))) {
            $this->invalid('status', 'El transporte del albarán debe coincidir con el manifiesto firmado.');
        }

        $units = $this->source->units($dispatch, $manifest->warehouse_id);
        $signed = $shipment->units()->orderBy('code')->get()->map(fn (DispatchManifestUnit $unit) => [
            'code' => $unit->code, 'kind' => $unit->kind, 'source_reference' => $unit->source_reference,
            'quantity_units' => (int) $unit->quantity_units,
        ])->all();
        if ($units !== $signed) {
            $this->invalid('status', 'La preparación ya no coincide con los bultos verificados.');
        }
    }

    private function lock(DispatchManifest $manifest, User $actor): DispatchManifest
    {
        abort_unless($this->access->allows($actor, $manifest->client_id, $manifest->warehouse_id, lock: true), 404);

        return DispatchManifest::query()->lockForUpdate()->findOrFail($manifest->id);
    }

    private function record(string $event, string $message, DispatchManifest $manifest, ?GoodsDispatch $dispatch, User $actor, string $source = 'web'): void
    {
        $this->audit->record('dispatch_manifest_'.$event, 'goods_dispatches', $message,
            auditable: $manifest, subject: $dispatch, user: $actor, clientId: $manifest->client_id,
            metadata: ['warehouse_id' => $manifest->warehouse_id, 'vehicle_plate' => $manifest->vehicle_plate], source: $source);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
