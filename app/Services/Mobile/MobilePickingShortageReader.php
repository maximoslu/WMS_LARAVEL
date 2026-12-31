<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PickingExceptions;
use App\Services\Stock\PickingShortageCounts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class MobilePickingShortageReader
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly PickingExceptions $exceptions,
        private readonly PickingShortageCounts $counts,
    ) {}

    public function enabled(): bool
    {
        return config('mobile.picking_shortage_read') === true && GuidedPicking::enabled();
    }

    public function allowsRole(User $actor): bool
    {
        return $actor->active && $actor->portal_permissions === null && $actor->canAccessRole(Role::ADMINISTRACION);
    }

    public function scopes(User $actor): array
    {
        if (! $this->enabled() || ! $this->allowsRole($actor)) {
            return [];
        }

        return $this->visible($actor)
            ->join('warehouses as site', 'site.id', '=', 'shortage.warehouse_id')
            ->select([
                'company.id as client_id', 'company.name as client_name', 'company.code as client_code',
                'company.allow_unit_stock_deficit as client_deficit', 'site.id as warehouse_id', 'site.name as warehouse_name',
            ])->distinct()->orderBy('company.id')->orderBy('site.id')->limit(100)->get()
            ->filter($this->eligibleClient(...))->map(fn (object $row): array => [
                'clientId' => (string) $row->client_id, 'clientName' => $row->client_name,
                'warehouseId' => (string) $row->warehouse_id, 'warehouseName' => $row->warehouse_name,
            ])->values()->all();
    }

    public function show(User $actor, string $reference, int $clientId, int $warehouseId): array
    {
        abort_unless($this->enabled(), 404);
        abort_unless($this->allowsRole($actor), 403);

        return DB::transaction(function () use ($actor, $reference, $clientId, $warehouseId): array {
            $row = $this->visibleSubject($actor, $reference, $clientId, $warehouseId)
                ->leftJoin('locations as pick_location', fn (JoinClause $join) => $join
                    ->on('pick_location.id', '=', 'shortage.location_id')->on('pick_location.warehouse_id', '=', 'shortage.warehouse_id'))
                ->first([
                    'shortage.reference', 'shortage.client_id', 'shortage.warehouse_id', 'shortage.created_at',
                    'shortage.reconciled_at', 'shortage.missing_units',
                    'company.code as client_code', 'company.allow_unit_stock_deficit as client_deficit',
                    'demand.id as order_id',
                    'run.id as run_id', 'pick.picked_units', 'item.sku', 'pick_location.code as location',
                ]);
            abort_unless($row !== null && $this->eligibleClient($row), 404);
            $order = MerchandiseRequest::query()->where('client_id', $clientId)->findOrFail($row->order_id);

            return [
                'reference' => $row->reference, 'runId' => (string) $row->run_id, 'clientId' => (string) $row->client_id,
                'warehouseId' => (string) $row->warehouse_id, 'orderReference' => $order->referenceCode(),
                'sku' => $row->sku, 'location' => $row->location,
                'pickedUnits' => (int) $row->picked_units, 'missingUnits' => (int) $row->missing_units,
                'reportedAt' => CarbonImmutable::parse($row->created_at, 'UTC')->utc()->toIso8601ZuluString(),
                'reconciliation' => [
                    'state' => $this->counts->reviewState($row),
                    'reconciledAt' => $row->reconciled_at === null ? null : CarbonImmutable::parse($row->reconciled_at, 'UTC')->utc()->toIso8601ZuluString(),
                ],
            ];
        });
    }

    public function subjectId(User $actor, string $reference, int $clientId, int $warehouseId): int
    {
        $row = $this->visibleSubject($actor, $reference, $clientId, $warehouseId)->first([
            'shortage.id', 'shortage.client_id', 'company.code as client_code', 'company.allow_unit_stock_deficit as client_deficit',
        ]);
        abort_unless($row !== null && $this->eligibleClient($row), 404);

        return (int) $row->id;
    }

    private function visibleSubject(User $actor, string $reference, int $clientId, int $warehouseId): Builder
    {
        return $this->visible($actor)->where('shortage.reference', $reference)
            ->where('shortage.client_id', $clientId)->where('shortage.warehouse_id', $warehouseId);
    }

    private function visible(User $actor): Builder
    {
        $rows = $this->exceptions->shortageRows()->join('clients as company', 'company.id', '=', 'shortage.client_id')
            ->whereNotNull('company.stock_reservations_enabled_at')->whereNotNull('pick.picked_units')
            ->whereColumn('task.source_id', 'demand.id')->whereColumn('shortage.item_id', 'item.id');

        return $this->access->withinScopes($rows, $actor, 'shortage');
    }

    private function eligibleClient(object $row): bool
    {
        return ! (new Client)->forceFill([
            'id' => $row->client_id, 'code' => $row->client_code, 'allow_unit_stock_deficit' => $row->client_deficit,
        ])->allowsUnitStockDeficit();
    }
}
