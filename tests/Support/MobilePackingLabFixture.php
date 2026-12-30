<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\Mobile\MobilePackingConfirmation;
use App\Services\Mobile\MobilePackingParcels;
use App\Services\Stock\PackingStation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

final class MobilePackingLabFixture
{
    private const UNITS = 8;

    private const BOXED = 3;

    private const MOBILE_BOXED = 2;

    private const INSTRUCTIONS = 'Embalaje sintético de laboratorio.';

    private readonly string $prefix;

    public function __construct(string $cohort, private readonly bool $confirmation = false)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-PACK';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $client = $this->client();
            if ($this->warehouses($client)->exists() || $this->orders($client)->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para el ensayo de packing.');
            }

            $owner = $this->actor('aurora');
            if ($owner->client_id !== $client->id || ! $client->active) {
                throw new RuntimeException('Falta el titular del cliente sintético de packing.');
            }
            $item = Item::query()->create([
                'client_id' => $client->id, 'sku' => $this->prefix, 'description' => 'Artículo sintético de packing',
                'units_per_pallet' => 0, 'active' => true, 'status' => Item::STATUS_ACTIVE,
                'merchandise_management_mode' => MerchandiseManagementMode::Units,
            ]);
            $station = app(PackingStation::class);
            $rows = [];
            foreach (['A' => 'almacen', 'B' => 'almacen2'] as $side => $account) {
                $operator = $this->actor($account);
                $warehouse = Warehouse::query()->create([
                    'client_id' => $client->id, 'code' => $this->prefix.'-'.$side,
                    'name' => 'Nave de packing '.$this->prefix.' '.$side, 'active' => true,
                ]);
                $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
                OperationalTaskScope::query()->create($scope + ['user_id' => $operator->id, 'enabled' => true]);
                DB::table('packing_profiles')->insert($scope + ['enabled' => true, 'instructions' => self::INSTRUCTIONS]);

                $order = MerchandiseRequest::query()->create([
                    'client_id' => $client->id, 'requested_by' => $owner->id, 'status' => MerchandiseRequest::STATUS_PREPARING,
                    'requested_date' => today()->toDateString(), 'notes' => $this->prefix.'-'.$side, 'camion_propio' => false,
                ]);
                $line = $order->lines()->create([
                    'item_id' => $item->id, 'line_type' => 'unit', 'requested_units' => self::UNITS,
                    'requested_pallets' => 0, 'requested_peaks' => 0, 'units_per_pallet' => 0,
                ]);
                $job = $station->enqueue($order, $warehouse->id, (string) Str::uuid(), [$line->id => self::UNITS]);
                if ($side === 'A') {
                    $sizes = ['packaging' => 'box', 'weight_g' => 50, 'width_mm' => 70, 'length_mm' => 80, 'height_mm' => 60];
                    $station->add($operator, $job, $sizes, [$line->id => self::BOXED], (string) Str::uuid(), null);
                    if ($this->confirmation) {
                        $station->add($operator, $job, $sizes, [$line->id => self::UNITS - self::BOXED], (string) Str::uuid(), null);
                    }
                }
                $rows[$side] = ['job' => $job, 'order' => $order, 'warehouse' => $warehouse];
            }

            return [
                'packingId' => (string) $rows['A']['job'], 'packingOtherId' => (string) $rows['B']['job'],
                'packingReference' => $rows['A']['order']->referenceCode(), 'packingOtherReference' => $rows['B']['order']->referenceCode(),
                'packingClientId' => (string) $client->id,
                'packingWarehouseId' => (string) $rows['A']['warehouse']->id, 'packingOtherWarehouseId' => (string) $rows['B']['warehouse']->id,
                'packingParcels' => $this->confirmation ? 2 : 1,
                'packingRemainingUnits' => $this->confirmation ? 0 : self::UNITS - self::BOXED,
                'packingJobUpdatedAt' => DB::table('packing_jobs')->where('id', $rows['A']['job'])->value('updated_at'),
                'packingOrderId' => 'pedido-'.$rows['A']['order']->id,
                'packingSku' => $item->sku, 'packingParcelUnits' => self::MOBILE_BOXED,
                'packingAuditSha256' => $this->snapshot($client),
            ];
        }, 3);
    }

    public function audit(string $expected): array
    {
        $client = $this->client();
        if (preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1 || ! hash_equals($expected, $this->snapshot($client))) {
            throw new RuntimeException('Cambió la cohorte sintética de packing después de preparar el fixture.');
        }

        return [
            'packingJobs' => 2, 'packingParcels' => $this->confirmation ? 2 : 1,
            'packingRemainingUnits' => $this->confirmation ? 0 : self::UNITS - self::BOXED, 'packingWrites' => 0,
        ];
    }

    public function auditParcel(string $expected): array
    {
        $client = $this->client();
        $operator = $this->actor('almacen');
        [$order, $job] = $this->primaryJob($client);
        $line = $order->lines()->sole();
        $event = $this->mobileEvent($order, $operator, MobilePackingParcels::EVENT);
        $parcel = DB::table('packing_parcels')->where('packing_job_id', $job->id)
            ->where('user_id', $operator->id)->where('operation_key', $event->correlation_id)->sole();

        $station = app(PackingStation::class);
        $remaining = self::UNITS - self::BOXED - self::MOBILE_BOXED;
        if ($job->state !== 'pending' || $parcel->voided_at !== null || $parcel->evidence !== null || $parcel->evidence_mime !== null
            || $parcel->packaging !== 'box' || (int) $parcel->weight_g !== 1200 || (int) $parcel->length_mm !== 300
            || (int) $parcel->width_mm !== 200 || (int) $parcel->height_mm !== 150
            || ! preg_match('/\APKG-[0-9A-F]{32}\z/', $parcel->code)
            || $station->decode($parcel->contents) !== [$line->id => self::MOBILE_BOXED]
            || (int) ($event->metadata['packing_job_id'] ?? 0) !== (int) $job->id
            || (int) ($event->metadata['packing_parcel_id'] ?? 0) !== (int) $parcel->id
            || (int) ($event->new_values['line_id'] ?? 0) !== $line->id
            || (int) ($event->new_values['units'] ?? 0) !== self::MOBILE_BOXED
            || count($station->parcels($job->id)) !== 2 || $station->remaining($job) !== [$line->id => $remaining]
            || preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1
            || ! hash_equals($expected, $this->snapshot($client, $event))) {
            throw new RuntimeException('Cambió la cohorte de packing fuera del único bulto Mobile esperado.');
        }

        return [
            'packingJobs' => 2, 'packingParcels' => 2, 'packingRemainingUnits' => $remaining, 'packingWrites' => 1,
            'packingParcelReceipts' => 1, 'packingInventoryMovements' => 0, 'packingLabelCode' => $parcel->code,
        ];
    }

    public function auditConfirmation(string $expected, string $initialUpdatedAt): array
    {
        $client = $this->client();
        $operator = $this->actor('almacen');
        [$order, $job] = $this->primaryJob($client);
        $event = $this->mobileEvent($order, $operator, MobilePackingConfirmation::EVENT);
        $receipt = DB::table('mobile_operation_receipts')->where('operation', MobilePackingConfirmation::OPERATION)
            ->where('subject_id', $job->id)->where('actor_id', $operator->id)->where('client_id', $client->id)
            ->where('warehouse_id', $job->warehouse_id)->sole();
        $station = app(PackingStation::class);
        if (! $this->confirmation || $job->state !== 'packed' || (int) $job->packed_by !== $operator->id || $job->packed_at === null
            || $job->handed_by !== null || $job->handed_at !== null || $job->goods_dispatch_id !== null
            || $receipt->operation_key !== $event->correlation_id || $receipt->correlation_id !== $event->correlation_id
            || $receipt->completed_at !== $job->packed_at || (int) ($event->metadata['packing_job_id'] ?? 0) !== (int) $job->id
            || ($event->old_values['state'] ?? null) !== 'pending' || ($event->new_values['state'] ?? null) !== 'packed'
            || ($event->new_values['packed_at'] ?? null) !== $job->packed_at || (int) ($event->metadata['parcels'] ?? 0) !== 2
            || count($station->parcels($job->id)) !== 2 || array_filter($station->remaining($job)) !== []
            || preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1
            || ! hash_equals($expected, $this->snapshot($client, $event, $initialUpdatedAt))) {
            throw new RuntimeException('Cambió la cohorte de packing fuera de la única confirmación Mobile esperada.');
        }

        return [
            'packingJobs' => 2, 'packingParcels' => 2, 'packingRemainingUnits' => 0, 'packingWrites' => 1,
            'packingConfirmationReceipts' => 1, 'packingInventoryMovements' => 0, 'packingDispatches' => 0, 'packingManifestUnits' => 0,
        ];
    }

    public function close(string $expected): array
    {
        $client = $this->client();
        $warehouses = $this->warehouses($client)->pluck('id');
        $operators = [$this->actor('almacen')->id, $this->actor('almacen2')->id];
        $orders = $this->orders($client)->get();
        if ($warehouses->count() !== 2 || $orders->count() !== 2) {
            throw new RuntimeException('No coincide la identificación del fixture de packing.');
        }
        try {
            $fixtureUnchanged = preg_match('/\A[0-9a-f]{64}\z/', $expected) === 1
                && hash_equals($expected, $this->snapshot($client));
        } catch (JsonException) {
            $fixtureUnchanged = false;
        }

        $scopes = DB::transaction(function () use ($client, $warehouses, $operators): int {
            DB::table('packing_profiles')->where('client_id', $client->id)
                ->whereIn('warehouse_id', $warehouses)->update(['enabled' => false]);

            return OperationalTaskScope::query()->where('client_id', $client->id)->whereIn('warehouse_id', $warehouses)
                ->whereIn('user_id', $operators)->where('enabled', true)->update(['enabled' => false]);
        }, 3);

        $cancelled = 0;
        if ($fixtureUnchanged) {
            $admin = $this->actor('administracion');
            DB::transaction(function () use ($admin, $orders): void {
                $cancellation = app(MerchandiseRequestCancellationService::class);
                foreach ($orders as $order) {
                    $cancellation->cancel($order, $admin);
                }
            }, 3);
            $cancelled = $orders->count();
        }

        return ['packingScopesRetired' => $scopes, 'packingProfilesDisabled' => 2, 'packingOrdersCancelled' => $cancelled];
    }

    private function snapshot(Client $client, ?AuditLog $event = null, ?string $initialUpdatedAt = null): string
    {
        $warehouses = $this->warehouses($client)->orderBy('id')->get()->toArray();
        $orders = $this->orders($client)->orderBy('id')->get()->toArray();
        $warehouseIds = array_column($warehouses, 'id');
        $orderIds = array_column($orders, 'id');
        $jobs = DB::table('packing_jobs')->whereIn('merchandise_request_id', $orderIds)->orderBy('id')->get();
        $items = DB::table('items')->where('client_id', $client->id)->where('sku', $this->prefix)->orderBy('id')->get();
        $stock = DB::table('stock_pallets')->whereIn('item_id', $items->pluck('id'))->orderBy('id')->get();
        $manifests = DB::table('dispatch_manifests')->whereIn('warehouse_id', $warehouseIds)->orderBy('id')->get();
        $shipments = DB::table('dispatch_manifest_shipments')->whereIn('dispatch_manifest_id', $manifests->pluck('id'))->orderBy('id')->get();
        $mobileParcelId = $event?->event === MobilePackingParcels::EVENT ? (int) $event->metadata['packing_parcel_id'] : null;
        $confirmedKey = $event?->event === MobilePackingConfirmation::EVENT ? $event->correlation_id : null;
        if ($confirmedKey !== null) {
            $job = $jobs->firstWhere('id', $event->metadata['packing_job_id']);
            $job->state = 'pending';
            $job->packed_at = null;
            $job->packed_by = null;
            $job->updated_at = $initialUpdatedAt;
        }

        return hash('sha256', json_encode([
            'client' => $client->only(['id', 'code', 'name', 'active']),
            'warehouses' => $warehouses, 'orders' => $orders, 'jobs' => $jobs, 'items' => $items, 'stock' => $stock,
            'lines' => DB::table('merchandise_request_lines')->whereIn('merchandise_request_id', $orderIds)->orderBy('id')->get(),
            'profiles' => DB::table('packing_profiles')->whereIn('warehouse_id', $warehouseIds)->orderBy('warehouse_id')->orderBy('client_id')->get(),
            'scopes' => DB::table('operational_task_scopes')->whereIn('warehouse_id', $warehouseIds)->orderBy('id')->get(),
            'parcels' => DB::table('packing_parcels')->whereIn('packing_job_id', $jobs->pluck('id'))
                ->when($mobileParcelId !== null, fn ($query) => $query->where('id', '!=', $mobileParcelId))->orderBy('id')->get(),
            'confirmationReceipts' => DB::table('mobile_operation_receipts')->where('operation', MobilePackingConfirmation::OPERATION)
                ->whereIn('subject_id', $jobs->pluck('id'))->when($confirmedKey !== null, fn ($query) => $query->where('operation_key', '!=', $confirmedKey))
                ->orderBy('operation_key')->get(),
            'dispatches' => DB::table('goods_dispatches')->whereIn('merchandise_request_id', $orderIds)->orderBy('id')->get(),
            'manifests' => $manifests, 'manifestShipments' => $shipments,
            'manifestUnits' => DB::table('dispatch_manifest_units')->whereIn('dispatch_manifest_shipment_id', $shipments->pluck('id'))->orderBy('id')->get(),
            'reservations' => DB::table('stock_reservations')->whereIn('merchandise_request_id', $orderIds)->orderBy('id')->get(),
            'movements' => DB::table('inventory_movements')->whereIn('stock_pallet_id', $stock->pluck('id'))
                ->orWhereIn('item_id', $items->pluck('id'))->orWhereIn('warehouse_id', $warehouseIds)
                ->orWhereIn('from_warehouse_id', $warehouseIds)->orWhereIn('to_warehouse_id', $warehouseIds)->orderBy('id')->get(),
            'audit' => DB::table('audit_logs')->where('auditable_type', (new MerchandiseRequest)->getMorphClass())
                ->whereIn('auditable_id', $orderIds)->when($event !== null, fn ($query) => $query->where('id', '!=', $event->id))
                ->orderBy('id')->get(),
        ], JSON_THROW_ON_ERROR));
    }

    private function primaryJob(Client $client): array
    {
        $warehouse = $this->warehouses($client)->where('code', $this->prefix.'-A')->sole();
        $order = $this->orders($client)->where('notes', $this->prefix.'-A')->sole();
        $job = DB::table('packing_jobs')->where('merchandise_request_id', $order->id)
            ->where('client_id', $client->id)->where('warehouse_id', $warehouse->id)->sole();

        return [$order, $job];
    }

    private function mobileEvent(MerchandiseRequest $order, User $operator, string $event): AuditLog
    {
        return AuditLog::query()->where('auditable_type', $order->getMorphClass())->where('auditable_id', $order->id)
            ->where('client_id', $order->client_id)->where('user_id', $operator->id)->where('source', 'mobile')
            ->where('event', $event)->sole();
    }

    private function client(): Client
    {
        return Client::query()->where('code', 'MOB-AURORA')->sole();
    }

    private function warehouses(Client $client): Builder
    {
        return Warehouse::query()->where('client_id', $client->id)
            ->whereIn('code', [$this->prefix.'-A', $this->prefix.'-B']);
    }

    private function orders(Client $client): Builder
    {
        return MerchandiseRequest::query()->where('client_id', $client->id)
            ->whereIn('notes', [$this->prefix.'-A', $this->prefix.'-B']);
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
