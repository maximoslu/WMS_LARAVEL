<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Jobs\ProcessGoodsDispatchStatusChangedJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\PdaDevice;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\Mobile\MobileDispatchDeparture;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\LogisticUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileDispatchLoadingLabFixture
{
    private readonly string $prefix;

    public function __construct(private readonly string $cohort, private readonly bool $departure = false)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.($departure ? '-DEP' : '-CAR');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $client = $this->client(create: $this->departure);
            if ($this->warehouses($client)->exists() || $this->dispatches($client)->exists() || config('deca.dispatch.enabled') !== false) {
                throw new RuntimeException('La carga requiere una cohorte nueva con DECA deshabilitado.');
            }
            $admin = $this->actor('administracion', Role::ADMINISTRACION);
            $rows = [];
            foreach (['A' => 'almacen', 'B' => 'almacen2'] as $side => $account) {
                $operator = $this->actor($account, Role::ALMACEN);
                $warehouse = Warehouse::query()->create([
                    'client_id' => $client->id, 'code' => $this->prefix.'-'.$side,
                    'name' => 'Nave de carga '.$this->prefix.' '.$side, 'active' => true,
                ]);
                $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
                foreach ([$admin, $operator] as $actor) {
                    OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
                }
                $service = DispatchTransportService::query()->create($scope + [
                    'mode' => 'subcontracted', 'carrier_name' => 'Agencia ficticia', 'carrier_tax_id' => 'MOB-LAB',
                    'service' => 'Regional', 'zone' => 'Muelle sintético', 'timezone' => 'Europe/Madrid',
                    'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
                ]);
                $departure = today()->addDay()->toDateString();
                $manifest = DispatchManifest::query()->create($scope + [
                    'transport_service_id' => $service->id, 'departure_date' => $departure, 'cutoff_at' => $service->cutoffFor($departure),
                    'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB-'.substr($this->cohort, 2).'-'.$side, 'created_by' => $admin->id,
                ]);
                $rows[$side] = ['manifest' => $manifest, 'operator' => $operator, 'scope' => $scope];
            }

            if ($this->departure) {
                return $this->seedDeparture($client, $admin, $rows);
            }

            $manifest = $rows['A']['manifest'];
            $operator = $rows['A']['operator'];
            [, $verified] = $this->assign($manifest, $admin, $operator, 'A1');
            [$reference, $pending] = $this->assign($manifest, $admin, $operator, 'A2', peak: true);
            [, $other] = $this->assign($rows['B']['manifest'], $admin, $rows['B']['operator'], 'B1');
            app(PdaIdentity::class)->provision($admin, $rows['A']['scope'] + ['label' => $this->prefix]);
            $device = PdaDevice::query()->where('label', $this->prefix)->where('warehouse_id', $manifest->warehouse_id)->sole();
            app(DispatchManifestWorkflow::class)->scan($manifest, $verified, $operator, $device);

            return [
                'dispatchLoadingId' => (string) $manifest->id, 'dispatchLoadingOtherId' => (string) $rows['B']['manifest']->id,
                'dispatchLoadingVehicle' => $manifest->vehicle_plate, 'dispatchLoadingOtherVehicle' => $rows['B']['manifest']->vehicle_plate,
                'dispatchLoadingClientId' => (string) $client->id, 'dispatchLoadingWarehouseId' => (string) $manifest->warehouse_id,
                'dispatchLoadingOtherWarehouseId' => (string) $rows['B']['manifest']->warehouse_id,
                'dispatchLoadingReference' => $reference, 'dispatchLoadingVerifiedCode' => $verified,
                'dispatchLoadingPendingCode' => $pending, 'dispatchLoadingOtherCode' => $other,
                'dispatchLoadingAuditSha256' => $this->digest($this->snapshot($client)),
            ];
        }, 3);
    }

    public function audit(string $expected): array
    {
        $snapshot = $this->snapshot($this->client());
        $verified = $snapshot['units']->whereNotNull('verified_at');
        $pallet = $verified->first();
        $parcel = $snapshot['units']->firstWhere('kind', 'bulto');
        if (preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1 || ! hash_equals($expected, $this->digest($snapshot))
            || $snapshot['manifests']->count() !== 2 || $snapshot['manifests']->whereNotNull('signed_at')->isNotEmpty()
            || $snapshot['units']->count() !== 3 || $verified->count() !== 1
            || $pallet?->kind !== 'matricula' || (int) $pallet->quantity_units !== 10 || $pallet->verified_by === null || $pallet->pda_device_id === null
            || $parcel === null || (int) $parcel->quantity_units !== 5 || $parcel->verified_at !== null || $parcel->verified_by !== null || $parcel->pda_device_id !== null
            || $snapshot['devices']->count() !== 1 || $snapshot['pdaPins']->isNotEmpty() || $snapshot['pdaSessions']->isNotEmpty() || $snapshot['movements']->isNotEmpty()
            || $snapshot['dispatches']->contains(fn (GoodsDispatch $dispatch): bool => $dispatch->status !== GoodsDispatch::STATUS_PREPARING
                || $dispatch->sent_at !== null || $dispatch->hasStockApplied() || $dispatch->hasWarehouseStockApplied() || $dispatch->deca_document_id !== null)) {
            throw new RuntimeException('Cambió la cohorte sintética de carga durante las consultas.');
        }

        return ['dispatchLoadingManifests' => 2, 'dispatchLoadingUnits' => 3, 'dispatchLoadingPreviouslyVerified' => 1,
            'dispatchLoadingPendingParcels' => 1, 'dispatchLoadingPdaWrites' => 0, 'dispatchLoadingStockWrites' => 0, 'dispatchLoadingDepartures' => 0];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $client = $this->client();
            $warehouses = $this->warehouses($client)->orderBy('id')->lockForUpdate()->pluck('id');
            if ($warehouses->count() !== 2) {
                throw new RuntimeException('No coincide la identificación de las naves sintéticas de carga.');
            }
            $admin = $this->actor('administracion', Role::ADMINISTRACION);
            $deviceAdmin = $this->departure ? $this->actor('direccion', Role::SUPERADMIN) : $admin;
            $devices = PdaDevice::query()->where('client_id', $client->id)->whereIn('warehouse_id', $warehouses)
                ->where('label', $this->prefix)->whereNull('revoked_at')->orderBy('id')->get();
            foreach ($devices as $device) {
                app(PdaIdentity::class)->revokeDevice($deviceAdmin, $device->id);
            }
            $operators = [$admin->id, $this->actor('almacen', Role::ALMACEN)->id, $this->actor('almacen2', Role::ALMACEN)->id];
            if ($this->departure) {
                $peer = User::query()->where('email', $this->peerLogin())->sole();
                $operators[] = $peer->id;
                DB::table('mobile_sessions')->where('user_id', $peer->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
                $peer->update(['active' => false]);
            }
            $retired = OperationalTaskScope::query()->where('client_id', $client->id)->whereIn('warehouse_id', $warehouses)
                ->whereIn('user_id', $operators)->where('enabled', true)->update(['enabled' => false]);

            $result = ['dispatchLoadingScopesRetired' => $retired, 'dispatchLoadingDevicesRevoked' => $devices->count()];
            if ($this->departure) {
                $result['dispatchDepartureWarehousesRetired'] = Warehouse::query()->whereIn('id', $warehouses)->where('active', true)
                    ->update(['active' => false]);
                $result['dispatchDepartureClientArchived'] = $client->update(['active' => false]) && ! $client->active;
                $result['dispatchDeparturePeerRetired'] = ! $peer->active;
            }

            return $result;
        }, 3);
    }

    public function queueName(): string
    {
        return 'mobile-dispatch-departure-'.strtolower($this->cohort);
    }

    public function auditDeparture(array $baseline, bool $written): array
    {
        $client = $this->client();
        $dispatch = $this->dispatches($client)->where('dispatch_number', $this->prefix.'-A1')->sole();
        $snapshot = $this->departureSnapshot($client, $dispatch);
        $this->checkDeparture($snapshot === $baseline, 'huella.pareja_control_firma_lecturas_y_entregas');
        $expected = (int) $written;
        $order = $dispatch->merchandiseRequest;
        $batch = $dispatch->lines()->sole()->allocations()->sole()->stockPallet;
        $this->checkDeparture($dispatch->status === ($written ? GoodsDispatch::STATUS_SENT : GoodsDispatch::STATUS_PREPARING)
            && ($dispatch->sent_at !== null) === $written && $dispatch->hasStockApplied() === $written
            && $dispatch->hasWarehouseStockApplied() === $written && $dispatch->deca_document_id === null
            && $dispatch->delivery_note_sent_at === null && $batch->quantity_units === ($written ? 20 : 30)
            && $order->status === ($written ? MerchandiseRequest::STATUS_PARTIALLY_FULFILLED : MerchandiseRequest::STATUS_PREPARING)
            && $order->remainder_closed_at === null && ($order->shipped_at !== null) === $written, 'salida.inventario_y_resto_pendiente');
        $moves = InventoryMovement::query()->where('client_id', $client->id)->get();
        $events = AuditLog::query()->where('client_id', $client->id)->where('event', 'goods_dispatch_status_changed')->get();
        $receipts = DB::table('mobile_operation_receipts')->where('client_id', $client->id)->get();
        $this->checkDeparture($moves->count() === $expected && $events->count() === $expected
            && $receipts->count() === $expected, 'escrituras.unicas');
        if ($written) {
            $move = $moves->sole();
            $event = $events->sole();
            $receipt = $receipts->sole();
            $manifest = $dispatch->manifestShipment->manifest;
            $adminId = $this->actor('administracion', Role::ADMINISTRACION)->id;
            $this->checkDeparture($receipt->operation === MobileDispatchDeparture::OPERATION && (int) $receipt->actor_id === $adminId
                && (int) $receipt->subject_id === $dispatch->id && (int) $receipt->warehouse_id === $manifest->warehouse_id
                && $receipt->completed_at !== null && $receipt->operation_key === $receipt->correlation_id
                && $receipt->correlation_id === $event->correlation_id && $event->correlation_id === $move->correlation_id
                && $event->source === 'mobile' && (int) $event->auditable_id === $dispatch->id
                && (int) $event->user_id === $adminId && $event->metadata['manifest_id'] === $manifest->id
                && $event->metadata['loaded_units'] === 10 && $event->metadata['dispatch_reference'] === $dispatch->dispatchNumber(),
                'acuse.vinculado_y_auditoria');
            $this->checkDeparture($move->movement_type === InventoryMovement::DISPATCH && $move->source_type === $dispatch->getMorphClass()
                && (int) $move->source_id === $dispatch->id && (int) $move->stock_pallet_id === $batch->id
                && (int) $move->from_warehouse_id === $manifest->warehouse_id
                && $move->units_delta === -10 && $move->units_before === 30 && $move->units_after === 20, 'movimiento.delta_exacto');
        }

        $jobs = $this->departureJobs($dispatch, lock: false);
        $this->checkDeparture(count($jobs) === 2 * $expected, 'cola.un_aviso_y_una_evaluacion');

        return [
            'dispatchDepartures' => $expected, 'dispatchDepartureReceipts' => $expected, 'dispatchDepartureUnitDelta' => -10 * $expected,
            'dispatchDepartureMovements' => $expected, 'dispatchDepartureJobsPending' => count($jobs),
            'dispatchDepartureJobsExecuted' => 0, 'dispatchDepartureSiblingIntact' => true,
        ];
    }

    public function retireDepartureJobs(): array
    {
        return DB::transaction(function (): array {
            $dispatch = $this->dispatches($this->client())->where('dispatch_number', $this->prefix.'-A1')->sole();
            $ids = $this->departureJobs($dispatch, lock: true);
            $deleted = DB::table('jobs')->where('queue', $this->queueName())->whereIn('id', $ids)
                ->where('attempts', 0)->whereNull('reserved_at')->delete();
            $this->checkDeparture(count($ids) === $deleted, 'cola.retirada_exacta');

            return ['dispatchDepartureJobsRetired' => $deleted];
        }, 3);
    }

    private function departureSnapshot(Client $client, GoodsDispatch $primary): array
    {
        $snapshot = $this->snapshot($client);
        $batchId = $primary->lines()->sole()->allocations()->sole()->stock_pallet_id;
        $primaryOrder = $primary->merchandiseRequest;
        $orders = $this->dispatches($client)->whereNotNull('merchandise_request_id')->pluck('merchandise_request_id');
        $snapshot['dispatches'] = $snapshot['dispatches']->where('id', '!=', $primary->id)->values();
        $snapshot['stock'] = $snapshot['stock']->where('id', '!=', $batchId)->values();
        $logisticIds = $snapshot['logistics']->where('stock_pallet_id', $batchId)->pluck('id');
        $snapshot['logistics'] = $snapshot['logistics']->whereNotIn('id', $logisticIds)->values();
        $snapshot['logisticsEvents'] = $snapshot['logisticsEvents']->whereNotIn('logistic_unit_id', $logisticIds)->values();
        $snapshot['audit'] = $snapshot['audit']->reject(fn ($row) => $row->event === 'goods_dispatch_status_changed'
            && $row->auditable_type === $primary->getMorphClass() && (int) $row->auditable_id === $primary->id)->values();
        unset($snapshot['movements']);
        $snapshot['orderLines'] = DB::table('merchandise_request_lines')->whereIn('merchandise_request_id', $orders)->orderBy('id')->get();
        $snapshot['controlOrder'] = DB::table('merchandise_requests')->whereIn('id', $orders)->where('id', '<>', $primaryOrder->id)->orderBy('id')->get();
        $snapshot['otherJobs'] = DB::table('jobs')->where('queue', '<>', $this->queueName())->orderBy('id')->get();
        $snapshot['deliveryAttempts'] = DB::table('notification_deliveries')->whereIn('source_id', $orders->merge($this->dispatches($client)->pluck('id')))
            ->orderBy('id')->get();
        $snapshot['integrationOperations'] = DB::table('integration_operations')->whereIn('connection_id',
            DB::table('integration_connections')->select('id')->where('client_id', $client->id))->orderBy('id')->get();

        return ['stable' => $this->digest($snapshot)];
    }

    private function departureJobs(GoodsDispatch $dispatch, bool $lock): array
    {
        $this->checkDeparture(MobileDispatchDeparture::enabled() && config('queue.connections.database.queue') === $this->queueName()
            && DB::table('failed_jobs')->where('queue', $this->queueName())->doesntExist(), 'cola.estanca');
        $jobs = DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $classes = [EvaluateStockAlertsJob::class, ProcessGoodsDispatchStatusChangedJob::class];
        $item = $dispatch->lines()->sole()->item_id;
        $seen = [];
        foreach ($jobs as $job) {
            $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
            $class = $payload['displayName'] ?? null;
            $this->checkDeparture(in_array($class, $classes, true) && ! isset($seen[$class]) && (int) $job->attempts === 0
                && $job->reserved_at === null && ($payload['data']['commandName'] ?? null) === $class, 'cola.tipo_unico_y_sin_ejecucion');
            $command = unserialize($payload['data']['command'], ['allowed_classes' => $classes]);
            $this->checkDeparture(
                ($command instanceof EvaluateStockAlertsJob && $command->clientId === $dispatch->client_id && $command->itemId === $item)
                || ($command instanceof ProcessGoodsDispatchStatusChangedJob && $command->goodsDispatchId === $dispatch->id
                    && $command->merchandiseRequestId === $dispatch->merchandise_request_id
                    && $command->previousRequestStatus === MerchandiseRequest::STATUS_PREPARING
                    && $command->currentStatus === MerchandiseRequest::STATUS_PARTIALLY_FULFILLED),
                'cola.cohorte_actor_y_estado',
            );
            $seen[$class] = $job->id;
        }

        return array_values($seen);
    }

    private function checkDeparture(bool $valid, string $test): void
    {
        if (! $valid) {
            throw new RuntimeException('Controles de expedición sintética: '.$test);
        }
    }

    private function seedDeparture(Client $client, User $admin, array $rows): array
    {
        $manifestWorkflow = app(DispatchManifestWorkflow::class);
        $dispatches = [];
        foreach ($rows as $side => ['manifest' => $manifest, 'operator' => $operator, 'scope' => $scope]) {
            [$reference, $code] = $this->assign($manifest, $admin, $operator, $side.'1');
            app(PdaIdentity::class)->provision($admin, $scope + ['label' => $this->prefix]);
            $device = PdaDevice::query()->where('label', $this->prefix)->where('warehouse_id', $manifest->warehouse_id)->sole();
            $manifestWorkflow->scan($manifest, $code, $operator, $device);
            $manifestWorkflow->sign($manifest, 'Firma sintética '.$side, $admin);
            $dispatches[$side] = $this->dispatches($client)->where('dispatch_number', $reference)->sole();
        }

        OperationalTaskScope::query()->where('user_id', $admin->id)->where($rows['B']['scope'])->update(['enabled' => false]);
        $peer = User::query()->create([
            'name' => 'Administración sintética de control de expedición', 'email' => $this->peerLogin(),
            'role_id' => $admin->role_id, 'active' => true, 'password' => $admin->getAuthPassword(), 'portal_permissions' => null,
        ]);
        OperationalTaskScope::query()->create($rows['A']['scope'] + ['user_id' => $peer->id, 'enabled' => true]);
        $primary = $dispatches['A'];
        $other = $dispatches['B'];
        $manifest = $rows['A']['manifest'];
        $baseline = $this->departureSnapshot($client, $primary);
        $this->auditDeparture($baseline, false);

        return [
            'dispatchId' => (string) $primary->id, 'reference' => $primary->dispatchNumber(),
            'clientId' => (string) $client->id, 'warehouseId' => (string) $manifest->warehouse_id,
            'manifestId' => (string) $manifest->id, 'loadedUnits' => 10,
            'departureDate' => $manifest->departure_date->toDateString(),
            'signedAt' => $manifest->fresh()->signed_at->utc()->toIso8601ZuluString(),
            'adminLogin' => $admin->email, 'controlLogin' => $rows['A']['operator']->email, 'otherAdminLogin' => $peer->email,
            'otherDispatchId' => (string) $other->id, 'otherReference' => $other->dispatchNumber(),
            'otherClientId' => (string) $client->id, 'otherWarehouseId' => (string) $rows['B']['manifest']->warehouse_id,
            'queue' => $this->queueName(), 'baseline' => $baseline,
        ];
    }

    private function assign(DispatchManifest $manifest, User $admin, User $actor, string $suffix, bool $peak = false): array
    {
        $reference = $this->prefix.'-'.$suffix;
        $item = Item::query()->create([
            'client_id' => $manifest->client_id, 'sku' => $reference, 'description' => 'Artículo sintético de carga',
            'units_per_pallet' => 10, 'active' => true, 'status' => Item::STATUS_ACTIVE,
        ]);
        $location = Location::query()->create(['warehouse_id' => $manifest->warehouse_id, 'code' => 'CARGA-'.$suffix, 'active' => true]);
        $batch = StockPallet::query()->create([
            'client_id' => $manifest->client_id, 'item_id' => $item->id, 'location_id' => $location->id, 'lot' => $reference,
            'units_per_pallet' => 10, 'quantity_units' => $peak ? 25 : 30, 'full_pallets' => $peak ? 2 : 3,
            'peak_1' => $peak ? 5 : 0, 'peaks_count' => $peak ? 1 : 0, 'status' => StockPallet::STATUS_AVAILABLE, 'active' => true,
        ]);
        $dispatch = GoodsDispatch::query()->create([
            'client_id' => $manifest->client_id, 'dispatch_number' => $reference, 'notes' => $this->prefix,
            'type' => GoodsDispatch::TYPE_MANUAL, 'status' => GoodsDispatch::STATUS_PREPARING, 'created_by' => $admin->id,
        ]);
        $line = $dispatch->lines()->create([
            'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'sku' => $item->sku, 'description' => $item->description,
            'lot' => $batch->lot, 'units_per_pallet' => 10, 'line_type' => $peak ? 'peak' : 'pallet',
            'pallets' => $peak ? 0 : 1, 'loaded_pallets' => $peak ? 0 : 1, 'requested_pallets' => $peak ? 0 : 1,
            'loaded_peaks' => $peak ? 1 : 0, 'requested_peaks' => $peak ? 1 : 0, 'units_per_peak' => $peak ? 5 : null,
            'loaded_partial_units' => $peak ? 5 : 0, 'requested_units' => $peak ? 5 : 10, 'confirmed_at' => now(), 'confirmed_by' => $actor->id,
        ]);
        $code = app(LogisticUnits::class)->issue($batch, $peak ? 1 : 0, [], (string) Str::uuid(), $actor)->code;
        $line->allocations()->create([
            'stock_pallet_id' => $batch->id, 'lot' => $batch->lot, 'units_per_pallet' => 10, 'loaded_pallets' => $peak ? 0 : 1,
            'loaded_partial_units' => $peak ? 5 : 0, 'selected_peaks' => $peak ? [['index' => 1, 'units' => 5]] : [],
            'logistic_unit_codes' => [$code],
        ]);
        if ($this->departure) {
            $order = MerchandiseRequest::query()->create([
                'client_id' => $manifest->client_id, 'requested_by' => $admin->id, 'status' => MerchandiseRequest::STATUS_PREPARING,
                'delivery_reference' => $reference, 'requested_date' => today(), 'prepared_by' => $admin->id, 'prepared_at' => now(),
                'notes' => $this->prefix,
            ]);
            $orderLine = $order->lines()->create([
                'item_id' => $item->id, 'line_type' => 'pallet', 'units_per_pallet' => 10, 'requested_pallets' => 2,
                'requested_units' => 20, 'lot' => $batch->lot,
            ]);
            $line->update(['source_request_line_id' => $orderLine->id, 'requested_pallets' => 2, 'requested_units' => 20]);
            $dispatch->update(['type' => GoodsDispatch::TYPE_REQUEST, 'merchandise_request_id' => $order->id, 'shipment_sequence' => 1]);
        }
        app(DispatchManifestWorkflow::class)->assign($manifest, $dispatch->id, $admin, '80.250');

        return [$reference, $code];
    }

    private function snapshot(Client $client): array
    {
        $warehouses = $this->warehouses($client)->orderBy('id')->get();
        $dispatches = $this->dispatches($client)->orderBy('id')->get();
        $manifests = DB::table('dispatch_manifests')->where('client_id', $client->id)->whereIn('warehouse_id', $warehouses->modelKeys())->orderBy('id')->get();
        $shipments = DB::table('dispatch_manifest_shipments')->whereIn('dispatch_manifest_id', $manifests->pluck('id'))->orderBy('id')->get();
        $lines = DB::table('goods_dispatch_lines')->whereIn('goods_dispatch_id', $dispatches->modelKeys())->orderBy('id')->get();
        $items = DB::table('items')->where('client_id', $client->id)->whereIn('sku', $dispatches->pluck('dispatch_number'))->orderBy('id')->get();
        $locations = DB::table('locations')->whereIn('warehouse_id', $warehouses->modelKeys())->orderBy('id')->get();
        $stock = DB::table('stock_pallets')->whereIn('item_id', $items->pluck('id'))->orWhereIn('location_id', $locations->pluck('id'))
            ->orWhereIn('unlocated_warehouse_id', $warehouses->modelKeys())->orderBy('id')->get();
        $logistics = DB::table('logistic_units')->whereIn('stock_pallet_id', $stock->pluck('id'))->orderBy('id')->get();
        $devices = PdaDevice::query()->where('client_id', $client->id)->whereIn('warehouse_id', $warehouses->modelKeys())->orderBy('id')->get();

        return [
            'warehouses' => $warehouses, 'locations' => $locations, 'manifests' => $manifests, 'shipments' => $shipments, 'dispatches' => $dispatches,
            'lines' => $lines, 'items' => $items, 'stock' => $stock, 'logistics' => $logistics, 'devices' => $devices,
            'units' => DB::table('dispatch_manifest_units')->whereIn('dispatch_manifest_shipment_id', $shipments->pluck('id'))->orderBy('id')->get(),
            'allocations' => DB::table('goods_dispatch_line_allocations')->whereIn('goods_dispatch_line_id', $lines->pluck('id'))->orderBy('id')->get(),
            'scopes' => DB::table('operational_task_scopes')->whereIn('warehouse_id', $warehouses->modelKeys())->orderBy('id')->get(),
            'reservations' => DB::table('stock_reservations')->whereIn('stock_pallet_id', $stock->pluck('id'))->orderBy('id')->get(),
            'logisticsEvents' => DB::table('logistic_unit_events')->whereIn('logistic_unit_id', $logistics->pluck('id'))->orderBy('id')->get(),
            'pdaPins' => DB::table('pda_pins')->whereIn('warehouse_id', $warehouses->modelKeys())->orderBy('id')->get(),
            'pdaSessions' => DB::table('pda_sessions')->whereIn('pda_device_id', $devices->modelKeys())->orderBy('id')->get(),
            'movements' => DB::table('inventory_movements')->whereIn('item_id', $items->pluck('id'))->orWhereIn('stock_pallet_id', $stock->pluck('id'))
                ->orWhereIn('warehouse_id', $warehouses->modelKeys())->orWhereIn('from_warehouse_id', $warehouses->modelKeys())
                ->orWhereIn('to_warehouse_id', $warehouses->modelKeys())->orderBy('id')->get(),
            'audit' => DB::table('audit_logs')->where(fn ($audit) => $audit
                ->where('auditable_type', (new DispatchManifest)->getMorphClass())->whereIn('auditable_id', $manifests->pluck('id')))
                ->orWhere(fn ($audit) => $audit->where('auditable_type', (new GoodsDispatch)->getMorphClass())->whereIn('auditable_id', $dispatches->modelKeys()))
                ->orWhere(fn ($audit) => $audit->where('auditable_type', (new PdaDevice)->getMorphClass())->whereIn('auditable_id', $devices->modelKeys()))
                ->orderBy('id')->get(),
        ];
    }

    private function digest(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    private function client(bool $create = false): Client
    {
        if ($this->departure) {
            return $create
                ? Client::query()->firstOrCreate(['code' => $this->prefix], ['name' => 'Cliente sintético '.$this->prefix, 'active' => true])
                : Client::query()->where('code', $this->prefix)->sole();
        }

        return Client::query()->where('code', 'MOB-AURORA')->where('active', true)->sole();
    }

    private function peerLogin(): string
    {
        return 'dispatch-departure-'.strtolower($this->cohort).'@mobile-lab.test';
    }

    private function warehouses(Client $client): Builder
    {
        return Warehouse::query()->where('client_id', $client->id)->whereIn('code', [$this->prefix.'-A', $this->prefix.'-B']);
    }

    private function dispatches(Client $client): Builder
    {
        return GoodsDispatch::query()->where('client_id', $client->id)->where('notes', $this->prefix)
            ->whereIn('dispatch_number', [$this->prefix.'-A1', $this->prefix.'-A2', $this->prefix.'-B1']);
    }

    private function actor(string $name, string $role): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn (Builder $roles) => $roles->where('slug', $role))->sole();
    }
}
