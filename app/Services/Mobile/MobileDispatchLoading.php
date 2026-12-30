<?php

namespace App\Services\Mobile;

use App\Models\DispatchManifest;
use App\Models\GoodsDispatch;
use App\Models\User;
use App\Services\GoodsDispatches\ManifestLoadSource;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

final class MobileDispatchLoading
{
    public function __construct(private readonly TaskAccess $access) {}

    public function index(User $actor, int $clientId, int $warehouseId, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $clientId, $warehouseId, $page, $limit): array {
            abort_unless($this->access->allows($actor, $clientId, $warehouseId), 404);
            $manifests = $this->manifests($actor)->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
                ->whereNull('signed_at')->orderBy('departure_date')->orderBy('id')->simplePaginate($limit, page: $page);
            $rows = $manifests->getCollection();
            $counts = $this->countUnits($this->assignedUnits()->whereIn('manifest.id', $rows->modelKeys()))
                ->addSelect('manifest.id')->groupBy('manifest.id')->get()->keyBy('id');

            return [
                'items' => $rows->filter(fn (DispatchManifest $manifest): bool => isset($counts[$manifest->id]))
                    ->map(fn (DispatchManifest $manifest): array => $this->summary($manifest, $counts[$manifest->id]))->values()->all(),
                'page' => $page, 'nextPage' => $manifests->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    public function detail(User $actor, int $id, int $page, int $limit): array
    {
        return DB::transaction(function () use ($actor, $id, $page, $limit): array {
            $manifest = $this->manifests($actor)->findOrFail($id);
            $units = $this->assignedUnits()->where('manifest.id', $id);
            $counts = $this->countUnits(clone $units)->first();
            abort_unless((int) $counts->units > 0, 404);
            $shipments = $this->countUnits($units)->addSelect(['shipment.id', 'dispatch.id as dispatch_id', 'dispatch.dispatch_number'])
                ->groupBy('shipment.id', 'dispatch.id', 'dispatch.dispatch_number')->orderBy('shipment.id')->simplePaginate($limit, page: $page);

            return [
                'manifest' => $this->summary($manifest, $counts),
                'shipments' => $shipments->getCollection()->map(fn (object $row): array => [
                    'id' => (string) $row->id, 'reference' => $this->dispatchReference($row),
                    'units' => (int) $row->units, 'verifiedUnits' => (int) $row->verified_units,
                ])->all(),
                'page' => $page, 'nextPage' => $shipments->hasMorePages() && $page < 1000 ? $page + 1 : null,
            ];
        });
    }

    public function lookup(User $actor, int $id, string $input): array
    {
        return DB::transaction(function () use ($actor, $id, $input): array {
            $manifest = $this->manifests($actor)->findOrFail($id);
            $code = ManifestLoadSource::scanCode($input);
            $unit = $this->assignedUnits()->where('manifest.id', $manifest->id)->where('unit.code', $code)
                ->firstOrFail(['unit.code', 'unit.kind', 'unit.quantity_units', 'unit.verified_at', 'shipment.id as shipment_id',
                    'dispatch.id as dispatch_id', 'dispatch.dispatch_number']);
            abort_unless($unit->code === $code, 404);

            return [
                'manifestId' => (string) $manifest->id, 'shipmentId' => (string) $unit->shipment_id,
                'dispatchReference' => $this->dispatchReference($unit), 'code' => $unit->code, 'kind' => $unit->kind,
                'quantityUnits' => (int) $unit->quantity_units, 'verified' => $unit->verified_at !== null,
            ];
        });
    }

    private function manifests(User $actor): Builder
    {
        return $this->access->withinScopes(DispatchManifest::query(), $actor, 'dispatch_manifests')
            ->whereExists($this->assignedUnits()->selectRaw('1')->whereColumn('manifest.id', 'dispatch_manifests.id'));
    }

    private function assignedUnits(): Query
    {
        return DB::table('dispatch_manifest_units as unit')
            ->join('dispatch_manifest_shipments as shipment', 'shipment.id', '=', 'unit.dispatch_manifest_shipment_id')
            ->join('goods_dispatches as dispatch', 'dispatch.id', '=', 'shipment.goods_dispatch_id')
            ->join('dispatch_manifests as manifest', 'manifest.id', '=', 'shipment.dispatch_manifest_id')
            ->whereColumn('dispatch.client_id', 'manifest.client_id')->whereIn('unit.kind', ['bulto', 'matricula'])
            ->where('unit.quantity_units', '>', 0)
            ->where(fn (Query $load) => $load->whereNotNull('manifest.signed_at')->orWhere(fn (Query $pending) => $pending
                ->where('dispatch.status', GoodsDispatch::STATUS_PREPARING)->whereNull('dispatch.sent_at')->whereNull('dispatch.stock_applied_at')));
    }

    private function countUnits(Query $units): Query
    {
        return $units->selectRaw('COUNT(*) as units, COUNT(unit.verified_at) as verified_units');
    }

    private function summary(DispatchManifest $manifest, object $counts): array
    {
        $units = (int) $counts->units;
        $verified = (int) $counts->verified_units;

        return [
            'id' => (string) $manifest->id, 'clientId' => (string) $manifest->client_id, 'warehouseId' => (string) $manifest->warehouse_id,
            'departureDate' => $manifest->departure_date->toDateString(), 'vehiclePlate' => $manifest->vehicle_plate,
            'trailerPlate' => $manifest->trailer_plate, 'units' => $units, 'verifiedUnits' => $verified,
            'status' => match (true) {
                $manifest->signed_at !== null => 'signed',
                $verified === 0 => 'pending',
                $verified === $units => 'verified',
                default => 'loading',
            },
        ];
    }

    private function dispatchReference(object $row): string
    {
        return (new GoodsDispatch)->forceFill(['id' => $row->dispatch_id, 'dispatch_number' => $row->dispatch_number])->dispatchNumber();
    }
}
