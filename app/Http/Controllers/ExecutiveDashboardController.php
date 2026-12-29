<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\BillingAmounts;
use App\Services\Executive\ExecutiveCostValidation;
use App\Services\Executive\ExecutiveFinance;
use App\Services\Executive\ExecutiveOperations;
use App\Services\Executive\ExecutiveOrders;
use App\Services\Executive\ExecutiveReceipts;
use App\Services\Executive\ExecutiveScope;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Traceability\StockForecastService;
use App\Support\WmsNavigation;
use App\Support\WmsStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExecutiveDashboardController extends Controller
{
    private const DETAILS = [
        'movements' => 'Movimientos externos acreditados',
        'tasks' => 'Tareas cerradas',
        'task_queue' => 'Tareas abiertas',
        'orders' => 'Pedidos por estado actual',
        'receipts' => 'Detalle de recepciones',
        'cutoffs' => 'Expediciones con manifiesto',
        'task_incidents' => 'Incidencias de tareas',
        'delivery_incidents' => 'Incidencias de entrega',
        'stock_days' => 'Registros diarios de ocupación',
        'occupied_locations' => 'Ubicaciones con stock registrado',
        'returns' => 'Devoluciones clasificadas como merma',
        'billing' => 'Períodos de facturación U09',
    ];

    public function __construct(
        private readonly ExecutiveOperations $ops,
        private readonly ExecutiveFinance $money,
        private readonly ExecutiveOrders $orders,
        private readonly ExecutiveReceipts $receipts,
    ) {}

    public function index(Request $request, StockForecastService $forecast, TaskAccess $taskAccess)
    {
        [$scope, $filters, $clients, $warehouses] = $this->selection($request);
        $data = $this->ops->report($scope);
        $finance = $this->money->report($scope);
        $previous = $scope->previous();
        $items = $scope->clientId !== null && $scope->warehouseId === null
            ? Item::query()->where('client_id', $scope->clientId)->where('active', true)->orderBy('sku')->limit(200)->get(['id', 'sku', 'description'])
            : collect();
        $selected = isset($filters['item_id']) ? Item::query()->where('client_id', $scope->clientId)->where('active', true)
            ->findOrFail($filters['item_id']) : null;
        $projection = $selected ? $forecast->forecast($selected, leadTimeDays: (int) ($filters['lead_days'] ?? 0), safetyStockUnits: (int) ($filters['safety_units'] ?? 0)) : null;
        $query = $filters['detail'] ?? null;
        [$queue, $queueRows, $orders, $orderRows, $receipts, $receiptRows] = DB::transaction(fn () => [
            $this->ops->taskQueue($scope),
            $query === 'task_queue' ? $this->taskQueueDetail($scope, $request->user(), $filters['queue_state'] ?? null, $taskAccess) : null,
            $this->orders->summary($scope),
            $query === 'orders' ? $this->orderDetail($scope, $filters) : null,
            $this->receipts->summary($scope),
            $query === 'receipts' ? $this->receipts->detail(
                $scope, $request->user(), $filters['receipt_source'] ?? 'receipt',
                $filters['receipt_state'] ?? null, isset($filters['receipt_attribution']),
            ) : null,
        ]);

        return response()->view('executive.index', [
            'scope' => $scope, 'filters' => $filters, 'clients' => $clients, 'warehouses' => $warehouses,
            'data' => $data, 'finance' => $finance, 'previous' => $previous, 'previousOps' => $this->ops->movementTotals($previous),
            'previousFinance' => $this->money->report($previous), 'items' => $items, 'selected' => $selected, 'projection' => $projection,
            'detail' => $query, 'detailTitle' => self::DETAILS[$query] ?? null, 'detailRows' => $queueRows ?? $orderRows ?? $receiptRows ?? $this->detail($scope, $query, $finance),
            'queue' => $queue, 'orders' => $orders, 'receipts' => $receipts,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function validateCosts(Request $request, ExecutiveCostValidation $validation)
    {
        [$scope, $filters, $clients] = $this->selection($request);
        if ($scope->clientId === null || $scope->warehouseId !== null || $filters['from'] !== $filters['to']) {
            throw ValidationException::withMessages(['costs' => 'Selecciona un cliente, un único mes y todas las naves.']);
        }
        $request->validate(['costs' => ['required', 'file', 'max:64']]);
        $costs = $validation->inspect($scope, $request->file('costs')->get());

        return response()->view('executive.cost-validation', [
            'costs' => $costs, 'filters' => $filters, 'client' => $clients->firstWhere('id', $scope->clientId),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request): StreamedResponse
    {
        [$scope] = $this->selection($request);
        $data = $this->ops->report($scope);
        $finance = $this->money->report($scope);

        $queue = $this->ops->taskQueue($scope);
        $orders = $this->orders->summary($scope);
        $receipts = $this->receipts->summary($scope);

        return response()->streamDownload(static function () use ($scope, $data, $finance, $queue, $orders, $receipts): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            $write = static function (array $columns) use ($file): void {
                $safe = array_map(fn ($value) => is_string($value) && preg_match('/\A[\s\x00-\x1f]*[=+@-]/', $value) ? "'".$value : $value, $columns);
                fputcsv($file, $safe, ';', '"', '');
            };
            $write(['Desde', $scope->from->toDateString(), 'Hasta', $scope->until->subDay()->toDateString(), 'Cliente ID', $scope->clientId, 'Nave ID', $scope->warehouseId]);
            $write(['Mes', 'Unidades recibidas', 'Unidades expedidas', 'Recepciones con movimiento', 'Albaranes con movimiento']);
            foreach ($data['trend'] as $entry) {
                $write([$entry['month'], $entry['received_units'], $entry['shipped_units'], $entry['receipts'], $entry['dispatches']]);
            }
            $write(['Cliente', 'Nave', 'Entradas unidades', 'Salidas unidades']);
            foreach ($data['sites'] as $row) {
                $write([$row->client_name, $row->warehouse_name, $row->received_units, $row->shipped_units]);
            }
            $write(['Tareas cerradas', $data['tasks']['count'], 'Expediciones en plazo', $data['shipments']['on_time'], 'Denominador acreditado', $data['shipments']['measured']]);
            $write(['Incidencias operativas', $data['incidents']['tasks'], 'Incidencias de entrega', $data['incidents']['delivery'], 'Merma documentada unidades', $data['incidents']['discard_units']]);
            $write(['Ubicaciones actuales', $data['occupancy']['locations'], 'Unidades localizadas', $data['occupancy']['units']]);
            $write(['Ocupación · último registro', 'Palés de cierre', 'Clientes con registro']);
            foreach ($data['occupancy']['history'] as $day) {
                $write([substr($day->date, 0, 10), $day->pallets, $day->clients]);
            }
            $write(['Mes facturado', 'Cliente', 'Estado U09', 'Neto céntimos', 'Cobrado informado céntimos', 'Incidencias de precio/medición', 'Días pendientes', 'Documento']);
            foreach ($finance['periods'] as $row) {
                $write([$row['month'], $row['name'], $row['state'], $row['net_cents'], $row['paid_cents'], $row['issue_count'], $row['missing_days'], $row['reference']]);
            }
            $write(['Servicio', 'Conciliado céntimos', 'Consolidado pendiente céntimos', 'Borrador valorado céntimos']);
            foreach ($finance['services'] as $row) {
                $write([$row['service'], $row['invoiced'], $row['unbilled'], $row['draft']]);
            }
            $write(['Ingresos contabilizados del período', 'No disponible', 'Costes reales', 'No disponible', 'Rentabilidad', 'No disponible']);
            $write(['Cola de tareas al', $queue['at']->format('d/m/Y H:i:s'), ExecutiveScope::TIMEZONE]);
            $write(['Cliente', 'Nave', ...array_values($queue['states']), 'Total']);
            $write(['Total del ámbito', '', ...array_values($queue['counts']), $queue['total']]);
            foreach ($queue['sites'] as $row) {
                $write([$row['client_name'], $row['warehouse_name'], ...array_values($row['counts']), $row['total']]);
            }
            $write(['Pedidos por estado al', $orders['at']->format('d/m/Y H:i:s'), ExecutiveScope::TIMEZONE]);
            $write(['Pedidos sin nave única acreditada en el ámbito de clientes', $orders['unattributed']]);
            if ($orders['counts'] === null) {
                $write(['Pedidos atribuidos a la nave', 'No disponible']);
            } else {
                $write(['Cliente', ...array_values($orders['states']), 'Total pedidos']);
                $write(['Total pedidos del ámbito', ...array_values($orders['counts']), $orders['total']]);
                foreach ($orders['clients'] as $row) {
                    $write([$row['name'], ...array_values($row['counts']), $row['total']]);
                }
            }
            $write(['Recepciones por estado al', $receipts['at']->format('d/m/Y H:i:s'), ExecutiveScope::TIMEZONE]);
            $write(['Recepciones sin nave única acreditada en el ámbito de clientes', $receipts['unattributed']]);
            if ($receipts['counts'] === null) {
                $write(['Recepciones atribuidas a la nave', 'No disponible']);
            } else {
                $write(['Cliente', ...array_values($receipts['states']), 'Total recepciones']);
                $write(['Total recepciones del ámbito', ...array_values($receipts['counts']), $receipts['total']]);
                foreach ($receipts['clients'] as $row) {
                    if ($row['receipt_total'] > 0) {
                        $write([$row['name'], ...array_values($row['receipts']), $row['receipt_total']]);
                    }
                }
            }
            $write(['Avisos con unidades pendientes al', $receipts['at']->format('d/m/Y H:i:s'), ExecutiveScope::TIMEZONE]);
            $write(['Cliente', 'Avisos con unidades pendientes']);
            $write(['Total avisos pendientes del ámbito', $receipts['notices']]);
            foreach ($receipts['clients'] as $row) {
                if ($row['notices'] > 0) {
                    $write([$row['name'], $row['notices']]);
                }
            }
            fclose($file);
        }, 'cuadro-direccion-'.$scope->from->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function selection(Request $request): array
    {
        $actor = $request->user();
        abort_unless($actor?->active && $actor->canAccessRole(Role::ADMINISTRACION), 403);
        $data = $request->validate([
            'client_id' => ['nullable', 'integer', 'min:1'], 'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m'], 'to' => ['nullable', 'date_format:Y-m'],
            'detail' => ['nullable', Rule::in(array_keys(self::DETAILS))], 'item_id' => ['nullable', 'integer', 'min:1'],
            'lead_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'queue_state' => ['exclude_unless:detail,task_queue', 'nullable', Rule::in(array_keys(ExecutiveOperations::TASK_QUEUE_STATES))],
            'order_state' => ['exclude_unless:detail,orders', 'nullable', Rule::in(array_keys(WmsStatus::merchandiseRequestLabels()))],
            'order_attribution' => ['exclude_unless:detail,orders', 'nullable', Rule::in(['unattributed'])],
            'receipt_source' => ['exclude_unless:detail,receipts', 'nullable', Rule::in(['receipt', 'notice'])],
            'receipt_state' => ['exclude_unless:detail,receipts', 'prohibited_if:receipt_source,notice', 'nullable', Rule::in(array_keys(ExecutiveReceipts::STATES))],
            'receipt_attribution' => ['exclude_unless:detail,receipts', 'prohibited_if:receipt_source,notice', 'nullable', Rule::in(['unattributed'])],
            'safety_units' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);
        if ($actor->client_id !== null && isset($data['client_id'])) {
            abort_unless((int) $actor->client_id === (int) $data['client_id'], 404);
        }
        $client = isset($data['client_id']) ? (int) $data['client_id'] : ($actor->client_id === null ? null : (int) $actor->client_id);
        $warehouse = isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;
        $clients = Client::query()->when($actor->client_id !== null, fn ($query) => $query->whereKey($actor->client_id))->orderBy('name')->get(['id', 'name']);
        abort_if($client !== null && ! $clients->contains('id', $client), 404);
        $warehouses = Warehouse::query()->when($client !== null, fn ($query) => $query->where(fn ($query) => $query
            ->whereNull('client_id')->orWhere('client_id', $client)))->orderBy('name')->get(['id', 'name']);
        abort_if($warehouse !== null && ! $warehouses->contains('id', $warehouse), 404);

        $lastMonth = CarbonImmutable::now(ExecutiveScope::TIMEZONE)->startOfMonth()->subMonth();
        $from = CarbonImmutable::parse(($data['from'] ?? $lastMonth->format('Y-m')).'-01', ExecutiveScope::TIMEZONE);
        $until = CarbonImmutable::parse(($data['to'] ?? $lastMonth->format('Y-m')).'-01', ExecutiveScope::TIMEZONE)->addMonth();
        if ($from >= $until || $from->addMonths(12) < $until) {
            throw ValidationException::withMessages(['from' => 'Selecciona un intervalo de uno a doce meses.']);
        }
        abort_if(isset($data['item_id']) && ($client === null || $warehouse !== null), 404);
        $scope = new ExecutiveScope($client, $warehouse, $from, $until);
        $filters = array_filter([
            'client_id' => $client, 'warehouse_id' => $warehouse, 'from' => $from->format('Y-m'), 'to' => $until->subMonth()->format('Y-m'),
            'item_id' => $data['item_id'] ?? null, 'lead_days' => $data['lead_days'] ?? null, 'safety_units' => $data['safety_units'] ?? null, 'detail' => $data['detail'] ?? null,
            'queue_state' => $data['queue_state'] ?? null,
            'order_state' => $data['order_state'] ?? null, 'order_attribution' => $data['order_attribution'] ?? null,
            'receipt_source' => $data['receipt_source'] ?? null, 'receipt_state' => $data['receipt_state'] ?? null,
            'receipt_attribution' => $data['receipt_attribution'] ?? null,
        ], fn ($value) => $value !== null);

        return [$scope, $filters, $clients, $warehouses];
    }

    private function taskQueueDetail(ExecutiveScope $scope, User $actor, ?string $state, TaskAccess $taskAccess): LengthAwarePaginator
    {
        $page = $this->ops->openTasks($scope)->when($state !== null, fn ($rows) => $rows->where('queue_state', $state))
            ->orderByRaw('CASE WHEN created_at IS NULL THEN 1 ELSE 0 END')->orderBy('created_at')->orderBy('id')
            ->paginate(40, pageName: 'queue_page')->withQueryString()->fragment('detalle');
        $visible = $taskAccess->visible($actor)->whereIn('operational_tasks.id', $page->getCollection()->pluck('id'))
            ->pluck('operational_tasks.id');

        return $page->through(fn ($task) => (object) [
            'date' => $this->madridTime($task->created_at), 'type' => ExecutiveOperations::TASK_QUEUE_STATES[$task->queue_state],
            'concept' => str_replace(['-', '_'], ' ', $task->kind), 'measure' => $task->client_name.' · '.$task->warehouse_name,
            'reference' => 'Tarea #'.$task->id,
            'href' => $visible->contains((int) $task->id) ? route('operational-tasks.show', $task->id) : null,
        ]);
    }

    private function orderDetail(ExecutiveScope $scope, array $filters): LengthAwarePaginator
    {
        return $this->orders->detail($scope, $filters['order_state'] ?? null, isset($filters['order_attribution']))
            ->through(fn (MerchandiseRequest $order) => (object) [
                'date' => $order->created_at?->setTimezone(ExecutiveScope::TIMEZONE)->format('d/m/Y H:i'),
                'type' => $order->statusLabel(),
                'concept' => $order->client_name,
                'measure' => $order->warehouse_name ?? 'Sin nave única acreditada',
                'reference' => $order->referenceCode(),
                'href' => route('merchandise-requests.show', $order),
            ]);
    }

    private function detail(ExecutiveScope $scope, ?string $detail, array $finance): Collection
    {
        $rows = match ($detail) {
            'movements' => $this->ops->movements($scope)->orderByDesc('m.effective_at')->orderByDesc('m.id')->limit(40)
                ->get(['m.effective_at as date', 'm.movement_type as type', 'm.sku as concept', 'm.units_delta as measure', 'm.id as reference']),
            'tasks' => $this->ops->closedTasks($scope)->orderByDesc('t.closed_at')->limit(40)
                ->get(['t.closed_at as date', 't.kind as type', 't.source_type as concept', 't.version as measure', 't.id as reference']),
            'cutoffs' => $this->ops->shipmentOutcomes($scope)->orderByDesc('m.departure_date')->orderByDesc('d.id')->limit(40)->get()
                ->each(function ($row): void {
                    $row->date = CarbonImmutable::parse($row->date, ExecutiveScope::TIMEZONE)->format('d/m/Y');
                    $row->type = $this->madridTime($row->type);
                    $row->concept = $this->madridTime($row->concept);
                    $row->measure = ExecutiveOperations::SHIPMENT_OUTCOMES[$row->outcome];
                }),
            'task_incidents' => $this->ops->taskIncidents($scope)->orderByDesc('e.created_at')->limit(40)
                ->get(['e.created_at as date', 'e.action as type', 't.kind as concept', 't.status as measure', 't.id as reference']),
            'delivery_incidents' => $this->ops->deliveryIncidents($scope)->orderByDesc('e.created_at')->limit(40)
                ->get(['e.created_at as date', 'e.category as type', 's.goods_dispatch_id as concept', 'm.departure_date as measure', 'm.id as reference']),
            'occupied_locations' => $this->occupiedLocations($scope),
            'stock_days' => $scope->warehouseId !== null ? collect() : $scope->dates(
                $scope->client(DB::table('daily_operation_days as o')->join('clients as c', 'c.id', '=', 'o.client_id'), 'o.client_id'),
                'o.operation_date')->whereNotNull('o.expected_pallets_tomorrow')->orderByDesc('o.operation_date')->limit(40)
                ->get(['o.operation_date as date', 'c.name as type', 'o.opening_pallets as concept', 'o.expected_pallets_tomorrow as measure', 'o.id as reference']),
            'returns' => $scope->timestamps(
                $scope->operation(DB::table('return_lines as l')->join('return_cases as r', 'r.id', '=', 'l.return_case_id'), 'r.client_id', 'r.warehouse_id')
                    ->where('r.state', 'closed')->where('l.classification', 'discard'),
                'r.closed_at')->orderByDesc('r.closed_at')->limit(40)
                ->get(['r.closed_at as date', 'l.classification as type', 'l.description as concept', 'l.received_units as measure', 'r.id as reference']),
            'billing' => collect($finance['periods'])->reverse()->take(40)->map(fn ($row) => (object) [
                'date' => $row['month'], 'type' => $row['state'], 'concept' => $row['name'],
                'measure' => $row['net_cents'] === null ? '—' : BillingAmounts::format($row['net_cents'], 2).' €', 'reference' => $row['reference'],
                'href' => route('logistics-billing.index', ['client_id' => $row['client'], 'month' => $row['month']]),
            ]),
            default => collect(),
        };

        return $rows->map(function ($row) use ($detail, $scope): object {
            if ($detail === 'movements' && $scope->clientId !== null) {
                $row->href = route('traceability.movements.index', ['client_id' => $scope->clientId, 'warehouse_id' => $scope->warehouseId,
                    'date_from' => $scope->from->toDateString(), 'date_to' => $scope->until->subDay()->toDateString(), 'movement_type' => $row->type]);
            }
            if (in_array($detail, ['tasks', 'task_incidents'], true)) {
                $row->href = route('operational-tasks.show', $row->reference);
            }
            if ($detail === 'returns') {
                $row->href = route('returns.show', $row->reference);
            }
            if (in_array($detail, ['cutoffs', 'delivery_incidents'], true)) {
                $row->href = route('dispatch-manifests.show', $row->reference);
            }

            return $row;
        });
    }

    private function occupiedLocations(ExecutiveScope $scope): Collection
    {
        $totals = $this->ops->locatedStock($scope)->groupBy('l.id')->orderBy('l.id')->limit(40)
            ->selectRaw('l.id, SUM(p.quantity_units) as units')->get()->keyBy('id');

        return Location::query()->with('warehouse')->whereKey($totals->keys()->all())->orderBy('id')->get()->map(
            fn (Location $location): object => (object) [
                'date' => now(ExecutiveScope::TIMEZONE)->toDateString(),
                'type' => 'Saldo actual',
                'concept' => $location->fullDisplayLabel(),
                'measure' => (int) $totals[$location->id]->units,
                'reference' => $location->code,
                'href' => route('stock.index', ['client_id' => $scope->clientId, 'location_id' => $location->id]),
            ],
        );
    }

    private function madridTime(?string $timestamp): ?string
    {
        return $timestamp === null ? null : CarbonImmutable::parse($timestamp, 'UTC')
            ->setTimezone(ExecutiveScope::TIMEZONE)->format('d/m/Y H:i');
    }
}
