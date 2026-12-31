<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

final class MobileDispatchDeliveryNoteFixture
{
    private readonly string $prefix;

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte de albarán sintético inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-SAL';
    }

    public function queueName(): string
    {
        return 'mobile-dispatch-delivery-note-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            if ($this->clients()->isNotEmpty() || config('deca.dispatch.enabled') !== false) {
                throw new RuntimeException('La descarga requiere una cohorte nueva con DECA deshabilitado.');
            }
            $admin = $this->actor('administracion', Role::ADMINISTRACION);
            $operator = $this->actor('almacen', Role::ALMACEN);
            $control = $this->actor('almacen2', Role::ALMACEN);
            [$own, $warehouse] = $this->expedition('A', $operator, GoodsDispatch::STATUS_COMPLETED);
            [$other, $otherWarehouse] = $this->expedition('B', $control, GoodsDispatch::STATUS_SENT);
            OperationalTaskScope::query()->create([
                'user_id' => $admin->id, 'client_id' => $own->client_id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
            $baseline = $this->snapshot();

            return [
                'shipmentId' => 'expedicion-'.$own->id, 'reference' => $own->dispatchNumber(),
                'clientId' => (string) $own->client_id, 'warehouseId' => (string) $warehouse->id,
                'otherShipmentId' => 'expedicion-'.$other->id, 'otherReference' => $other->dispatchNumber(),
                'otherClientId' => (string) $other->client_id, 'otherWarehouseId' => (string) $otherWarehouse->id,
                'operatorLogin' => $operator->email, 'adminLogin' => $admin->email, 'controlLogin' => $control->email,
                'queue' => $this->queueName(), 'baseline' => $baseline,
            ];
        }, 3), [EvaluateStockAlertsJob::class]);
    }

    public function audit(array $baseline): array
    {
        $current = $this->snapshot();
        if (array_diff_assoc($baseline, $current) !== [] || array_diff_assoc($current, $baseline) !== []) {
            throw new RuntimeException('Cambió el inventario, las expediciones o el ámbito del ensayo de albarán.');
        }
        $clients = $this->clients();
        $own = GoodsDispatch::query()->where('client_id', $clients->firstWhere('code', $this->prefix.'-A')->id)->sole();
        $site = Warehouse::query()->where('client_id', $own->client_id)->sole();
        $audit = AuditLog::query()->whereIn('client_id', $clients->modelKeys())
            ->where('event', 'dispatch_delivery_note_generated')->where('source', 'mobile_lab')->sole();
        if ((int) $audit->auditable_id !== $own->id || $audit->auditable_type !== $own->getMorphClass()
            || (int) $audit->client_id !== $own->client_id || (int) ($audit->metadata['warehouse_id'] ?? 0) !== $site->id
            || (int) $audit->user_id !== $this->actor('almacen', Role::ALMACEN)->id || $audit->module !== 'dispatches'
            || $audit->correlation_id === null || DB::table('jobs')->where('queue', $this->queueName())->exists()) {
            throw new RuntimeException('No coincide la auditoría privada del albarán o la cola aislada.');
        }

        return ['dispatchDeliveryNotes' => 1, 'dispatchDeliveryNoteMovements' => 0, 'dispatchDeliveryNoteNewJobs' => 0];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = $this->clients();
            if ($clients->count() !== 2) {
                throw new RuntimeException('Falta la pareja de clientes sintéticos del albarán.');
            }
            $scopes = OperationalTaskScope::query()->whereIn('client_id', $clients->modelKeys())->where('enabled', true)
                ->update(['enabled' => false]);
            Warehouse::query()->whereIn('client_id', $clients->modelKeys())->update(['active' => false]);
            Client::query()->whereKey($clients->modelKeys())->update(['active' => false]);

            return ['retiredScopes' => $scopes, 'archivedClients' => $clients->count()];
        }, 3);
    }

    private function expedition(string $side, User $operator, string $status): array
    {
        $code = $this->prefix.'-'.$side;
        $client = Client::factory()->create(['code' => $code, 'name' => 'Cliente sintético albarán '.$side, 'active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['code' => $code, 'name' => 'Nave sintética albarán '.$side, 'active' => true]);
        OperationalTaskScope::query()->create([
            'user_id' => $operator->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $item = Item::factory()->for($client)->create(['sku' => $code, 'description' => 'Artículo sintético de salida', 'units_per_pallet' => 10]);
        $location = Location::factory()->for($warehouse)->create(['code' => 'SAL-'.$side, 'active' => true]);
        $batch = StockPallet::factory()->for($client)->for($item)->for($location)->create([
            'lot' => $code, 'units_per_pallet' => 10, 'quantity_units' => 30, 'full_pallets' => 3, 'peak_1' => 0,
            'active' => true, 'status' => StockPallet::STATUS_AVAILABLE,
        ]);
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'dispatch_number' => $code, 'created_by' => $operator->id, 'status' => GoodsDispatch::STATUS_PREPARING,
            'transport_mode' => 'client', 'vehicle_type' => 'rigid', 'camion_propio' => false,
            'transport_data' => ['tractor_plate' => 'LAB-R1', 'carrier_name' => 'Recogida ficticia', 'carrier_tax_id' => 'LAB-FISCAL'],
        ]);
        $line = $dispatch->lines()->create([
            'item_id' => $item->id, 'stock_pallet_id' => $batch->id, 'sku' => $item->sku, 'description' => $item->description,
            'lot' => $batch->lot, 'units_per_pallet' => 10, 'line_type' => 'pallet', 'pallets' => 1, 'requested_pallets' => 1,
            'loaded_pallets' => 1, 'loaded_partial_units' => 0, 'requested_units' => 10, 'confirmed_at' => now(), 'confirmed_by' => $operator->id,
        ]);
        $line->allocations()->create([
            'stock_pallet_id' => $batch->id, 'lot' => $batch->lot, 'units_per_pallet' => 10, 'loaded_pallets' => 1, 'loaded_partial_units' => 0,
        ]);
        $workflow = app(GoodsDispatchWorkflowService::class);
        $workflow->changeStatus($dispatch, GoodsDispatch::STATUS_SENT, $operator);
        if ($status === GoodsDispatch::STATUS_COMPLETED) {
            $workflow->changeStatus($dispatch->fresh(), $status, $operator);
        }
        $dispatch->refresh();
        $movement = InventoryMovement::query()->where('client_id', $client->id)->where('movement_type', InventoryMovement::DISPATCH)->sole();
        if ($dispatch->status !== $status || $dispatch->stock_applied_at === null || $batch->fresh()->quantity_units !== 20
            || (int) $movement->units_delta !== -10 || (int) ($movement->from_warehouse_id ?? $movement->warehouse_id) !== $warehouse->id) {
            throw new RuntimeException('El asiento original de salida no coincide con la cohorte.');
        }

        return [$dispatch, $warehouse];
    }

    private function actor(string $name, string $role): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
    }

    private function clients(): Collection
    {
        return Client::query()->whereIn('code', [$this->prefix.'-A', $this->prefix.'-B'])->orderBy('id')->get();
    }

    private function snapshot(): array
    {
        $clients = $this->clients()->modelKeys();
        $shipments = GoodsDispatch::query()->whereIn('client_id', $clients)->orderBy('id')->pluck('id');
        $lines = DB::table('goods_dispatch_lines')->whereIn('goods_dispatch_id', $shipments)->orderBy('id')->get();
        $stock = DB::table('stock_pallets')->whereIn('client_id', $clients)->orderBy('id')->get();
        $rows = [
            'stock' => $stock,
            'reservations' => DB::table('stock_reservations')->whereIn('stock_pallet_id', $stock->pluck('id'))->orderBy('id')->get(),
            'moves' => DB::table('inventory_movements')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'shipments' => DB::table('goods_dispatches')->whereIn('id', $shipments)->orderBy('id')->get(),
            'lines' => $lines,
            'allocations' => DB::table('goods_dispatch_line_allocations')->whereIn('goods_dispatch_line_id', $lines->pluck('id'))->orderBy('id')->get(),
            'manifests' => DB::table('dispatch_manifests')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'scopes' => DB::table('operational_task_scopes')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'jobs' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
        ];

        return array_map(fn (Collection $table): string => hash('sha256', $table->toJson(JSON_THROW_ON_ERROR)), $rows);
    }
}
