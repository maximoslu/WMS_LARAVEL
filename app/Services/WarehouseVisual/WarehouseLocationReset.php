<?php

namespace App\Services\WarehouseVisual;

use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WarehouseLocationReset
{
    public const BACKUP = '__reinicio_ubicaciones';

    public const FROM_PLAN = 'plan';

    public const LATER = 'later';

    public function __construct(
        private readonly WarehouseDesigner $designer,
        private readonly DesignerGeometry $geometry,
    ) {}

    public static function allows(?User $actor): bool
    {
        return $actor?->active && $actor->isSuperAdmin() && $actor->client_id === null;
    }

    public function preview(User $actor, Warehouse $warehouse, string $mode, int $version): array
    {
        abort_unless(self::allows($actor), 403);

        return DB::transaction(function () use ($actor, $warehouse, $mode, $version): array {
            $site = Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($warehouse->id);
            $plan = $this->plan($site, $mode, $version);

            return [
                'warehouse' => $site->only(['id', 'name', 'code']),
                'retire' => $plan['locations']->pluck('code')->values(),
                'create' => array_column($plan['new'], 'code'),
                'stock' => $plan['stock']->count(),
                'defaults' => $plan['defaults']->count(),
                'unlocated' => $plan['unlocated'],
                'blockers' => $plan['blockers'],
                'token' => Crypt::encryptString(now()->addMinutes(15)->timestamp.':'.$this->digest($actor, $site, $mode, $plan)),
            ];
        }, 3);
    }

    public function execute(User $actor, Warehouse $warehouse, string $mode, int $version, string $token, string $confirmation): array
    {
        abort_unless(self::allows($actor), 403);

        return DB::transaction(function () use ($actor, $warehouse, $mode, $version, $token, $confirmation): array {
            $site = Warehouse::query()->where('active', true)->lockForUpdate()->findOrFail($warehouse->id);
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless(self::allows($user), 403);
            $plan = $this->plan($site, $mode, $version);
            abort_unless($confirmation === $site->code, 422, 'El código de confirmación no coincide con esta nave.');
            try {
                [$expires, $digest] = explode(':', Crypt::decryptString($token), 2);
            } catch (DecryptException) {
                abort(409, 'La previsualización no es válida. Vuelve a revisar.');
            }
            abort_unless(now()->timestamp <= (int) $expires && hash_equals($this->digest($user, $site, $mode, $plan), $digest),
                409, 'La previsualización caducó o el plano, el catálogo o las operaciones cambiaron. Vuelve a revisar.');
            abort_if($plan['blockers'] !== [], 422, 'Resuelve las operaciones pendientes antes de reiniciar.');

            $number = $plan['published'] + 1;
            $backup = $this->record($site, $user, self::BACKUP, $number, [
                'payload' => Crypt::encryptString(json_encode([
                    'format' => 1,
                    'warehouse' => $site->id,
                    'mode' => $mode,
                    'draft' => $plan['previous']['document'],
                    'draft_version' => $version,
                    'published_version' => $plan['published'],
                    'last_movement' => (int) DB::table('inventory_movements')->max('id'),
                    'locations' => $plan['locations']->values()->all(),
                    'stock' => $plan['stock']->values()->all(),
                    'defaults' => $plan['defaults']->values()->all(),
                ], JSON_THROW_ON_ERROR)),
            ]);

            foreach ($plan['locations']->pluck('id')->chunk(500) as $ids) {
                DB::table('locations')->where('warehouse_id', $site->id)->whereIn('id', $ids)
                    ->update(['active' => false, 'catalog_version' => DB::raw('id')]);
            }
            foreach ($plan['stock']->pluck('id')->chunk(500) as $ids) {
                DB::table('stock_pallets')->whereIn('id', $ids)
                    ->update(['location_id' => null, 'location_text' => null, 'unlocated_warehouse_id' => $site->id]);
            }
            foreach ($plan['defaults']->pluck('id')->chunk(500) as $ids) {
                DB::table('items')->whereIn('id', $ids)->update(['default_location_id' => null]);
            }

            $spec = $plan['document'];
            $links = [];
            foreach ($plan['new'] as $entry) {
                $attributes = Arr::only($entry, ['code', 'name', 'aisle', 'rack', 'level', 'position']);
                if ($attributes['aisle'] === '00') {
                    unset($attributes['aisle']);
                }
                $location = $site->locations()->create($attributes + ['active' => true]);
                $links[$entry['key']] = $location->id;
            }
            $spec['links'] = collect($links)->map(fn (int $id, string $key) => ['key' => $key, 'location_id' => $id])->values()->all();
            $published = $plan['geometry'];
            $published['features'] = WarehouseDesigner::catalogFeatures($published['features'], $links);
            $this->record($site, $user, '', $number, $published + ['catalog_changes' => []]);
            $draft = ['document' => $spec];
            if ($mode === self::FROM_PLAN) {
                $draft['published_version'] = $number;
            }
            $this->record($site, $user, WarehouseDesigner::DRAFT, $version + 1, $draft);

            return ['retired' => $plan['locations']->count(), 'created' => count($links),
                'unlocated' => $plan['stock']->count(), 'backup' => $backup->id, 'published_version' => $number];
        }, 3);
    }

    private function plan(Warehouse $site, string $mode, int $version): array
    {
        $current = $this->designer->open($site, null);
        abort_unless($current['latest'] === $version, 409, 'Abre el borrador vigente y repite la revisión.');
        $document = $current['document'];
        $document['pattern'] = DesignerCodes::STANDARD;
        $document['links'] = [];
        foreach ($document['objects'] as &$object) {
            if (DesignerCodes::family($object['type']) !== '') {
                unset($object['code']);
            }
        }
        unset($object);
        $document['overrides'] = array_values(array_filter(array_map(
            fn (array $override) => ['key' => $override['key'], 'code' => null, 'name' => $override['name'] ?? null],
            $document['overrides'] ?? [],
        ), fn (array $override) => filled($override['name'])));

        $document = $this->geometry->validate($document);
        $geometry = $this->geometry->project($document, $site->code);
        $new = $mode === self::FROM_PLAN
            ? array_values(array_filter($geometry['features'], fn (array $feature) => $feature['type'] === 'slot'))
            : [];
        $codes = array_column($new, 'code');
        if ($mode === self::FROM_PLAN && ($codes === [] || count($codes) !== count(array_unique($codes)))) {
            throw ValidationException::withMessages(['mode' => 'El plano debe contener posiciones MAXIMO con códigos únicos.']);
        }

        $locations = $site->locations()->orderBy('id')->lockForUpdate()->get(['id', 'code', 'active', 'catalog_version']);
        $scope = Location::query()->where('warehouse_id', $site->id)->catalog()->select('id');
        $stockScope = StockPallet::query()->inWarehouse($site->id)->toBase();
        $stock = (clone $stockScope)->whereIn('location_id', clone $scope)->orderBy('id')->lockForUpdate()->get();
        $defaults = DB::table('items')->whereIn('default_location_id', clone $scope)->orderBy('id')->lockForUpdate()->get(['id', 'default_location_id']);
        $blockers = $this->blockers($site, $scope, $stockScope);
        if ($locations->isEmpty() && $new === []) {
            $blockers['El catálogo ya está vacío'] = 1;
        }

        return ['previous' => $current, 'published' => $current['published_version'], 'document' => $document,
            'geometry' => $geometry, 'new' => $new, 'locations' => $locations, 'stock' => $stock,
            'defaults' => $defaults, 'unlocated' => (clone $stockScope)->whereNull('location_id')->count(), 'blockers' => $blockers];
    }

    private function blockers(Warehouse $site, Builder $locations, Query $stock): array
    {
        $batches = (clone $stock)->select('id');
        $unitIds = DB::table('logistic_units')->whereIn('stock_pallet_id', clone $batches)->select('id');
        $dispatches = DB::table('goods_dispatches')->whereIn('status', ['draft', 'preparing'])->whereIn('id',
            DB::table('goods_dispatch_lines')->where(function (Query $lines) use ($batches): void {
                $lines->whereIn('stock_pallet_id', clone $batches)->orWhereIn('id', DB::table('goods_dispatch_line_allocations')
                    ->whereIn('stock_pallet_id', clone $batches)->select('goods_dispatch_line_id'));
            })->select('goods_dispatch_id')
        );
        $orders = DB::table('merchandise_requests')->whereIn('status', ['pending', 'preparing', 'partially_fulfilled'])
            ->whereIn('id', DB::table('merchandise_request_lines')->whereIn('stock_pallet_id', clone $batches)->select('merchandise_request_id'));
        $receipts = DB::table('goods_receipts')
            ->whereIn('status', [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW])
            ->where(fn (Query $query) => $query
                ->whereIn('id', DB::table('goods_receipt_lines')->whereIn('location_id', clone $locations)->select('goods_receipt_id'))
                ->orWhereIn('inbound_notice_id', DB::table('inbound_notices')->where('warehouse_id', $site->id)->select('id')));
        $checks = [
            'Reservas activas' => DB::table('stock_reservations')->where('remaining_units', '>', 0)
                ->where(fn (Query $query) => $query->whereIn('stock_pallet_id', clone $batches)->orWhereIn('logistic_unit_id', $unitIds)),
            'Tareas abiertas' => DB::table('operational_tasks')->where('warehouse_id', $site->id)->where('status', '<>', OperationalTask::CLOSED),
            'Pedidos pendientes con partidas vinculadas' => $orders,
            'Entradas pendientes' => $receipts,
            'Expediciones pendientes' => $dispatches,
            'Packing pendiente' => DB::table('packing_jobs')->where('warehouse_id', $site->id)->whereIn('state', ['pending', 'packed']),
            'Cuarentenas pendientes o retenidas' => DB::table('receipt_quarantine_cases')->where('warehouse_id', $site->id)->whereIn('status', ['pending', 'held']),
            'Inventarios abiertos' => DB::table('stock_inventory_sessions')->where('status', 'in_progress')->whereIn('id',
                DB::table('stock_inventory_locations')->whereIn('location_id', clone $locations)->select('stock_inventory_session_id')),
        ];

        $blockers = [];
        foreach ($checks as $label => $query) {
            $total = $query->orderBy('id')->lockForUpdate()->pluck('id')->count();
            if ($total > 0) {
                $blockers[$label] = $total;
            }
        }
        $protected = DB::table('pilot_protected_locations')->where('warehouse_id', $site->id)
            ->whereIn('location_id', (clone $locations)->toBase())->lockForUpdate()->pluck('location_id')->count();
        if ($protected > 0) {
            $blockers['Ubicaciones protegidas por un piloto'] = $protected;
        }

        return $blockers;
    }

    private function digest(User $actor, Warehouse $site, string $mode, array $plan): string
    {
        return hash('sha256', json_encode([$actor->id, $site->id, $site->code, $mode, $plan], JSON_THROW_ON_ERROR));
    }

    private function record(Warehouse $site, User $actor, string $scenario, int $version, array $geometry): WarehousePlanRevision
    {
        return WarehousePlanRevision::query()->create([
            'warehouse_id' => $site->id, 'created_by' => $actor->id,
            'scenario' => $scenario, 'version' => $version, 'geometry' => $geometry,
        ]);
    }
}
