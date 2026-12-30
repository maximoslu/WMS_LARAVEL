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
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileInventoryMovementHistoryLabFixture
{
    private const QUANTITIES = ['A' => 17, 'B' => 13];

    private readonly string $prefix;

    public function __construct(string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-HIST';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $client = $this->client();
            if ($this->warehouses($client)->exists() || $this->receipts($client)->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para el histórico de inventario.');
            }
            $admin = $this->actor('administracion', Role::ADMINISTRACION);
            $director = $this->actor('direccion', Role::SUPERADMIN);
            $operator = $this->actor('almacen', Role::ALMACEN);
            $other = $this->actor('almacen2', Role::ALMACEN);
            $date = CarbonImmutable::today('UTC')->toDateString();
            $rows = [];

            foreach (self::QUANTITIES as $side => $quantity) {
                $label = $this->prefix.'-'.$side;
                $warehouse = Warehouse::query()->create([
                    'client_id' => $client->id, 'code' => $label, 'name' => 'Nave de histórico '.$label, 'active' => true,
                ]);
                $location = Location::query()->create([
                    'warehouse_id' => $warehouse->id, 'code' => $label, 'name' => 'Ubicación sintética de conciliación', 'active' => true,
                ]);
                $item = Item::query()->create([
                    'client_id' => $client->id, 'sku' => $label, 'description' => 'Artículo sintético de conciliación',
                    'status' => Item::STATUS_ACTIVE, 'active' => true, 'units_per_pallet' => 0,
                    'merchandise_management_mode' => MerchandiseManagementMode::Units, 'default_location_id' => $location->id,
                ]);
                foreach ($side === 'A' ? [$admin, $operator] : [$other] as $actor) {
                    OperationalTaskScope::query()->create([
                        'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                    ]);
                }

                $approver = $side === 'A' ? $admin : $director;
                $receipt = GoodsReceipt::query()->create([
                    'receipt_number' => $label.'-ENT', 'client_id' => $client->id, 'created_by' => $approver->id,
                    'status' => GoodsReceipt::STATUS_DRAFT, 'received_at' => $date, 'notify_on_confirmation' => false,
                ]);
                $receipt->lines()->create([
                    'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description,
                    'location_id' => $location->id, 'lot' => $label, 'quantity_units' => $quantity, 'units_per_pallet' => 0,
                ]);
                app(GoodsReceiptConfirmationService::class)->confirm($receipt, $approver);
                $movement = InventoryMovement::query()->where('source_type', $receipt->getMorphClass())->where('source_id', $receipt->id)
                    ->where('movement_type', InventoryMovement::RECEIPT)->sole();
                $rows[$side] = ['warehouse' => $warehouse, 'movement' => $movement];
            }

            return [
                'inventoryMovementClientId' => (string) $client->id,
                'inventoryMovementWarehouseId' => (string) $rows['A']['warehouse']->id,
                'inventoryMovementOtherWarehouseId' => (string) $rows['B']['warehouse']->id,
                'inventoryMovementId' => $rows['A']['movement']->uuid, 'inventoryMovementOtherId' => $rows['B']['movement']->uuid,
                'inventoryMovementDate' => $rows['A']['movement']->effective_at->utc()->toDateString(),
                'inventoryMovementType' => InventoryMovement::RECEIPT, 'inventoryMovementConfidence' => 'exact',
                'inventoryMovementDelta' => (string) self::QUANTITIES['A'], 'inventoryMovementOtherDelta' => (string) self::QUANTITIES['B'],
                'inventoryMovementAuditSha256' => $this->digest($this->snapshot($client)),
            ];
        }, 3);
    }

    public function audit(string $expected): array
    {
        $snapshot = $this->snapshot($this->client());
        if (preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1 || ! hash_equals($expected, $this->digest($snapshot))
            || $snapshot['warehouses']->count() !== 2 || $snapshot['movements']->count() !== 2 || $snapshot['stock']->count() !== 2
            || $snapshot['receipts']->count() !== 2 || $snapshot['scopes']->count() !== 3) {
            throw new RuntimeException('Cambió la cohorte sintética durante la consulta del histórico.');
        }

        foreach (self::QUANTITIES as $side => $quantity) {
            $warehouse = $snapshot['warehouses']->firstWhere('code', $this->prefix.'-'.$side);
            $movement = $snapshot['movements']->firstWhere('to_warehouse_id', $warehouse->id);
            $receipt = $snapshot['receipts']->firstWhere('receipt_number', $this->prefix.'-'.$side.'-ENT');
            $position = $snapshot['stock']->firstWhere('goods_receipt_id', $receipt->id);
            $proof = $snapshot['audit']->first(fn (object $entry): bool => $entry->event === 'goods_receipt_confirmed'
                && (int) $entry->auditable_id === $receipt->id);
            if ($movement === null || $movement->movement_type !== InventoryMovement::RECEIPT || $movement->reconstruction_confidence !== 'exact'
                || $movement->from_warehouse_id !== null || (int) $movement->source_id !== $receipt->id
                || (int) $movement->units_before !== 0 || (int) $movement->units_delta !== $quantity || (int) $movement->units_after !== $quantity
                || $receipt->status !== GoodsReceipt::STATUS_CONFIRMED || ! $receipt->hasStockApplied() || $receipt->notify_on_confirmation
                || $position === null || (int) $position->id !== (int) $movement->stock_pallet_id || (int) $position->quantity_units !== $quantity
                || $proof === null || $proof->correlation_id !== $movement->correlation_id) {
                throw new RuntimeException('La entrada sintética no concilia con su asiento confirmado.');
            }
        }

        return ['inventoryHistoryReceipts' => 2, 'inventoryHistoryMovements' => 2, 'inventoryHistoryUnits' => array_sum(self::QUANTITIES),
            'inventoryHistoryNewMovements' => 0, 'inventoryHistoryConfidence' => 'exact'];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $client = $this->client();
            $warehouses = $this->warehouses($client)->orderBy('id')->lockForUpdate()->get(['id', 'code'])->keyBy('code');
            if ($warehouses->count() !== 2) {
                throw new RuntimeException('No coincide la identificación de las naves sintéticas del histórico.');
            }
            $primaryAccounts = User::query()->whereIn('email', ['administracion@mobile-lab.test', 'almacen@mobile-lab.test'])->pluck('id');
            $controlAccounts = User::query()->where('email', 'almacen2@mobile-lab.test')->pluck('id');
            $retired = OperationalTaskScope::query()->where('client_id', $client->id)->where('enabled', true)
                ->where(fn (Builder $scopes) => $scopes->where(fn (Builder $primary) => $primary
                    ->where('warehouse_id', $warehouses[$this->prefix.'-A']->id)
                    ->whereIn('user_id', $primaryAccounts))
                    ->orWhere(fn (Builder $control) => $control->where('warehouse_id', $warehouses[$this->prefix.'-B']->id)
                        ->whereIn('user_id', $controlAccounts)))
                ->update(['enabled' => false]);

            return ['inventoryHistoryScopesRetired' => $retired];
        }, 3);
    }

    private function snapshot(Client $client): array
    {
        $warehouses = $this->warehouses($client)->orderBy('id')->get();
        $receipts = $this->receipts($client)->orderBy('id')->get();
        $locations = DB::table('locations')->whereIn('warehouse_id', $warehouses->modelKeys())->orderBy('id')->get();
        $lines = DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', $receipts->modelKeys())->orderBy('id')->get();
        $items = DB::table('items')->where('client_id', $client->id)->whereIn('sku', $warehouses->pluck('code'))->orderBy('id')->get();
        $stock = DB::table('stock_pallets')->whereIn('item_id', $items->pluck('id'))->orWhereIn('location_id', $locations->pluck('id'))
            ->orWhereIn('unlocated_warehouse_id', $warehouses->modelKeys())->orderBy('id')->get();
        $source = (new GoodsReceipt)->getMorphClass();

        return [
            'warehouses' => $warehouses, 'locations' => $locations, 'receipts' => $receipts, 'lines' => $lines, 'items' => $items, 'stock' => $stock,
            'scopes' => DB::table('operational_task_scopes')->whereIn('warehouse_id', $warehouses->modelKeys())->orderBy('id')->get(),
            'movements' => DB::table('inventory_movements')->whereIn('item_id', $items->pluck('id'))->orWhereIn('stock_pallet_id', $stock->pluck('id'))
                ->orWhereIn('warehouse_id', $warehouses->modelKeys())->orWhereIn('from_warehouse_id', $warehouses->modelKeys())
                ->orWhereIn('to_warehouse_id', $warehouses->modelKeys())
                ->orWhere(fn ($receipt) => $receipt->where('source_type', $source)->whereIn('source_id', $receipts->modelKeys()))->orderBy('id')->get(),
            'reservations' => DB::table('stock_reservations')->whereIn('stock_pallet_id', $stock->pluck('id'))->orderBy('id')->get(),
            'audit' => DB::table('audit_logs')->where('auditable_type', $source)->whereIn('auditable_id', $receipts->modelKeys())->orderBy('id')->get(),
        ];
    }

    private function digest(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    private function client(): Client
    {
        return Client::query()->where('code', 'MOB-AURORA')->where('active', true)->sole();
    }

    private function warehouses(Client $client): Builder
    {
        return Warehouse::query()->where('client_id', $client->id)->whereIn('code', [$this->prefix.'-A', $this->prefix.'-B']);
    }

    private function receipts(Client $client): Builder
    {
        return GoodsReceipt::query()->where('client_id', $client->id)->whereIn('receipt_number', [$this->prefix.'-A-ENT', $this->prefix.'-B-ENT']);
    }

    private function actor(string $name, string $role): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn (Builder $roles) => $roles->where('slug', $role))->sole();
    }
}
