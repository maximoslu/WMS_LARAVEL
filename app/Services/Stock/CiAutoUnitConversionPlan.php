<?php

namespace App\Services\Stock;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Support\Stock\StockPhysicalComposition;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CiAutoUnitConversionPlan
{
    public const PREFIX = 'P';

    public function inspect(int $clientId, string $clientCode, bool $includeDeficits = false): array
    {
        $client = Client::query()->find($clientId);
        if (! $client || $client->code !== $clientCode || ! $client->active) {
            throw new InvalidArgumentException('El identificador y el código deben corresponder al mismo cliente activo.');
        }

        if ($includeDeficits && ! $client->isCiAuto()) {
            throw new InvalidArgumentException('La conversión de déficits está limitada a TIAUTO, ID 4.');
        }

        $items = $client->items()->whereRaw('UPPER(SUBSTR(sku, 1, 1)) = ?', [self::PREFIX])->orderBy('id')
            ->get(['id', 'sku', 'merchandise_management_mode']);
        $itemIds = $items->pluck('id');
        $batches = StockPallet::query()->where('client_id', $client->id)->whereIn('item_id', $itemIds)->where('active', true)
            ->with(['logisticUnits' => fn ($relation) => $relation->inStock()->orderBy('id')])
            ->orderBy('id')->get();
        $batchIds = $batches->pluck('id');

        $reserves = StockReservation::query()->active()->whereIn('stock_pallet_id', $batchIds)
            ->orderBy('id')->get()->groupBy('stock_pallet_id');
        $preparations = app(StockAvailability::class)->preparations($batchIds);

        $rows = $batches->map(function (StockPallet $batch) use ($reserves, $preparations, $includeDeficits): array {
            $composition = StockPhysicalComposition::fromStockPallet($batch);
            $holds = $reserves->get($batch->id, collect());
            $loads = $preparations->get($batch->id, collect());
            $serials = $batch->serialNumbers();
            $blocked = match (true) {
                ($composition->state === 'unreconciled' || ($composition->state === 'deficit' && ! $includeDeficits)) => 'Composición incompatible con el saldo registrado.',
                $batch->warehouse_pallets === null => 'Ocupación física sin acreditar.',
                $batch->serial_tracked && count($serials) !== $composition->sourceUnits => 'El número de series no coincide con el saldo.',
                $batch->logisticUnits->isNotEmpty() => 'Matrícula activa que requiere preservar su composición logística.',
                $loads->isNotEmpty() => 'Preparación confirmada en una carga abierta.',
                $holds->sum('remaining_units') > max(0, $composition->sourceUnits) => 'Reservas superiores al saldo de la partida.',
                default => null,
            };

            return [
                'batch_id' => $batch->id,
                'converted_at' => $batch->getRawOriginal('unit_management_converted_at'),
                'item_id' => $batch->item_id,
                'lot' => $batch->lot,
                'location_id' => $batch->location_id,
                'location_text' => $batch->location_text,
                'status' => $batch->status,
                'category' => $batch->stock_category,
                'units_before' => $composition->sourceUnits,
                'units_after' => $composition->sourceUnits,
                'warehouse_pallets' => $composition->warehousePallets,
                'units_per_full_pallet' => $composition->batchIdentity->unitsPerPallet,
                'full_pallets' => $composition->fullPallets,
                'peaks' => $composition->peaksBySlot,
                'unassigned_units' => $composition->unassignedUnits,
                'composition' => $composition->state,
                'composition_reference' => $composition->reference,
                'blocked_reason' => $blocked,
                'reservations' => $holds->map->only(['id', 'merchandise_request_line_id', 'remaining_units'])->values()->all(),
                'preparations' => $loads->map(fn (array $load) => array_intersect_key($load, array_flip(['dispatch_id', 'line_id', 'units', 'pallets', 'partial'])))->sortBy(['dispatch_id', 'line_id'])->values()->all(),
                'logistic_unit_count' => $batch->logisticUnits->count(),
            ];
        });

        $orders = $this->openOperations('merchandise_requests', 'merchandise_request_lines', 'merchandise_request_id', $clientId, $itemIds->all(), [
            MerchandiseRequest::STATUS_DRAFT, MerchandiseRequest::STATUS_PENDING, MerchandiseRequest::STATUS_PREPARING, MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ]);
        $dispatches = $this->openOperations('goods_dispatches', 'goods_dispatch_lines', 'goods_dispatch_id', $clientId, $itemIds->all(), [
            GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING,
        ]);
        $receipts = $this->openOperations('goods_receipts', 'goods_receipt_lines', 'goods_receipt_id', $clientId, $itemIds->all(), [
            GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW,
        ]);

        $plan = [
            'client_id' => $client->id,
            'client_code' => $client->code,
            'current_prefix' => $client->unit_managed_sku_prefix,
            'default_mode' => $client->merchandise_management_mode->value,
            'prefix' => self::PREFIX,
            'include_deficits' => $includeDeficits,
            'allow_unit_stock_deficit' => $client->allowsUnitStockDeficit(),
            'catalog_items' => $items->toArray(),
            'batches' => $rows->all(),
            'open_orders' => $orders,
            'open_dispatches' => $dispatches,
            'open_receipts' => $receipts,
            'totals' => [
                'catalog_items' => $items->count(),
                'stocked_items' => $rows->pluck('item_id')->unique()->count(),
                'batches' => $rows->count(),
                'negative_batches' => $rows->where('units_before', '<', 0)->count(),
                'negative_units' => $rows->where('units_before', '<', 0)->sum('units_before'),
                'blocked_batches' => $rows->whereNotNull('blocked_reason')->count(),
                'units_before' => $rows->sum('units_before'),
                'units_after' => $rows->sum('units_after'),
                'warehouse_pallets' => $rows->sum('warehouse_pallets'),
            ],
        ];

        return $plan + ['fingerprint' => hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR))];
    }

    private function openOperations(
        string $table,
        string $lines,
        string $foreignKey,
        int $clientId,
        array $itemIds,
        array $statuses,
    ): array {
        return DB::table($table.' as operation')
            ->join($lines.' as line', 'operation.id', '=', 'line.'.$foreignKey)
            ->where('operation.client_id', $clientId)
            ->where(function ($query) use ($lines, $itemIds): void {
                $query->whereIn('line.item_id', $itemIds);
                if ($lines === 'goods_receipt_lines') {
                    $query->orWhere(fn ($query) => $query->whereNull('line.item_id')
                        ->whereRaw('UPPER(SUBSTR(line.sku, 1, 1)) = ?', [self::PREFIX]));
                }
            })
            ->whereIn('operation.status', $statuses)
            ->orderBy('operation.id')
            ->orderBy('line.id')
            ->get(['operation.id', 'operation.status', 'line.id as line_id', 'line.item_id'])
            ->map(fn (object $row): array => (array) $row)->all();
    }
}
