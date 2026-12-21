<?php

namespace App\Services\OperationalTasks;

use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\PickingReplenishment;
use App\Models\Role;
use App\Models\StockInventoryLocation;
use App\Models\StockInventorySession;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\PackingStation;
use App\Services\Stock\PickingReplenishments;
use App\Services\Stock\StockPutaway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class WarehouseTaskAutomation
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly TaskCommands $commands,
        private readonly GuidedPicking $picking,
        private readonly StockPutaway $putaway,
    ) {}

    public static function allowsGuidedPicking(int $client, int $warehouse): bool
    {
        return collect(config('warehouse_tasks.scopes', []))->contains(fn (array $scope) => ($scope['enabled'] ?? false) === true
            && ($scope['guided_picking'] ?? false) === true && (int) ($scope['client_id'] ?? 0) === $client
            && (int) ($scope['warehouse_id'] ?? 0) === $warehouse);
    }

    public function run(): array
    {
        $result = ['created' => 0, 'cancelled' => 0, 'review' => 0];
        foreach (config('warehouse_tasks.scopes', []) as $scope) {
            $client = (int) ($scope['client_id'] ?? 0);
            $warehouse = (int) ($scope['warehouse_id'] ?? 0);
            $actor = User::query()->with('role')->find((int) ($scope['supervisor_id'] ?? 0));
            if (! ($scope['enabled'] ?? false) || ! filled($scope['since'] ?? null)
                || ! $actor?->canAccessRole(Role::ADMINISTRACION) || ! $this->access->allows($actor, $client, $warehouse)) {
                continue;
            }

            $since = CarbonImmutable::parse($scope['since'])->setTimezone(config('app.timezone'));
            foreach ($this->origins($client, $warehouse, $since) as $entry) {
                if ($entry === null) {
                    $result['review']++;

                    continue;
                }
                try {
                    $result['created'] += (int) $this->publish($actor, $client, $warehouse, $entry);
                } catch (ValidationException $exception) {
                    $result['review']++;
                } catch (HttpExceptionInterface $exception) {
                    if (! in_array($exception->getStatusCode(), [404, 409, 422], true)) {
                        throw $exception;
                    }
                    $result['review']++;
                }
            }
            $result['cancelled'] += $this->cancelInvalidOrigins($actor, $client, $warehouse);
        }

        return $result;
    }

    private function origins(int $client, int $warehouse, CarbonImmutable $since): iterable
    {
        $orders = MerchandiseRequest::query()->where('client_id', $client)->where('created_at', '>=', $since)
            ->whereIn('status', GuidedPicking::pendingStates())->with('lines.stockPallet.location');
        foreach ($orders->lazyById(50) as $order) {
            $holds = StockReservation::query()->where('client_id', $client)->where('merchandise_request_id', $order->id)
                ->active()->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->with('batch.location')->get();
            $locations = $order->lines->map(fn ($line) => $line->stockPallet?->location)
                ->concat($holds->map(fn ($hold) => $hold->batch?->location))
                ->filter();
            if (! $this->oneWarehouse($locations, $warehouse) || $order->goodsDispatches()->where('status', '<>', GoodsDispatch::STATUS_CANCELLED)->exists()) {
                continue;
            }
            if (self::allowsGuidedPicking($client, $warehouse) && $holds->isNotEmpty()
                && $order->client->stock_reservations_enabled_at !== null && ! $order->client->allowsUnitStockDeficit()
                && ! app(OrderProcesses::class)->assignment($order->id)
                && (GuidedPicking::enabled() || app(PackingStation::class)->profile($client, $warehouse)?->enabled)) {
                yield ['kind' => 'preparacion', 'source' => GuidedPicking::SOURCE, 'origin' => $order, 'guided' => true];
            } else {
                $localLines = $order->lines->filter(fn ($line) => (int) $line->stockPallet?->location?->warehouse_id === $warehouse);
                yield $localLines->count() === $order->lines->count()
                    ? $this->entry('revision_pedido', 'order_review', $order, $localLines,
                        'Coteja el artículo y escanea el código de ubicación. Si no coincide, avisa al encargado.')
                    : null;
            }
        }

        $receipts = GoodsReceipt::query()->where('client_id', $client)->where('created_at', '>=', $since)
            ->whereIn('status', [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW, GoodsReceipt::STATUS_CONFIRMED])
            ->with(['lines.location', 'inboundNotice']);
        foreach ($receipts->lazyById(50) as $receipt) {
            if (! $this->oneWarehouse($receipt->lines->pluck('location')->filter(), $warehouse)) {
                continue;
            }
            $localLines = $receipt->lines->filter(fn ($line) => (int) $line->location?->warehouse_id === $warehouse);
            $guided = config('wms.pda_guided_receipts') && ! $receipt->hasStockApplied()
                && (int) $receipt->inboundNotice?->warehouse_id === $warehouse
                && $localLines->count() === $receipt->lines->count();
            yield $localLines->count() === $receipt->lines->count()
                ? $this->entry('recepcion', 'receipt', $receipt, $guided ? $localLines->take(1) : $localLines,
                    $guided ? 'Verifica y registra la recepción desde el aviso.' : 'Coteja la mercancía y su comprobante de recepción.', 'physical')
                : null;
            if ($receipt->hasStockApplied()) {
                $movements = InventoryMovement::query()->where('client_id', $client)->where('warehouse_id', $warehouse)
                    ->where('source_type', $receipt->getMorphClass())->where('source_id', $receipt->id)
                    ->where('movement_type', InventoryMovement::RECEIPT)->where('units_delta', '>', 0)->get();
                $units = LogisticUnit::query()->inStock()->where('client_id', $client)
                    ->whereHas('stockPallet.location', fn ($query) => $query->where('warehouse_id', $warehouse))
                    ->whereIn('stock_pallet_id', $movements->pluck('stock_pallet_id'))->get();
                yield $this->entry('etiquetado', 'receipt_labels', $receipt, $units, 'Comprueba que la etiqueta está colocada y escanea la matrícula.');
                if ($this->putaway->enabled()) {
                    foreach ($units as $unit) {
                        $matches = $movements->where('stock_pallet_id', $unit->stock_pallet_id);
                        if ($matches->count() === 1 && $unit->quantity() === (int) $matches->first()->units_delta) {
                            $move = $matches->first();
                            yield $this->entry('ubicacion', StockPutaway::SOURCE, $receipt, collect([(object) ['id' => $move->source_line_id]]),
                                'Escanea la matrícula y confirma el destino validado.', 'physical', 'recepcion-'.$move->id)
                                + ['putaway' => ['movement_id' => $move->id, 'unit_id' => $unit->id]];
                        }
                    }
                }
            }
        }

        $inventories = StockInventorySession::query()->where('client_id', $client)->where('created_at', '>=', $since)
            ->where('mode', StockInventorySession::MODE_VERIFICATION)->where('status', StockInventorySession::STATUS_IN_PROGRESS);
        foreach ($inventories->lazyById(50) as $inventory) {
            yield $this->entry('inventario', 'inventory', $inventory,
                $inventory->locations()->where('warehouse_id', $warehouse)->where('check_state', StockInventoryLocation::STATUS_PENDING)->orderBy('id')->get(),
                'Escanea la ubicación y confirma el conteo. Las diferencias quedan para revisión.');
        }

        $scheduled = StockInventorySession::query()->where('client_id', $client)->where('created_at', '>=', $since)
            ->where('mode', StockInventorySession::MODE_BLIND)->where('status', StockInventorySession::STATUS_IN_PROGRESS)
            ->where('scope_filters->warehouse_id', $warehouse);
        foreach ($scheduled->lazyById(50) as $inventory) {
            foreach ([['first', $inventory->counter_id], ['second', $inventory->recounter_id]] as [$pass, $operator]) {
                if ($operator && $inventory->countLines()->where('state', $pass)->exists()) {
                    yield $this->entry('inventario', 'inventory_count', $inventory, collect([(object) ['id' => null]]),
                        'Abre el recuento ciego y registra las lecturas asignadas.', occurrence: 'om019-'.$pass)
                        + ['assignee_id' => $operator];
                }
            }
        }

        $dispatches = GoodsDispatch::query()->where('client_id', $client)->where('created_at', '>=', $since)
            ->where('status', GoodsDispatch::STATUS_PREPARING)->whereHas('manifestShipment.manifest', fn ($query) => $query->where('warehouse_id', $warehouse)->whereNull('signed_at'))
            ->with('manifestShipment.units');
        foreach ($dispatches->lazyById(50) as $dispatch) {
            yield $this->entry('carga', 'manifest_load', $dispatch, $dispatch->manifestShipment->units,
                'Escanea el bulto de esta salida para verificar su carga.');
        }

        if (PickingReplenishments::enabled()) {
            $moves = PickingReplenishment::query()->whereNull('closed_at')->whereNotNull('operator_id')->where('created_at', '>=', $since)
                ->whereHas('rule', fn ($query) => $query->where('client_id', $client)->where('warehouse_id', $warehouse));
            foreach ($moves->lazyById(50) as $move) {
                yield $this->entry('reubicacion', 'replenishment_job', $move, collect([(object) ['id' => null]]),
                    'Abre la reubicación y sigue las lecturas. Confirma la tarea cuando el traslado tenga comprobante.')
                    + ['assignee_id' => $move->operator_id];
            }
        }
    }

    private function publish(User $actor, int $client, int $warehouse, array $entry): bool
    {
        $source = $entry['source'];
        $id = $entry['origin']->id;
        $occurrence = $entry['occurrence'] ?? 'om019';
        $key = $this->key($client, $warehouse, $source, $id, $occurrence);
        if (OperationalTask::query()->where('creation_key', $key)->exists()) {
            return false;
        }

        if ($entry['guided'] ?? false) {
            if (GuidedPicking::activeForOrder($id)) {
                return false;
            }
            $this->picking->create($actor, $id, $warehouse, null, $key);

            return true;
        }
        if ($entry['steps'] === [] || count($entry['steps']) > 100) {
            return false;
        }
        if ($source === StockPutaway::SOURCE && OperationalTask::query()->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->where('source_type', $source)->where('source_id', $id)->where('occurrence', $occurrence)->exists()) {
            return false;
        }

        DB::transaction(function () use ($actor, $client, $warehouse, $entry, $source, $id, $occurrence, $key): void {
            $task = $this->commands->create($actor, [
                'client_id' => $client, 'warehouse_id' => $warehouse, 'kind' => $entry['kind'],
                'source_type' => $source, 'source_id' => $id, 'occurrence' => $occurrence,
                'priority' => $entry['origin'] instanceof MerchandiseRequest ? GuidedPicking::priority($entry['origin']) : 'normal',
                'operation_key' => $key, 'steps' => $entry['steps'],
            ] + (isset($entry['putaway']) ? ['putaway' => $entry['putaway']] : []));
            if (isset($entry['assignee_id'])) {
                $this->commands->execute($actor, $task['task_id'], [
                    'action' => 'assign', 'assignee_id' => $entry['assignee_id'], 'version' => $task['version'],
                    'operation_key' => $this->key($client, $warehouse, $source, $id, 'initial_assignment'),
                ]);
            }
        }, 3);

        return true;
    }

    private function entry(string $kind, string $source, Model $origin, Collection $rows, string $instruction, string $stepKind = 'check', string $occurrence = 'om019'): array
    {
        return ['kind' => $kind, 'source' => $source, 'origin' => $origin, 'occurrence' => $occurrence,
            'steps' => $rows->map(fn ($row) => [
                'kind' => $stepKind, 'source_ref' => $row->id, 'required' => true, 'instruction' => $instruction,
            ])->values()->all()];
    }

    private function oneWarehouse(Collection $locations, int $warehouse): bool
    {
        return $locations->isNotEmpty() && $locations->every(fn ($location) => $location->active && (int) $location->warehouse_id === $warehouse);
    }

    private function cancelInvalidOrigins(User $actor, int $client, int $warehouse): int
    {
        $cancelled = 0;
        foreach (['order_review', 'dispatch', 'manifest_load', 'receipt', 'receipt_labels'] as $type) {
            $model = TaskOrigin::SOURCES[$type];
            $tasks = OperationalTask::query()->where('client_id', $client)->where('warehouse_id', $warehouse)
                ->where('occurrence', 'om019')->where('source_type', $type)->whereNotIn('status', OperationalTask::TERMINAL_STATES)
                ->whereIn('source_id', $model::query()->where('client_id', $client)->where('status', 'cancelled')->select('id'));
            foreach ($tasks->lazyById(50) as $task) {
                $command = $this->key($client, $warehouse, $type, $task->id, 'source_cancelled');
                if (! $task->events()->where('operation_key', $command)->exists()) {
                    $this->commands->cancelFromSource($actor, $task->id, $command);
                    $cancelled++;
                }
            }
        }

        return $cancelled;
    }

    private function key(int $client, int $warehouse, string $source, int $id, string $occurrence): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "maximo/wms/om019/{$client}/{$warehouse}/{$source}/{$id}/{$occurrence}")->toString();
    }
}
