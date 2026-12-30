<?php

namespace App\Services\Deca;

use App\Models\Client;
use App\Models\DecaDocument;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DecaDocumentCatalogue
{
    public function __construct(private readonly TaskAccess $access) {}

    public function page(User $actor, array $filters): array
    {
        $restricted = $this->restrictsWarehouses($actor);
        $visible = $this->visible($actor, $restricted);
        $clientId = $filters['client_id'] ?? null;
        $warehouseId = $filters['warehouse_id'] ?? null;
        $reference = trim($filters['reference'] ?? '');
        $legacyDispatchId = preg_match('/\ASAL-(\d{6,18})\z/iD', $reference, $number) === 1 ? (int) $number[1] : null;
        $documentIds = (clone $visible)->select('deca_documents.id');

        $clients = Client::query()->whereIn('id', GoodsDispatch::query()
            ->whereIn('deca_document_id', $documentIds)->select('client_id'))->orderBy('name')->get(['id', 'name']);

        $origins = $this->origins($actor, $restricted)
            ->when($clientId, fn (Query $rows, int $id) => $rows->where('deca_origins.client_id', $id));
        $warehouses = Warehouse::query()->whereIn('id', (clone $origins)
            ->whereIn('deca_document_id', $documentIds)->select('warehouse_id'))
            ->orderBy('name')->get(['id', 'name', 'code', 'active']);

        $documents = $visible->with('dispatch:id,deca_document_id,dispatch_number')
            ->when($clientId, fn (Builder $rows, int $id) => $rows->whereHas('dispatch', fn (Builder $dispatch) => $dispatch->where('client_id', $id)))
            ->when($warehouseId, fn (Builder $rows, int $id) => $rows->whereIn('deca_documents.id', (clone $origins)
                ->where('warehouse_id', $id)->select('deca_document_id')))
            ->when($filters['plate'] ?? null, fn (Builder $rows, string $plate) => $rows
                ->where('snapshot->tractor_plate', 'like', '%'.mb_strtoupper(trim($plate)).'%'))
            ->when($filters['carrier'] ?? null, fn (Builder $rows, string $carrier) => $rows->where(fn (Builder $match) => $match
                ->where('snapshot->carrier->name', 'like', '%'.trim($carrier).'%')
                ->orWhere('snapshot->carrier->label', 'like', '%'.trim($carrier).'%')))
            ->when($filters['date'] ?? null, fn (Builder $rows, string $date) => $rows->whereDate('transport_date', $date))
            ->when($filters['from'] ?? null, fn (Builder $rows, string $date) => $rows->whereDate('transport_date', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $rows, string $date) => $rows->whereDate('transport_date', '<=', $date))
            ->when($reference !== '', fn (Builder $rows) => $rows->where(fn (Builder $match) => $match
                ->where('number', 'like', '%'.$reference.'%')
                ->orWhere('snapshot->dispatch_number', 'like', '%'.$reference.'%')
                ->orWhereHas('dispatch', fn (Builder $dispatch) => $dispatch
                    ->where('dispatch_number', 'like', '%'.$reference.'%')
                    ->when($legacyDispatchId !== null, fn (Builder $physical) => $physical
                        ->orWhere(fn (Builder $historical) => $historical->whereNull('dispatch_number')->whereKey($legacyDispatchId))))))
            ->latest('issued_at')->latest('id')->paginate(20)->withQueryString();

        $addresses = $documents->getCollection()->keyBy('id')->map(fn (DecaDocument $document): array => [
            'origin' => self::summarizeAddress($document->snapshot['origin'] ?? null),
            'destination' => self::summarizeAddress($document->snapshot['destination'] ?? null),
        ]);

        return compact('documents', 'clients', 'warehouses', 'addresses');
    }

    public function authorize(User $actor, DecaDocument $document): void
    {
        abort_unless($this->visible($actor, $this->restrictsWarehouses($actor))->whereKey($document->id)->exists(), 404);
    }

    private function restrictsWarehouses(User $actor): bool
    {
        return ! $actor->isSuperAdmin() && OperationalTaskScope::query()->where('user_id', $actor->id)->exists();
    }

    private function visible(User $actor, bool $restricted): Builder
    {
        $documents = DecaDocument::query();
        if (! $restricted && $actor->client_id === null) {
            return $documents;
        }

        return $documents->where(fn (Builder $rows) => $rows->whereHas('dispatch', fn (Builder $dispatches) => $dispatches
            ->when($actor->client_id !== null, fn (Builder $pairs) => $pairs->where('client_id', $actor->client_id))
            ->when($restricted, fn (Builder $pairs) => $pairs->whereIn('deca_document_id', $this->origins($actor, true)->select('deca_document_id'))))
            ->orWhere(fn (Builder $manual) => $manual->where('created_by', $actor->id)->whereDoesntHave('dispatch')
                ->whereNull('snapshot->client_id')->where(fn (Builder $source) => $source->whereNull('snapshot->access_channel')
                ->orWhere('snapshot->access_channel', '<>', 'goods_dispatch'))));
    }

    private function origins(User $actor, bool $restricted): Query
    {
        // Use the origin recorded for the shipment, never the current location of its stock.
        $manifest = DB::table('dispatch_manifest_shipments as shipments')
            ->join('dispatch_manifests as manifests', 'manifests.id', '=', 'shipments.dispatch_manifest_id')
            ->join('goods_dispatches as dispatches', fn (JoinClause $link) => $link
                ->on('dispatches.id', '=', 'shipments.goods_dispatch_id')->on('dispatches.client_id', '=', 'manifests.client_id'))
            ->whereNotNull('dispatches.deca_document_id')
            ->select('dispatches.deca_document_id', 'dispatches.client_id', 'manifests.warehouse_id');

        $movements = DB::table('inventory_movements as movements')
            ->join('goods_dispatches as dispatches', fn (JoinClause $link) => $link
                ->on('dispatches.id', '=', 'movements.source_id')->on('dispatches.client_id', '=', 'movements.client_id'))
            ->whereNotNull('dispatches.deca_document_id')
            ->where('movements.source_type', (new GoodsDispatch)->getMorphClass())
            ->where('movements.movement_type', InventoryMovement::DISPATCH)->where('movements.units_delta', '<', 0)
            ->whereNotExists(fn (Query $reversals) => $reversals->selectRaw('1')->from('inventory_movements as reversal')
                ->whereColumn('reversal.reversal_of_id', 'movements.id')->where('reversal.movement_type', InventoryMovement::REVERSAL))
            ->select('dispatches.deca_document_id', 'dispatches.client_id')
            ->selectRaw('COALESCE(movements.from_warehouse_id, movements.warehouse_id) as warehouse_id');

        $origins = DB::query()->fromSub($manifest->union($movements), 'deca_origins')->whereNotNull('deca_origins.warehouse_id')
            ->when($actor->client_id !== null, fn (Query $rows) => $rows->where('deca_origins.client_id', $actor->client_id)
                ->whereExists(fn (Query $warehouses) => $warehouses->selectRaw('1')->from('warehouses')
                    ->whereColumn('id', 'deca_origins.warehouse_id')
                    ->where(fn (Query $site) => $site->whereNull('client_id')->orWhereColumn('client_id', 'deca_origins.client_id'))));

        return $restricted ? $this->access->withinScopes($origins, $actor, 'deca_origins') : $origins;
    }

    /** @return array{locality: ?string, address: string} */
    private static function summarizeAddress(?string $value): array
    {
        $parts = preg_split('/[\r\n,]+/u', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY);
        $locality = null;
        foreach ($parts as $part) {
            if (preg_match('/(?<!\d)\d{5}\s+([\p{L}][\p{L}\p{M} .\x{27}-]*)/u', $part, $match) === 1) {
                $locality = Str::limit(trim($match[1], ' .-'), 48);

                break;
            }
        }

        $brief = trim($parts[0] ?? '');

        return [
            'locality' => $locality,
            'address' => Str::limit($brief !== '' ? $brief : '—', 72),
        ];
    }
}
