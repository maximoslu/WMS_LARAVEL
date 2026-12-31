<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\OperationalTaskEvent;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileReceiptTaskCreationFixture
{
    private readonly string $prefix;

    public function __construct(string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de comprobación documental inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-DOC';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (Client::query()->whereIn('code', $this->clientCodes())->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para la comprobación documental.');
            }
            $admin = $this->actor('administracion');
            $warehouseOperator = $this->actor('almacen');
            [$own, $location, $item] = $this->pair('A', $admin, $warehouseOperator);
            [$other, $otherLocation, $otherItem] = $this->pair('B', $admin);
            $primary = $this->receipt($admin, $own, $location, $item, 'A1', GoodsReceipt::STATUS_PENDING_REVIEW);
            $control = $this->receipt($admin, $own, $location, $item, 'A2', GoodsReceipt::STATUS_DRAFT);
            $noNotice = $this->receipt($admin, $own, $location, $item, 'A3', GoodsReceipt::STATUS_DRAFT, withNotice: false);
            $outside = $this->receipt($admin, $other, $otherLocation, $otherItem, 'B1', GoodsReceipt::STATUS_PENDING_REVIEW);
            OperationalTaskScope::query()->where($other)->where('user_id', $admin->id)->sole()->update(['enabled' => false]);

            $baseline = $this->snapshot($this->clients());
            $this->audit($baseline, false);

            return [
                'clientId' => (string) $own['client_id'], 'warehouseId' => (string) $own['warehouse_id'],
                'receiptId' => 'entrada-'.$primary->id, 'reference' => $primary->receipt_number, 'priority' => 'urgent',
                'controlReceiptId' => 'entrada-'.$control->id, 'controlReference' => $control->receipt_number,
                'noNoticeReceiptId' => 'entrada-'.$noNotice->id, 'noNoticeReference' => $noNotice->receipt_number,
                'otherClientId' => (string) $other['client_id'], 'otherWarehouseId' => (string) $other['warehouse_id'],
                'otherReceiptId' => 'entrada-'.$outside->id, 'otherReference' => $outside->receipt_number,
                'baseline' => $baseline,
            ];
        }, 3);
    }

    private function pair(string $suffix, User ...$actors): array
    {
        $code = $this->prefix.'-'.$suffix;
        $client = new Client;
        $client->forceFill(['name' => 'Cliente sintético de comprobación documental '.$suffix, 'code' => $code, 'active' => true])->save();
        $warehouse = Warehouse::query()->create(['client_id' => $client->id, 'code' => $code, 'name' => 'Nave documental '.$suffix, 'active' => true]);
        $location = Location::query()->create(['warehouse_id' => $warehouse->id, 'code' => $code, 'name' => 'Entrada documental', 'active' => true]);
        $item = Item::query()->create([
            'client_id' => $client->id, 'sku' => $code, 'description' => 'Artículo sintético de comprobación',
            'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
            'active' => true, 'status' => Item::STATUS_ACTIVE, 'default_location_id' => $location->id,
        ]);
        $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id];
        foreach ($actors as $actor) {
            OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
        }

        return [$scope, $location, $item];
    }

    private function receipt(User $admin, array $scope, Location $location, Item $item, string $suffix, string $status, bool $withNotice = true): GoodsReceipt
    {
        $reference = $this->prefix.'-'.$suffix;
        $receipt = GoodsReceipt::query()->create([
            'client_id' => $scope['client_id'], 'receipt_number' => $reference, 'status' => GoodsReceipt::STATUS_DRAFT,
            'created_by' => $admin->id, 'received_at' => today()->toDateString(), 'notify_on_confirmation' => false,
        ]);
        $receipt->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description,
            'location_id' => $location->id, 'lot' => $reference, 'quantity_units' => 3, 'pallet_count' => 0, 'units_per_pallet' => 0,
        ]);
        if ($withNotice) {
            $notices = app(InboundNotices::class);
            $notice = $notices->create($admin, $scope + ['lines' => [['item_id' => $item->id, 'expected_units' => 3]]]);
            $receipt = $notices->link($admin, $notice, $receipt);
        }
        if ($receipt->status !== $status) {
            // Conserva también un borrador de prueba vinculado para la segunda opción de Turno.
            $receipt->update(['status' => $status]);
        }

        return $receipt;
    }

    public function audit(array $expected, bool $consumerStarted): array
    {
        $clients = $this->clients();
        $admin = $this->actor('administracion');
        $primary = GoodsReceipt::query()->whereIn('client_id', $clients)->where('receipt_number', $this->prefix.'-A1')->sole();
        $warehouse = Warehouse::query()->where('client_id', $primary->client_id)->sole();
        $tasks = OperationalTask::query()->whereIn('client_id', $clients)->get();
        $events = OperationalTaskEvent::query()->whereIn('operational_task_id', $tasks->modelKeys())->get();
        $records = AuditLog::query()->whereIn('client_id', $clients)->where('module', 'operational_tasks')->get();
        $task = $tasks->first();
        $event = $events->first();
        $record = $records->first();
        $stepCount = DB::table('operational_task_steps')->whereIn('operational_task_id', $tasks->modelKeys())->count();
        $step = $task?->steps()->first();
        $count = $consumerStarted ? 1 : 0;
        $actual = $this->snapshot($clients);
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'tarea.unica' => $tasks->count() === $count,
            'paso.unico' => $stepCount === $count,
            'evento.unico' => $events->count() === $count,
            'auditoria.unica' => $records->count() === $count,
        ];
        foreach (['inventario.partidas', 'inventario.movimientos', 'inventario.reservas', 'movil.recibos_adicionales'] as $key) {
            $checks[$key.'.vacio'] = $actual[$key] === hash('sha256', '[]');
        }
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        if ($consumerStarted) {
            $checks += [
                'tarea.origen' => $task?->source_type === 'receipt' && (int) $task->source_id === $primary->id
                    && (int) $task->client_id === $primary->client_id && (int) $task->warehouse_id === $warehouse->id
                    && $task->kind === 'recepcion' && $task->occurrence === 'comprobacion' && (int) $task->created_by === $admin->id,
                'tarea.pendiente_urgente' => $task?->status === OperationalTask::PENDING && $task->version === 1
                    && $task->priority === OperationalTask::PRIORITIES['urgent'] && $task->started_at === null && $task->closed_at === null,
                'tarea.sin_toma' => $task !== null && $task->assignee_id === null && $task->assignment_id === null
                    && $task->assignment_session_hash === null && $task->assignment_expires_at === null,
                'paso.documental' => $step?->kind === 'check' && $step->position === 1 && $step->required === true
                    && $step->instruction === 'Coteja la documentación de la entrada.' && $step->source_ref === null
                    && $step->status === OperationalTask::PENDING && $step->confirmed_at === null && $step->evidence === null,
                'evento.alta_mobile' => $event?->action === 'create' && (int) $event->actor_id === $admin->id
                    && $event->operation_key === $task?->creation_key && $event->correlation_id === $event->operation_key
                    && $event->previous_status === null && $event->new_status === OperationalTask::PENDING && $event->new_assignee_id === null
                    && ($event->result['creation_source'] ?? null) === 'mobile' && ($event->result['version'] ?? null) === 1
                    && ($event->result['creation_priority'] ?? null) === OperationalTask::PRIORITIES['urgent']
                    && ($event->result['next_step_id'] ?? null) === $step?->id,
                'auditoria.correlacion' => $record?->event === 'operational_task_create' && $record->source === 'mobile'
                    && (int) $record->user_id === $admin->id && (int) $record->client_id === (int) $task?->client_id
                    && (int) $record->auditable_id === $task?->id && $record->correlation_id === $event?->operation_key
                    && ($record->metadata['warehouse_id'] ?? null) === $warehouse->id && ($record->metadata['task_event_id'] ?? null) === $event?->id,
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileReceiptTaskCreationAuditException($failed);
        }

        return [
            'receiptTaskCreations' => $count, 'receiptTaskCreationEvents' => $count, 'receiptTaskCreationAudits' => $count,
            'receiptTaskCreationTaskId' => $task?->id === null ? null : (string) $task->id,
            'receiptTaskCreationStatus' => $task?->status, 'receiptTaskCreationMovements' => 0,
        ];
    }

    private function snapshot(array $clients): array
    {
        $state = [
            'origen.clientes' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'origen.lineas' => DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', DB::table('goods_receipts')->select('id')->whereIn('client_id', $clients))->orderBy('id')->get(),
            'origen.aviso_lineas' => DB::table('inbound_notice_lines')->whereIn('inbound_notice_id', DB::table('inbound_notices')->select('id')->whereIn('client_id', $clients))->orderBy('id')->get(),
            'origen.ubicaciones' => DB::table('locations')->whereIn('warehouse_id', DB::table('warehouses')->select('id')->whereIn('client_id', $clients))->orderBy('id')->get(),
        ];
        foreach ([
            'origen.entradas' => 'goods_receipts', 'origen.avisos' => 'inbound_notices', 'origen.naves' => 'warehouses',
            'origen.articulos' => 'items', 'origen.ambitos' => 'operational_task_scopes',
            'inventario.partidas' => 'stock_pallets', 'inventario.movimientos' => 'inventory_movements',
            'inventario.reservas' => 'stock_reservations', 'movil.recibos_adicionales' => 'mobile_operation_receipts',
        ] as $key => $table) {
            $state[$key] = DB::table($table)->whereIn('client_id', $clients)
                ->orderBy($table === 'mobile_operation_receipts' ? 'operation_key' : 'id')->get();
        }

        return array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $state);
    }

    public function originSnapshot(): array
    {
        return $this->snapshot($this->clients());
    }

    private function clientCodes(): array
    {
        return [$this->prefix.'-A', $this->prefix.'-B'];
    }

    private function clients(): array
    {
        return Client::query()->whereIn('code', $this->clientCodes())->orderBy('id')->pluck('id')->all();
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = $this->clients();
            $scopes = OperationalTaskScope::query()->whereIn('client_id', $clients)->where('enabled', true)->update(['enabled' => false]);
            $archived = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false]);

            return ['receiptTaskCreationScopesRetired' => $scopes, 'receiptTaskCreationClientsArchived' => $archived];
        }, 3);
    }
}
