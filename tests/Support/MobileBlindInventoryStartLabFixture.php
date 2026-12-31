<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileBlindInventoryStartLabFixture
{
    private const UNITS = 24;

    private readonly string $prefix;

    public function __construct(string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-BSTART';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (Client::query()->where('code', $this->prefix)->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para el alta sintética.');
            }
            [$owner, $counter, $recounter] = $this->actors();
            $client = Client::query()->create(['code' => $this->prefix, 'name' => 'Cliente sintético '.$this->prefix, 'active' => true]);
            $warehouse = Warehouse::query()->create([
                'client_id' => $client->id, 'code' => $this->prefix, 'name' => 'Nave sintética '.$this->prefix, 'active' => true,
            ]);
            $zone = $this->prefix.'-Z1';
            $location = Location::query()->create([
                'warehouse_id' => $warehouse->id, 'code' => $this->prefix.'-A1', 'zone' => $zone, 'active' => true,
            ]);
            Location::query()->create([
                'warehouse_id' => $warehouse->id, 'code' => $this->prefix.'-A2', 'zone' => $this->prefix.'-VACIA', 'active' => true,
            ]);
            $item = Item::query()->create([
                'client_id' => $client->id, 'sku' => $this->prefix, 'description' => 'Artículo sintético de alta de recuento',
                'status' => Item::STATUS_ACTIVE, 'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
            ]);
            $receipt = GoodsReceipt::query()->create([
                'receipt_number' => $this->prefix, 'client_id' => $client->id, 'created_by' => $owner->id,
                'status' => GoodsReceipt::STATUS_DRAFT, 'received_at' => today()->toDateString(), 'notify_on_confirmation' => false,
            ]);
            $receipt->lines()->create([
                'item_id' => $item->id, 'location_id' => $location->id, 'sku' => $item->sku, 'description' => $item->description,
                'lot' => $this->prefix, 'quantity_units' => self::UNITS, 'units_per_pallet' => 0,
            ]);
            app(GoodsReceiptConfirmationService::class)->confirm($receipt, $owner);
            foreach ([$owner, $counter, $recounter] as $actor) {
                OperationalTaskScope::query()->create([
                    'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                ]);
            }

            return [
                'clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id, 'zone' => $zone,
                'counterId' => (string) $counter->id, 'recounterId' => (string) $recounter->id,
                'counterName' => Str::limit($counter->name, 200, ''), 'recounterName' => Str::limit($recounter->name, 200, ''),
                'ownerLogin' => $owner->email, 'counterLogin' => $counter->email, 'recounterLogin' => $recounter->email,
                'sha256' => $this->snapshot($client),
            ];
        }, 3);
    }

    public function audit(string $expected, bool $submitted): array
    {
        $client = $this->client();
        if (preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1 || ! hash_equals($expected, $this->snapshot($client))) {
            throw new RuntimeException('Cambió la huella de zonas, existencias, movimientos o autorizaciones de la cohorte.');
        }
        $records = StockInventorySession::query()->where('client_id', $client->id);
        $events = DB::table('audit_logs')->where('client_id', $client->id)->where('event', 'stock_count_started')->get();
        $newCounts = (int) $submitted;
        if ($records->count() !== $newCounts || $events->count() !== $newCounts) {
            throw new RuntimeException('No coincide el número de recuentos con su evento de alta.');
        }
        $audit = ['newCounts' => $newCounts, 'newStockWrites' => 0, 'readings' => 0, 'sha256' => $expected];
        if (! $submitted) {
            return $audit;
        }

        $count = $records->sole();
        $line = $count->countLines()->sole();
        $location = $count->locations()->sole();
        [$owner, $counter, $recounter] = $this->actors();
        $warehouse = Warehouse::query()->where('client_id', $client->id)->sole();
        $scopes = OperationalTaskScope::query()->where('client_id', $client->id)->where('warehouse_id', $warehouse->id)
            ->where('enabled', true)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $scope = [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'zone' => $this->prefix.'-Z1',
            'counter_id' => $counter->id, 'recounter_id' => $recounter->id, 'origin' => 'manual',
        ];
        $event = $events->sole();
        if ($count->mode !== StockInventorySession::MODE_BLIND || ! $count->isInProgress() || ! Str::isUuid($count->uuid, 4)
            || $count->scope_filters != $scope || array_diff([$owner->id, $counter->id, $recounter->id], $scopes) !== []
            || (int) $count->started_by !== $owner->id || (int) $count->counter_id !== $counter->id || (int) $count->recounter_id !== $recounter->id
            || (int) $location->warehouse_id !== $warehouse->id || $location->location_code !== $this->prefix.'-A1'
            || $line->state !== 'first' || (int) $line->version !== 1 || (int) $line->expected_units !== self::UNITS
            || $line->readings()->exists() || $line->movement_id !== null
            || (int) $event->auditable_id !== $count->id || (int) $event->user_id !== $owner->id
            || json_decode($event->new_values, true, flags: JSON_THROW_ON_ERROR)['scope'] != $scope) {
            throw new RuntimeException('El recuento debe conservar las dos asignaciones autorizadas, una línea ciega y su alta canónica.');
        }

        return $audit + ['operationKey' => $count->uuid, 'countId' => (string) $count->id, 'lineId' => (string) $line->id];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $client = Client::query()->where('code', $this->prefix)->lockForUpdate()->sole();
            $warehouse = Warehouse::query()->where('client_id', $client->id)->where('code', $this->prefix)->sole();
            $retired = OperationalTaskScope::query()->where('client_id', $client->id)->where('warehouse_id', $warehouse->id)
                ->whereIn('user_id', User::query()->whereIn('email', [
                    'administracion@mobile-lab.test', 'almacen@mobile-lab.test', 'almacen2@mobile-lab.test',
                ])->select('id'))
                ->where('enabled', true)->update(['enabled' => false]);
            $client->update(['active' => false]);

            return ['retiredScopes' => $retired, 'clientArchived' => ! $client->refresh()->active];
        }, 3);
    }

    private function client(): Client
    {
        return Client::query()->where('code', $this->prefix)->where('active', true)->sole();
    }

    private function actors(): array
    {
        return array_map(static fn (string $login, string $role): User => User::query()->where('email', $login.'@mobile-lab.test')
            ->where('active', true)->whereNull('client_id')->whereHas('role', fn ($query) => $query->where('slug', $role))->sole(),
            ['administracion', 'almacen', 'almacen2'], [Role::ADMINISTRACION, Role::ALMACEN, Role::ALMACEN]);
    }

    private function snapshot(Client $client): string
    {
        $scoped = fn (string $table) => DB::table($table)->where('client_id', $client->id);
        $warehouse = $scoped('warehouses')->sole();
        $receipt = $scoped('goods_receipts')->sole();
        $stock = $scoped('stock_pallets')->sole();
        $ledger = $scoped('inventory_movements')->orderBy('id')->get();
        $scopes = $scoped('operational_task_scopes')->orderBy('id')->get();
        if ((int) $stock->quantity_units !== self::UNITS || $ledger->count() !== 1 || $ledger->sole()->movement_type !== InventoryMovement::RECEIPT
            || $scopes->count() !== 3 || $scoped('stock_reservations')->exists() || $receipt->status !== GoodsReceipt::STATUS_CONFIRMED) {
            throw new RuntimeException('La entrada sintética debe conservar sus 24 unidades y el único movimiento de recepción.');
        }

        return hash('sha256', json_encode([
            'client' => DB::table('clients')->where('id', $client->id)->sole(),
            'warehouse' => $warehouse,
            'catalog' => DB::table('locations')->where('warehouse_id', $warehouse->id)->orderBy('id')->get(),
            'items' => $scoped('items')->orderBy('id')->get(),
            'stock' => $stock,
            'ledger' => $ledger,
            'scopes' => $scopes,
            'receipt' => $receipt,
            'receiptLines' => DB::table('goods_receipt_lines')->where('goods_receipt_id', $receipt->id)->orderBy('id')->get(),
            'audit' => $scoped('audit_logs')->where('event', '<>', 'stock_count_started')->orderBy('id')->get(),
            'notifications' => DB::table('notifications')->where('data', 'like', '%'.$this->prefix.'%')->orderBy('id')->get(),
        ], JSON_THROW_ON_ERROR));
    }
}
