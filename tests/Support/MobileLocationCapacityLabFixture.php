<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Services\WarehouseVisual\DesignerLocationCapacity;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileLocationCapacityLabFixture
{
    private const OWNER = 'administracion@mobile-lab.test';

    private const CONTROL = 'almacen@mobile-lab.test';

    private readonly string $prefix;

    public function __construct(string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-CAP';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (Client::query()->where('code', $this->prefix)->exists()
                || Warehouse::query()->whereIn('code', $this->warehouseCodes())->exists()) {
                throw new RuntimeException('Conserva la cohorte de capacidad existente y usa un identificador nuevo.');
            }
            $owner = $this->actor(self::OWNER, Role::ADMINISTRACION);
            $control = $this->actor(self::CONTROL, Role::ALMACEN);
            $client = Client::query()->create(['code' => $this->prefix, 'name' => 'Cliente sintético '.$this->prefix, 'active' => true]);
            [$ownCode, $sharedCode] = $this->warehouseCodes();
            $own = Warehouse::query()->create(['code' => $ownCode, 'name' => 'Nave exclusiva '.$ownCode, 'client_id' => $client->id, 'active' => true]);
            $shared = Warehouse::query()->create(['code' => $sharedCode, 'name' => 'Nave compartida '.$sharedCode, 'active' => true]);

            foreach ([[$owner, $own], [$owner, $shared], [$control, $own]] as [$actor, $warehouse]) {
                OperationalTaskScope::query()->create([
                    'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                ]);
            }

            $item = Item::query()->create([
                'client_id' => $client->id, 'sku' => $this->prefix, 'description' => 'Artículo sintético de capacidad',
                'units_per_pallet' => 10, 'merchandise_management_mode' => MerchandiseManagementMode::Pallets,
                'status' => Item::STATUS_ACTIVE,
            ]);
            $known = $this->lane($own, 1);
            $pending = $this->lane($own, 2);

            $this->accredit($own, $known, $owner);
            $this->receive($known, $item, $owner, 18, 18);
            // The older receipt recorded product units before the aisle had an accredited pallet limit.
            $this->receive($pending, $item, $owner, 3, null);
            $this->accredit($own, $pending, $owner);

            $tally = app(PalletCapacity::class)->read([$known->id, $pending->id]);
            $fields = ['max', 'occupied', 'available', 'committed', 'percent', 'has_stock'];
            foreach ([$known->id => [24, 18, 6, 0, 75, true], $pending->id => [24, null, null, 0, null, true]] as $id => $expected) {
                if (array_map(fn (string $field) => $tally[$id][$field], $fields) !== $expected) {
                    throw new RuntimeException('Las dos calles deben conservar ocupaciones distintas con el mismo límite acreditado.');
                }
            }

            $snapshot = $this->snapshot($client, $own, $shared);
            if ($snapshot['locations'] !== 2 || $snapshot['settings'] !== 2 || $snapshot['scopes'] !== 3
                || $snapshot['stock'] !== 2 || $snapshot['units'] !== 210 || $snapshot['receiptLines'] !== 2
                || $snapshot['movements'] !== 2 || $snapshot['receiptMovements'] !== 2 || $snapshot['confirmedReceipts'] !== 2
                || $snapshot['designerEvents'] !== 2 || $snapshot['receiptEvents'] !== 2
                || $snapshot['reservations'] !== 0 || $snapshot['putaways'] !== 0) {
                throw new RuntimeException('La partida sintética debe tener dos entradas acreditadas y cero compromisos.');
            }

            return [
                'clientId' => (string) $client->id, 'warehouseId' => (string) $own->id, 'sharedWarehouseId' => (string) $shared->id,
                'knownCode' => $known->code, 'pendingCode' => $pending->code, 'query' => $this->prefix.'-CALLE',
                'ownerLogin' => $owner->email, 'controlLogin' => $control->email, 'sha256' => $snapshot['sha256'],
            ];
        }, 3);
    }

    public function audit(string $expected): array
    {
        [$client, $own, $shared] = $this->cohort();
        $snapshot = $this->snapshot($client, $own, $shared);
        if (preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1 || ! hash_equals($expected, $snapshot['sha256'])) {
            throw new RuntimeException('La cohorte cambió tras las consultas de capacidad.');
        }

        return [
            'stockUnits' => $snapshot['units'], 'receiptMovements' => $snapshot['receiptMovements'],
            'designerEvents' => $snapshot['designerEvents'], 'reservations' => $snapshot['reservations'],
            'putaways' => $snapshot['putaways'], 'newStockWrites' => 0, 'newOperationalAuditEvents' => 0, 'sha256' => $expected,
        ];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            [$client, $own, $shared] = $this->cohort(lock: true);
            $accounts = User::query()->whereIn('email', [self::OWNER, self::CONTROL])->pluck('id', 'email');
            $temporary = OperationalTaskScope::query()->where('client_id', $client->id)->where(fn ($query) => $query
                ->where(fn ($owner) => $owner->where('user_id', $accounts->get(self::OWNER))->whereIn('warehouse_id', [$own->id, $shared->id]))
                ->orWhere(fn ($control) => $control->where('user_id', $accounts->get(self::CONTROL))->where('warehouse_id', $own->id)));
            $retired = $temporary->where('enabled', true)->update(['enabled' => false]);
            $client->update(['active' => false]);

            return ['retiredScopes' => $retired, 'clientArchived' => ! $client->refresh()->active];
        }, 3);
    }

    private function actor(string $email, string $role): User
    {
        return User::query()->where('email', $email)->where('active', true)->whereNull('client_id')
            ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
    }

    private function warehouseCodes(): array
    {
        return [$this->prefix.'-A', $this->prefix.'-S'];
    }

    private function cohort(bool $lock = false): array
    {
        [$ownCode, $sharedCode] = $this->warehouseCodes();
        $client = Client::query()->where('code', $this->prefix)->when($lock, fn ($query) => $query->lockForUpdate())->sole();
        $sites = Warehouse::query()->whereIn('code', [$ownCode, $sharedCode])->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->groupBy('code');
        $own = $sites->get($ownCode, collect())->sole();
        $shared = $sites->get($sharedCode, collect())->sole();
        if ((int) $own->client_id !== $client->id || $shared->client_id !== null) {
            throw new RuntimeException('Las naves ya no identifican la pareja sintética de capacidad.');
        }

        return [$client, $own, $shared];
    }

    private function lane(Warehouse $warehouse, int $position): Location
    {
        $lane = Location::query()->create([
            'warehouse_id' => $warehouse->id, 'active' => true, 'code' => $this->prefix.'-CALLE-'.$position,
            'name' => 'Calle sintética '.$position, 'zone' => 'CAP', 'aisle' => (string) $position,
        ]);
        LocationCapacitySetting::query()->create([
            'location_id' => $lane->id, 'version' => 1,
            'facts' => [
                'use' => ['status' => 'accredited', 'value' => 'available'],
                'families' => ['status' => 'accredited', 'value' => ['*']],
                ...array_fill_keys(['product_units', 'weight_g', 'volume_cm3', 'dimensions'], ['status' => 'not_applicable']),
            ],
        ]);

        return $lane;
    }

    public function seedAccreditedLane(Warehouse $site, User $owner, int $position, int $limit): Location
    {
        $lane = $this->lane($site, $position);
        $this->accredit($site, $lane, $owner, $limit);

        return $lane;
    }

    private function accredit(Warehouse $site, Location $lane, User $owner, int $limit = 24): void
    {
        Warehouse::query()->lockForUpdate()->findOrFail($site->id);
        $locked = $site->locations()->lockForUpdate()->findOrFail($lane->id);
        app(DesignerLocationCapacity::class)->apply($owner, $locked, [
            'geometry' => ['kind' => 'floor-aisle', 'width_mm' => 5000, 'length_mm' => 8000, 'height_mm' => null, 'elevation_mm' => 0],
            'set_capacity' => true, 'after' => $limit,
        ]);
    }

    private function receive(Location $lane, Item $item, User $owner, int $pallets, ?int $physical): void
    {
        $receipt = GoodsReceipt::query()->create([
            'receipt_number' => $lane->code.'-ENT', 'client_id' => $item->client_id, 'created_by' => $owner->id,
            'status' => GoodsReceipt::STATUS_DRAFT, 'received_at' => today('UTC'), 'notify_on_confirmation' => false,
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $receipt->id, 'item_id' => $item->id, 'location_id' => $lane->id,
            'sku' => $item->sku, 'description' => $item->description, 'lot' => $lane->code,
            'quantity_units' => $pallets * 10, 'units_per_pallet' => 10, 'pallet_count' => $pallets,
            'physical_pallet_count' => $physical,
        ]);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $owner);
    }

    private function snapshot(Client $client, Warehouse $own, Warehouse $shared): array
    {
        $warehouses = [$own->id, $shared->id];
        $forClient = fn (string $table): Builder => DB::table($table)->where('client_id', $client->id);
        $rows = fn (Builder $query): Collection => $query->orderBy('id')->get();
        $locations = $rows(DB::table('locations')->whereIn('warehouse_id', $warehouses));
        $ids = $locations->pluck('id');
        $stock = $rows($forClient('stock_pallets')->orWhereIn('location_id', $ids)->orWhereIn('unlocated_warehouse_id', $warehouses));
        $units = $rows($forClient('logistic_units')->orWhereIn('stock_pallet_id', $stock->pluck('id')));
        $reservations = $rows($forClient('stock_reservations')->orWhereIn('stock_pallet_id', $stock->pluck('id'))
            ->orWhereIn('logistic_unit_id', $units->pluck('id')));
        $receipts = $rows($forClient('goods_receipts'));
        $movements = $rows($forClient('inventory_movements')->orWhereIn('stock_pallet_id', $stock->pluck('id'))
            ->orWhereIn('warehouse_id', $warehouses)->orWhereIn('from_warehouse_id', $warehouses)->orWhereIn('to_warehouse_id', $warehouses));
        $audit = $rows(DB::table('audit_logs')->where(fn (Builder $query) => $query->where('client_id', $client->id)
            ->orWhere(fn (Builder $target) => $target->where('auditable_type', (new Location)->getMorphClass())->whereIn('auditable_id', $ids))
            ->orWhere(fn (Builder $target) => $target->where('auditable_type', (new Warehouse)->getMorphClass())->whereIn('auditable_id', $warehouses))));

        $state = [
            'client' => DB::table('clients')->where('id', $client->id)->sole(),
            'warehouses' => $rows(DB::table('warehouses')->whereIn('id', $warehouses)),
            'locations' => $locations,
            'settings' => DB::table('location_capacity_settings')->whereIn('location_id', $ids)->orderBy('location_id')->get(),
            'scopes' => $rows($forClient('operational_task_scopes')->orWhereIn('warehouse_id', $warehouses)),
            'items' => $rows($forClient('items')),
            'stock' => $stock,
            'logisticUnits' => $units,
            'logisticUnitEvents' => $rows(DB::table('logistic_unit_events')->whereIn('logistic_unit_id', $units->pluck('id'))),
            'receipts' => $receipts,
            'receiptLines' => $rows(DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', $receipts->pluck('id'))->orWhereIn('location_id', $ids)),
            'movements' => $movements,
            'reservations' => $reservations,
            'reservationEvents' => $rows(DB::table('stock_reservation_events')->whereIn('stock_reservation_id', $reservations->pluck('id'))),
            'putaways' => DB::table('stock_putaways')->whereIn('origin_location_id', $ids)->orWhereIn('held_location_id', $ids)
                ->orWhereIn('preferred_location_id', $ids)->orWhereIn('replenishment_destination_id', $ids)
                ->orWhereIn('logistic_unit_id', $units->pluck('id'))->orWhereIn('receipt_movement_id', $movements->pluck('id'))
                ->orderBy('operational_task_id')->get(),
            'audit' => $audit,
        ];

        return [
            'locations' => $locations->count(), 'settings' => $state['settings']->count(), 'scopes' => $state['scopes']->count(),
            'stock' => $stock->count(), 'units' => (int) $stock->sum('quantity_units'), 'receiptLines' => $state['receiptLines']->count(),
            'movements' => $movements->count(), 'receiptMovements' => $movements->where('movement_type', InventoryMovement::RECEIPT)->count(),
            'confirmedReceipts' => $receipts->where('status', GoodsReceipt::STATUS_CONFIRMED)->count(),
            'designerEvents' => $audit->where('event', 'location_capacity_updated')->count(),
            'receiptEvents' => $audit->where('event', 'goods_receipt_confirmed')->count(),
            'reservations' => $reservations->count(), 'putaways' => $state['putaways']->count(),
            'sha256' => hash('sha256', json_encode($state, JSON_THROW_ON_ERROR)),
        ];
    }
}
