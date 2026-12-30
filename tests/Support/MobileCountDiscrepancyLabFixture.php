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
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Stock\BlindStockCount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileCountDiscrepancyLabFixture
{
    private const EXPECTED = 24;

    private const COUNTED = 18;

    private readonly string $prefix;

    public function __construct(string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de discrepancias inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-COUNT';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if ($this->clientIds()->isNotEmpty()) {
                throw new RuntimeException('Usa una cohorte nueva para el ensayo de discrepancias.');
            }

            $admin = $this->actor('administracion');
            $counter = $this->actor('almacen');
            $recounter = $this->actor('almacen2');
            $primary = $this->make($admin, $counter, $recounter, adjusted: true);
            $control = $this->make($admin, $counter, $recounter, adjusted: false);
            $scope = ['client_id' => $primary['count']->client_id, 'warehouse_id' => $primary['location']->warehouse_id];
            foreach ([$admin, $counter, $recounter] as $actor) {
                OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
            }

            return [
                'countId' => (string) $primary['count']->id, 'clientId' => (string) $scope['client_id'],
                'warehouseId' => (string) $scope['warehouse_id'],
                'otherCountId' => (string) $control['count']->id, 'otherClientId' => (string) $control['count']->client_id,
                'otherWarehouseId' => (string) $control['location']->warehouse_id,
                'sku' => $primary['item']->sku, 'location' => $primary['location']->code, 'zone' => $primary['location']->zone,
                'expectedUnits' => self::EXPECTED, 'firstUnits' => self::COUNTED, 'secondUnits' => self::COUNTED,
                'deltaUnits' => self::COUNTED - self::EXPECTED,
                'movementId' => (string) $primary['count']->countLines()->sole()->movement_id,
                'countDiscrepancyAuditSha256' => $this->snapshot(),
            ];
        }, 3);
    }

    public function audit(string $expected): array
    {
        if (! hash_equals($expected, $this->snapshot())) {
            throw new RuntimeException('La consulta modificó el recuento, las lecturas, el stock o la auditoría de la cohorte.');
        }

        return ['countDiscrepancyClosedCounts' => 2, 'countDiscrepancyAdjustments' => 1, 'countDiscrepancyReadWrites' => 0];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = $this->clientIds();
            $retired = OperationalTaskScope::query()->whereIn('client_id', $clients)->where('enabled', true)->update(['enabled' => false]);
            $archived = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false]);

            return ['countDiscrepancyScopesRetired' => $retired, 'countDiscrepancyClientsArchived' => $archived];
        }, 3);
    }

    private function make(User $admin, User $counter, User $recounter, bool $adjusted): array
    {
        $code = $adjusted ? $this->prefix : $this->prefix.'-CONTROL';
        $client = new Client;
        $client->forceFill(['name' => 'Cliente sintético '.$code, 'code' => $code, 'active' => true])->save();
        $warehouse = Warehouse::query()->create([
            'client_id' => $client->id, 'name' => 'Nave sintética '.$code, 'code' => $code, 'active' => true,
        ]);
        $location = Location::query()->create([
            'warehouse_id' => $warehouse->id, 'name' => 'Ubicación '.$code, 'code' => $code.'-A', 'zone' => 'Zona '.$code, 'active' => true,
        ]);
        $item = Item::query()->create([
            'client_id' => $client->id, 'sku' => $code, 'description' => 'Artículo sintético de recuento',
            'active' => true, 'status' => Item::STATUS_ACTIVE, 'units_per_pallet' => 0,
            'merchandise_management_mode' => MerchandiseManagementMode::Units,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'client_id' => $client->id, 'receipt_number' => $code, 'status' => GoodsReceipt::STATUS_DRAFT,
            'created_by' => $admin->id, 'received_at' => today()->toDateString(), 'notify_on_confirmation' => false,
        ]);
        $receipt->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'location_id' => $location->id,
            'lot' => $code, 'quantity_units' => self::EXPECTED, 'units_per_pallet' => 0,
        ]);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);

        $counts = app(BlindStockCount::class);
        $count = $counts->start($admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'zone' => $location->zone,
            'counter_id' => $counter->id, 'recounter_id' => $recounter->id,
        ]);
        if ($count === null) {
            throw new RuntimeException('Falta el recuento canónico de la cohorte.');
        }
        $line = $count->countLines()->sole();
        $scan = ['version' => 1, 'location' => $location->code, 'item' => $item->sku, 'lot' => $code];
        $counts->read($counter, $count, $line, $scan + ['round' => 1, 'physical' => self::COUNTED]);
        $counts->read($recounter, $count, $line, $scan + ['round' => 2, 'physical' => $adjusted ? self::COUNTED : self::COUNTED + 1]);
        $counts->decide($admin, $count, $line, [
            'decision' => $adjusted ? 'approve' : 'dismiss', 'version' => 1, 'reason' => 'Decisión sintética de preparación del ensayo.',
        ]);

        return compact('count', 'location', 'item');
    }

    private function snapshot(): string
    {
        $clients = $this->clientIds();
        $rows = ['clients' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get()];
        foreach ([
            'warehouses', 'operational_task_scopes', 'stock_inventory_sessions', 'stock_inventory_locations',
            'stock_pallets', 'stock_reservations', 'inventory_movements', 'audit_logs',
        ] as $table) {
            $rows[$table] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }
        $rows['lines'] = DB::table('stock_inventory_count_lines')
            ->whereIn('stock_inventory_session_id', $rows['stock_inventory_sessions']->pluck('id'))->orderBy('id')->get();
        $rows['readings'] = DB::table('stock_inventory_readings')
            ->whereIn('stock_inventory_count_line_id', $rows['lines']->pluck('id'))->orderBy('id')->get();

        $adjusted = $rows['lines']->where('state', 'adjusted')->sole();
        $dismissed = $rows['lines']->where('state', 'dismissed')->sole();
        $movement = $rows['inventory_movements']->where('movement_type', InventoryMovement::MANUAL_ADJUSTMENT)->sole();
        if ($clients->count() !== 2 || $rows['lines']->count() !== 2 || $rows['readings']->count() !== 4
            || $rows['stock_inventory_sessions']->where('status', StockInventorySession::STATUS_COMPLETED)->count() !== 2
            || (int) $movement->id !== (int) $adjusted->movement_id || (int) $movement->source_line_id !== (int) $adjusted->id
            || (int) $movement->units_delta !== self::COUNTED - self::EXPECTED || $dismissed->movement_id !== null
            || $rows['stock_pallets']->pluck('quantity_units')->map(fn ($units) => (int) $units)->sort()->values()->all() !== [self::COUNTED, self::EXPECTED]
            || $rows['stock_reservations']->isNotEmpty()) {
            throw new RuntimeException('No concilian las decisiones, el movimiento o el stock de la cohorte de discrepancias.');
        }

        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function clientIds(): Collection
    {
        return Client::query()->whereIn('code', [$this->prefix, $this->prefix.'-CONTROL'])->orderBy('id')->pluck('id');
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
