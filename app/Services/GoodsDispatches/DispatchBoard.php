<?php

namespace App\Services\GoodsDispatches;

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DispatchBoard
{
    private const STATES = [
        'planned' => 'Sin salida asignada',
        'prepared' => 'Preparada',
        'loading' => 'Carga parcial',
        'loaded' => 'Cargada',
        'sent' => 'Expedida',
        'delivered' => 'Entregada',
        'cancelled' => 'Anulada',
    ];

    private const STAGE_SQL = "CASE
        WHEN d.id IS NULL THEN 'planned'
        WHEN d.status = 'cancelled' THEN 'cancelled'
        WHEN s.delivered_at IS NOT NULL THEN 'delivered'
        WHEN d.sent_at IS NOT NULL OR d.status IN ('sent', 'completed') THEN 'sent'
        WHEN m.signed_at IS NOT NULL THEN 'loaded'
        WHEN EXISTS (SELECT 1 FROM dispatch_manifest_units u
            WHERE u.dispatch_manifest_shipment_id = s.id AND u.verified_at IS NOT NULL) THEN 'loading'
        ELSE 'prepared' END";

    public function __construct(
        private readonly TaskAccess $access,
        private readonly TransportDispatchLookup $lookup,
    ) {}

    public function data(Request $request, User $actor): array
    {
        $filters = $request->validate([
            'scope' => ['nullable', 'string', 'max:45'],
            'client_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'carga' => ['nullable', Rule::in(['pending', 'loading', 'complete'])],
            'stage' => ['nullable', Rule::in(array_keys(self::STATES))],
            'carrier' => ['nullable', 'string', 'max:120'],
            'plate' => ['nullable', 'string', 'max:20'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'referencia' => ['nullable', 'string', 'max:60'],
        ]);
        if (isset($filters['date_from'], $filters['date_to']) && $filters['date_from'] > $filters['date_to']) {
            throw ValidationException::withMessages([
                'date_to' => 'La fecha final debe ser igual o posterior a la inicial.',
            ]);
        }

        $canViewAll = $actor->client_id === null && $actor->canAccessRole(Role::ADMINISTRACION);
        $global = ($filters['scope'] ?? null) === 'all';
        abort_if($global && ! $canViewAll, 404);
        $superGlobal = $actor->isSuperAdmin() && $actor->client_id === null;
        $pairs = $this->operatingScopes($actor);
        if (! $global && filled($filters['scope'] ?? null)) {
            $legacyScope = $pairs->firstWhere('key', $filters['scope']);
            abort_unless($legacyScope, 404);
            $filters['client_id'] = $legacyScope['client_id'];
            $filters['warehouse_id'] = $legacyScope['warehouse_id'];
        }

        $clients = Client::query()->where('active', true)
            ->when(! $global && ! $actor->isSuperAdmin(), fn (Builder $query) => $query->whereIn('id', $pairs->pluck('client_id')))
            ->when($actor->client_id !== null, fn (Builder $query) => $query->whereKey($actor->client_id))
            ->orderBy('name')->pluck('name', 'id');
        $warehouses = Warehouse::query()->where('active', true)
            ->when(! $global, fn (Builder $query) => $query->whereIn('id', $pairs->pluck('warehouse_id')))
            ->orderBy('name')->pluck('name', 'id');
        abort_if(isset($filters['client_id']) && ! $clients->has($filters['client_id']), 404);
        abort_if(isset($filters['warehouse_id']) && ! $warehouses->has($filters['warehouse_id']), 404);

        $pairSelection = $pairs->filter(fn (array $pair): bool => (! isset($filters['client_id']) || $pair['client_id'] === (int) $filters['client_id'])
            && (! isset($filters['warehouse_id']) || $pair['warehouse_id'] === (int) $filters['warehouse_id']));
        $scope = $pairSelection->count() === 1 ? $pairSelection->first() : null;
        $services = $scope === null ? collect() : DispatchTransportService::query()->where('client_id', $scope['client_id'])
            ->where('warehouse_id', $scope['warehouse_id'])->orderBy('service')->get();
        $load = $filters['carga'] ?? null;
        $reference = mb_strtoupper(trim($filters['referencia'] ?? ''));
        $filters['referencia'] = $reference;

        $manifestRows = $this->manifestRows($actor, $filters, $global);
        $manifests = $this->manifests(clone $manifestRows, $filters);
        $pending = $this->pending($actor, $filters);
        $history = $this->history($actor, $filters, $global || $superGlobal);
        $cutoffs = $this->cutoffs(clone $manifestRows);
        $hasAdditionalSearchFilters = collect(['stage', 'date', 'date_from', 'date_to', 'carga', 'carrier', 'plate'])
            ->contains(fn (string $key): bool => filled($filters[$key] ?? null));
        $documents = $scope === null || $reference === '' || $hasAdditionalSearchFilters
            ? null
            : $this->lookup->search($scope['client_id'], $scope['warehouse_id'], $reference)
                ->paginate(20, ['*'], 'documentos')->withQueryString();

        return compact('clients', 'warehouses', 'scope', 'services', 'load', 'reference', 'filters', 'global', 'canViewAll', 'manifests',
            'pending', 'history', 'cutoffs', 'documents') + ['states' => self::STATES, 'operatingScopes' => $pairs->keyBy('key')];
    }

    private function operatingScopes(User $actor): Collection
    {
        if ($actor->isSuperAdmin()) {
            $pairs = Warehouse::query()->from('warehouses as w')->crossJoin('clients as c')
                ->where('w.active', true)->where('c.active', true)
                ->where(fn (Builder $query) => $query->whereNull('w.client_id')->orWhereColumn('w.client_id', 'c.id'))
                ->when($actor->client_id !== null, fn (Builder $query) => $query->where('c.id', $actor->client_id))
                ->get(['c.id as client_id', 'w.id as warehouse_id']);
        } else {
            $pairs = $this->access->withinScopes(OperationalTaskScope::query()->where('user_id', $actor->id)->where('enabled', true),
                $actor, 'operational_task_scopes')->get(['client_id', 'warehouse_id']);
        }

        return $pairs->toBase()->map(fn ($pair): array => [
            'key' => $pair->client_id.'-'.$pair->warehouse_id,
            'client_id' => (int) $pair->client_id,
            'warehouse_id' => (int) $pair->warehouse_id,
        ])->unique('key')->values();
    }

    private function pending(User $actor, array $filters)
    {
        // A vehicle can take a prepared departure only when all positive allocations have one known origin.
        $warehouse = 'CASE WHEN stock.location_id IS NULL THEN stock.unlocated_warehouse_id ELSE location.warehouse_id END';
        $origins = DB::table('goods_dispatch_line_allocations as allocation')
            ->join('goods_dispatch_lines as line', 'line.id', '=', 'allocation.goods_dispatch_line_id')
            ->join('goods_dispatches as dispatch', 'dispatch.id', '=', 'line.goods_dispatch_id')
            ->leftJoin('stock_pallets as stock', fn ($join) => $join->on('stock.id', '=', 'allocation.stock_pallet_id')
                ->on('stock.client_id', '=', 'dispatch.client_id'))
            ->leftJoin('locations as location', 'location.id', '=', 'stock.location_id')
            ->where('dispatch.status', GoodsDispatch::STATUS_PREPARING)->whereNull('dispatch.stock_applied_at')
            ->where(fn (Query $quantity) => $quantity->where('allocation.loaded_pallets', '>', 0)->orWhere('allocation.loaded_partial_units', '>', 0))
            ->groupBy('dispatch.id', 'dispatch.client_id')
            ->havingRaw("COUNT(DISTINCT $warehouse) = 1 AND COUNT($warehouse) = COUNT(*)")
            ->selectRaw("dispatch.id as dispatch_id, dispatch.client_id, MIN($warehouse) as warehouse_id");

        $query = $this->access->withinScopes($this->records()->joinSub($origins, 'origin', 'origin.dispatch_id', '=', 'goods_dispatches.id'),
            $actor, 'origin')
            ->join('warehouses as origin_warehouse', 'origin_warehouse.id', '=', 'origin.warehouse_id')
            ->where('goods_dispatches.status', GoodsDispatch::STATUS_PREPARING)->whereNull('goods_dispatches.stock_applied_at')
            ->whereNull('goods_dispatches.deca_document_id')->whereDoesntHave('manifestShipment')
            ->whereDoesntHave('lines', fn (Builder $line) => $line->whereNull('confirmed_at'))
            ->when(filled($filters['stage'] ?? null) && $filters['stage'] !== 'prepared', fn (Builder $records) => $records->whereRaw('1 = 0'))
            ->when(filled($filters['carrier'] ?? null) || filled($filters['plate'] ?? null), fn (Builder $records) => $records->whereRaw('1 = 0'))
            ->addSelect(['origin.warehouse_id as board_warehouse_id', 'origin_warehouse.name as board_warehouse_name']);
        $this->filters($query, $filters, 'goods_dispatches.client_id', 'origin.warehouse_id', 'goods_dispatches.created_at', localTimestamp: true);

        return $query->latest('goods_dispatches.id')->paginate(15, ['*'], 'salidas')->withQueryString()->fragment('pendientes-expediciones');
    }

    private function history(User $actor, array $filters, bool $readGlobally)
    {
        $origin = 'COALESCE(movement.from_warehouse_id, movement.warehouse_id)';
        $ledger = $this->dispatchMovements()->groupBy('movement.source_id', 'movement.client_id')
            ->selectRaw("movement.source_id as dispatch_id, movement.client_id, COUNT(DISTINCT $origin) as warehouse_count,
                CASE WHEN COUNT(DISTINCT $origin) = 1 AND COUNT($origin) = COUNT(*) THEN MIN($origin) END as warehouse_id,
                -SUM(movement.units_delta) as units");
        $warehouse = 'COALESCE(board_manifest.warehouse_id, ledger.warehouse_id)';
        $date = 'COALESCE(goods_dispatches.sent_at, goods_dispatches.completed_at, goods_dispatches.stock_applied_at)';
        $query = $this->records()
            ->leftJoin('dispatch_manifest_shipments as board_shipment', 'board_shipment.goods_dispatch_id', '=', 'goods_dispatches.id')
            ->leftJoin('dispatch_manifests as board_manifest', fn ($join) => $join->on('board_manifest.id', '=', 'board_shipment.dispatch_manifest_id')
                ->on('board_manifest.client_id', '=', 'goods_dispatches.client_id'))
            ->leftJoin('dispatch_transport_services as board_service', fn ($join) => $join
                ->on('board_service.id', '=', 'board_manifest.transport_service_id')->on('board_service.client_id', '=', 'board_manifest.client_id')
                ->on('board_service.warehouse_id', '=', 'board_manifest.warehouse_id'))
            ->leftJoinSub($ledger, 'ledger', fn ($join) => $join->on('ledger.dispatch_id', '=', 'goods_dispatches.id')
                ->on('ledger.client_id', '=', 'goods_dispatches.client_id'))
            ->leftJoin('warehouses as origin_warehouse', fn ($join) => $join->on('origin_warehouse.id', '=', DB::raw($warehouse))
                ->where(fn ($pair) => $pair->whereNull('origin_warehouse.client_id')->orWhereColumn('origin_warehouse.client_id', 'goods_dispatches.client_id')))
            ->where(fn (Builder $rows) => $rows->whereNull('board_shipment.id')->orWhere(fn (Builder $valid) => $valid->whereNotNull('board_service.id')->whereNotNull('origin_warehouse.id')))
            ->whereIn('goods_dispatches.status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED]);

        if (! $readGlobally) {
            $query->where(function (Builder $visible) use ($actor): void {
                $visible->where(fn (Builder $assigned) => $this->access->withinScopes(
                    $assigned->whereNotNull('board_manifest.id'), $actor, 'board_manifest'))
                    ->orWhere(fn (Builder $classic) => $this->access->withinScopes(
                        $classic->whereNull('board_shipment.id')->whereNotNull('goods_dispatches.stock_applied_at'), $actor, 'ledger'));
            });
        }
        // Global readers can see an ambiguous historical departure without asserting its warehouse.
        if (isset($filters['warehouse_id'])) {
            $query->where(function (Builder $locations) use ($filters, $readGlobally, $origin): void {
                $locations->where('origin_warehouse.id', (int) $filters['warehouse_id']);
                if ($readGlobally) {
                    $locations->orWhere(fn (Builder $multiple) => $multiple->whereNull('board_shipment.id')
                        ->whereNull('ledger.warehouse_id')->whereExists($this->dispatchMovements()->selectRaw('1')
                        ->join('warehouses as compatible_origin', fn ($join) => $join->on('compatible_origin.id', '=', DB::raw($origin))
                            ->where(fn ($pair) => $pair->whereNull('compatible_origin.client_id')->orWhereColumn('compatible_origin.client_id', 'movement.client_id')))
                        ->whereColumn('movement.source_id', 'goods_dispatches.id')->whereColumn('movement.client_id', 'goods_dispatches.client_id')
                        ->where(DB::raw($origin), (int) $filters['warehouse_id'])));
                }
            });
        }
        $this->filters($query, array_diff_key($filters, ['warehouse_id' => true]), 'goods_dispatches.client_id', DB::raw($warehouse), DB::raw($date), localTimestamp: true);
        $query->when($filters['stage'] ?? null, function (Builder $rows, string $stage): void {
            match ($stage) {
                'sent' => $rows->whereNull('board_shipment.delivered_at'),
                'delivered' => $rows->whereNotNull('board_shipment.delivered_at'),
                default => $rows->whereRaw('1 = 0'),
            };
        })
            ->when($filters['plate'] ?? null, fn (Builder $rows, string $plate) => $rows->where(fn (Builder $matches) => $matches->where('board_manifest.vehicle_plate', 'like', $this->pattern($plate))
                ->orWhere('goods_dispatches.transport_data->tractor_plate', 'like', $this->pattern($plate))))
            ->when($filters['carrier'] ?? null, fn (Builder $rows, string $carrier) => $rows->where(fn (Builder $matches) => $matches->whereHas('manifestShipment.manifest.transportService', fn (Builder $service) => $service
                ->where(fn (Builder $match) => $match->where('carrier_name', 'like', $this->pattern($carrier))
                    ->orWhere('service', 'like', $this->pattern($carrier))))
                ->orWhere('goods_dispatches.transport_data->carrier_name', 'like', $this->pattern($carrier))))
            ->addSelect('origin_warehouse.name as board_warehouse_name', 'ledger.warehouse_count as board_warehouse_count',
                'ledger.units as board_units')
            ->selectRaw("origin_warehouse.id as board_warehouse_id, $date as board_date");

        return $query->orderByDesc(DB::raw($date))->latest('goods_dispatches.id')
            ->paginate(20, ['*'], 'historico')->withQueryString()->fragment('historico-expediciones');
    }

    private function dispatchMovements(): Query
    {
        return DB::table('inventory_movements as movement')
            ->where('movement.source_type', (new GoodsDispatch)->getMorphClass())
            ->where('movement.movement_type', InventoryMovement::DISPATCH)->where('movement.units_delta', '<', 0)
            ->whereNotExists(fn (Query $reversal) => $reversal->selectRaw('1')->from('inventory_movements as reversal')
                ->whereColumn('reversal.reversal_of_id', 'movement.id')->where('reversal.movement_type', InventoryMovement::REVERSAL));
    }

    private function records(): Builder
    {
        return GoodsDispatch::query()->select('goods_dispatches.*')->with([
            'client', 'merchandiseRequest.client', 'manifestShipment.manifest.transportService',
            'manifestShipment.units', 'lines.allocations', 'decaDocument',
        ])->where(fn (Builder $valid) => $valid->whereNull('goods_dispatches.merchandise_request_id')
            ->orWhereHas('merchandiseRequest', fn (Builder $order) => $order->whereColumn('merchandise_requests.client_id', 'goods_dispatches.client_id')));
    }

    private function manifestRows(User $actor, array $filters, bool $global): Query
    {
        $rows = DB::table('dispatch_manifests as m')
            ->join('dispatch_transport_services as t', fn ($join) => $join->on('t.id', '=', 'm.transport_service_id')
                ->on('t.client_id', '=', 'm.client_id')->on('t.warehouse_id', '=', 'm.warehouse_id'))
            ->join('warehouses as w', fn ($join) => $join->on('w.id', '=', 'm.warehouse_id')
                ->where(fn ($pair) => $pair->whereNull('w.client_id')->orWhereColumn('w.client_id', 'm.client_id')))
            ->leftJoin('dispatch_manifest_shipments as s', 's.dispatch_manifest_id', '=', 'm.id')
            ->leftJoin('goods_dispatches as d', fn ($join) => $join->on('d.id', '=', 's.goods_dispatch_id')->on('d.client_id', '=', 'm.client_id'))
            ->where(fn (Query $valid) => $valid->whereNull('s.id')->orWhereNotNull('d.id'));
        if (! $global) {
            $this->access->withinScopes($rows, $actor, 'm');
        }
        $this->filters($rows, $filters, 'm.client_id', 'm.warehouse_id', 'm.departure_date', 'd');
        $rows->when($filters['plate'] ?? null, fn (Query $query, string $value) => $query->where('m.vehicle_plate', 'like', $this->pattern($value)))
            ->when($filters['carrier'] ?? null, fn (Query $query, string $value) => $query->where(fn (Query $match) => $match
                ->where('t.carrier_name', 'like', $this->pattern($value))->orWhere('t.service', 'like', $this->pattern($value))))
            ->when($filters['stage'] ?? null, fn (Query $query, string $stage) => $query->whereRaw(self::STAGE_SQL.' = ?', [$stage]));

        return $rows;
    }

    private function manifests(Query $rows, array $filters)
    {
        $load = $filters['carga'] ?? null;
        $explicit = filled($filters['stage'] ?? null) || filled($filters['referencia']) || $load === 'complete';
        $ids = (clone $rows)->when(! $explicit, fn (Query $ongoing) => $ongoing->where(fn (Query $active) => $active->whereNull('s.id')->orWhere(fn (Query $pending) => $pending->whereNull('d.sent_at')
            ->whereNotIn('d.status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED, GoodsDispatch::STATUS_CANCELLED]))))
            ->select('m.id');
        $matches = filled($filters['referencia']) || filled($filters['stage'] ?? null)
            ? (clone $rows)->whereNotNull('s.id')->select('s.id')
            : null;

        return DispatchManifest::query()->whereIn('id', $ids)->with('transportService.warehouse')
            ->when($matches !== null, fn (Builder $manifests) => $manifests->with([
                'shipments' => fn ($shipment) => $shipment->whereIn('id', $matches)->with(['units', 'dispatch.merchandiseRequest']),
            ]))
            ->when($load === 'pending', fn (Builder $query) => $query->whereNull('signed_at')->whereDoesntHave('units', fn (Builder $unit) => $unit->whereNotNull('verified_at')))
            ->when($load === 'loading', fn (Builder $query) => $query->whereNull('signed_at')->whereHas('units', fn (Builder $unit) => $unit->whereNotNull('verified_at')))
            ->when($load === 'complete', fn (Builder $query) => $query->whereNotNull('signed_at'))
            ->withCount([
                'shipments', 'units',
                'units as verified_count' => fn (Builder $query) => $query->whereNotNull('dispatch_manifest_units.verified_at'),
                'shipments as pending_departure_count' => fn (Builder $shipments) => $shipments->whereHas('dispatch', fn (Builder $dispatch) => $dispatch
                    ->whereColumn('goods_dispatches.client_id', 'dispatch_manifests.client_id')->whereNull('goods_dispatches.sent_at')
                    ->whereNotIn('goods_dispatches.status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_CANCELLED, GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])),
            ])
            ->latest('departure_date')->latest('id')->paginate(15, ['*'], 'manifiestos')->withQueryString()->fragment('en-curso-expediciones');
    }

    private function cutoffs(Query $base): array
    {
        $now = now();
        $base->whereNotNull('d.id')->whereNotNull('m.cutoff_at')->whereNotIn('d.status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_CANCELLED]);
        $sent = (clone $base)->whereNotNull('d.sent_at');
        $pending = (clone $base)->whereNull('d.sent_at');
        $delayed = (clone $pending)->where('m.cutoff_at', '<=', $now);
        $risk = (clone $pending)->where('m.cutoff_at', '>', $now)->where('m.cutoff_at', '<=', $now->copy()->addHour());

        return [
            'total' => $sent->count(),
            'on_time' => (clone $sent)->whereColumn('d.sent_at', '<=', 'm.cutoff_at')->count(),
            'pending_count' => $pending->count(),
            'delayed_count' => $delayed->count(),
            'risk_count' => $risk->count(),
            'rows' => (clone $pending)->where('m.cutoff_at', '<=', $now->copy()->addHour())->orderBy('m.cutoff_at')
                ->limit(20)->get(['m.id', 'm.client_id', 'm.warehouse_id', 'm.vehicle_plate', 'm.cutoff_at', 'd.dispatch_number', 'd.merchandise_request_id'])
                ->each(fn ($row) => $row->minutes_remaining = max(0, (int) ceil($now->diffInMinutes(CarbonImmutable::parse($row->cutoff_at), false)))),
        ];
    }

    private function filters(Builder|Query $query, array $filters, string $client, mixed $warehouse, mixed $date, string $dispatch = 'goods_dispatches', bool $localTimestamp = false): void
    {
        $start = $filters['date_from'] ?? $filters['date'] ?? null;
        $end = $filters['date_to'] ?? $filters['date'] ?? null;
        $from = $start === null ? null : CarbonImmutable::parse($start, 'Europe/Madrid');
        $until = $end === null ? null : CarbonImmutable::parse($end, 'Europe/Madrid')->addDay();

        $query->when($filters['client_id'] ?? null, fn ($rows, $value) => $rows->where($client, (int) $value))
            ->when($filters['warehouse_id'] ?? null, fn ($rows, $value) => $rows->where($warehouse, (int) $value))
            ->when($from, fn ($rows, CarbonImmutable $value) => $rows->where($date, '>=', $localTimestamp ? $value->utc()->toDateTimeString() : $value->toDateString()))
            ->when($until, fn ($rows, CarbonImmutable $value) => $rows->where($date, '<', $localTimestamp ? $value->utc()->toDateTimeString() : $value->toDateString()))
            ->when($filters['referencia'] ?? null, function ($records, string $reference) use ($dispatch): void {
                $records->where(function ($matches) use ($dispatch, $reference): void {
                    $matches->where("$dispatch.dispatch_number", 'like', $this->pattern($reference));
                    if (preg_match('/^SAL-(\d{6,18})$/D', $reference, $number) === 1) {
                        $matches->orWhere(fn ($legacy) => $legacy->whereNull("$dispatch.dispatch_number")->where("$dispatch.id", (int) $number[1]));
                    }
                    $matches->orWhereExists(function (Query $order) use ($dispatch, $reference): void {
                        $order->from('merchandise_requests as order_reference')->selectRaw('1')
                            ->whereColumn('order_reference.client_id', "$dispatch.client_id")
                            ->whereColumn('order_reference.id', "$dispatch.merchandise_request_id")
                            ->where(function (Query $code) use ($reference): void {
                                $code->where('order_reference.portal_reference', 'like', $this->pattern($reference))
                                    ->orWhere('order_reference.delivery_reference', 'like', $this->pattern($reference));
                                if (Schema::hasColumn('merchandise_requests', 'request_code')) {
                                    $code->orWhere('order_reference.request_code', 'like', $this->pattern($reference));
                                }
                                if (preg_match('/^SOL-(\d{6,18})$/D', $reference, $number) === 1) {
                                    $code->orWhere('order_reference.id', (int) $number[1]);
                                }
                            });
                    });
                });
            });
    }

    private function pattern(string $term): string
    {
        return '%'.trim($term).'%';
    }
}
