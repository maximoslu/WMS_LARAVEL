<?php

namespace App\Services\Traceability;

use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use App\Services\Stock\StockAvailability;
use Illuminate\Support\Carbon;

class StockForecastService
{
    private const OPEN_ORDERS = [
        MerchandiseRequest::STATUS_PENDING,
        MerchandiseRequest::STATUS_PREPARING,
        MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
    ];

    public function __construct(private readonly MerchandiseRequestFulfillmentService $fulfillment) {}

    /**
     * @return array<string, mixed>
     */
    public function forecast(
        Item $item,
        bool $includeBlocked = false,
        bool $includeObsolete = false,
        int $leadTimeDays = 0,
        int $safetyStockUnits = 0,
    ): array {
        $availableQuery = StockPallet::query()
            ->where('client_id', $item->client_id)
            ->where('item_id', $item->id)
            ->where('active', true)
            ->where(fn ($query) => $query->whereNull('blocked_reason')
                ->orWhere('blocked_reason', 'not like', ReceiptQuarantineCase::BATCH_MARKER.'%'));

        if (! $includeBlocked) {
            $availableQuery->where('status', '!=', StockPallet::STATUS_BLOCKED)
                ->where('stock_category', '!=', StockPallet::CATEGORY_BLOCKED);
        }

        if (! $includeObsolete) {
            $availableQuery->where('status', '!=', StockPallet::STATUS_OBSOLETE)
                ->where('stock_category', '!=', StockPallet::CATEGORY_OBSOLETE);
        }

        $batches = $availableQuery->with('item')->get();
        $balances = app(StockAvailability::class)->forBatches($batches);
        $availableUnits = (int) $balances->sum('available');
        $availableUnits += (int) $batches->sum(function (StockPallet $batch) use ($includeBlocked, $includeObsolete): int {
            $blocked = $batch->status === StockPallet::STATUS_BLOCKED || $batch->stock_category === StockPallet::CATEGORY_BLOCKED;
            $obsolete = $batch->status === StockPallet::STATUS_OBSOLETE || $batch->stock_category === StockPallet::CATEGORY_OBSOLETE;

            return ($includeBlocked && $blocked) || ($includeObsolete && $obsolete) ? max(0, (int) $batch->quantity_units) : 0;
        });
        $availablePallets = (float) (clone $availableQuery)->sum('warehouse_pallets');
        $pendingDemand = $this->pendingDemandUnits($item);
        $coveredDemand = (int) StockReservation::query()->active()
            ->whereIn('stock_pallet_id', $balances->filter(fn (array $balance) => $balance['eligible'] > 0)->keys())
            ->whereHas('reservationOrder', fn ($query) => $query->whereIn('status', self::OPEN_ORDERS))
            ->sum('remaining_units');
        $coveredDemand = min($pendingDemand, $coveredDemand);
        $position = $availableUnits - ($pendingDemand - $coveredDemand);
        $netAvailable = max(0, $position - $safetyStockUnits);
        $since = now()->subDays(90)->startOfDay();
        $shipments = InventoryMovement::query()
            ->where('client_id', $item->client_id)
            ->where('item_id', $item->id)
            ->where('movement_type', InventoryMovement::DISPATCH)
            ->where('units_delta', '<', 0)
            ->where('reconstruction_confidence', 'exact')->where('effective_at', '<=', now())
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('inventory_movements as r')
                ->whereColumn('r.reversal_of_id', 'inventory_movements.id')->whereColumn('r.client_id', 'inventory_movements.client_id')
                ->where('r.effective_at', '<=', now()));
        $daily = (clone $shipments)->where('effective_at', '>=', $since)
            ->selectRaw('DATE(effective_at) as movement_date, SUM(ABS(units_delta)) as units')
            ->groupByRaw('DATE(effective_at)')
            ->orderBy('movement_date')
            ->pluck('units', 'movement_date')
            ->map(fn (mixed $value): float => (float) $value);

        $firstMovementAt = $shipments->min('effective_at');
        $historyDays = $firstMovementAt !== null
            ? max(1, Carbon::parse($firstMovementAt)->startOfDay()->diffInDays(now()->startOfDay()) + 1)
            : 0;

        $average7 = $this->calendarAverage($daily->all(), 7);
        $average30 = $this->calendarAverage($daily->all(), 30);
        $average90 = $this->calendarAverage($daily->all(), 90);
        $weightedAverage = ($average7 * 0.5) + ($average30 * 0.3) + ($average90 * 0.2);
        $standardDeviation = $this->standardDeviation($daily->values()->all());

        if ($historyDays === 0 || $daily->isEmpty()) {
            return $this->result(
                $availableUnits,
                $availablePallets,
                $pendingDemand,
                $coveredDemand,
                $netAvailable,
                $leadTimeDays,
                $safetyStockUnits,
                $historyDays,
                $average7,
                $average30,
                $average90,
                0,
                $standardDeviation,
                'insufficient',
                'Sin salidas registradas.',
            );
        }

        if ($historyDays < 14) {
            return $this->result(
                $availableUnits,
                $availablePallets,
                $pendingDemand,
                $coveredDemand,
                $netAvailable,
                $leadTimeDays,
                $safetyStockUnits,
                $historyDays,
                $average7,
                $average30,
                $average90,
                $weightedAverage,
                $standardDeviation,
                'insufficient',
                "Solo existen {$historyDays} dias de historico.",
            );
        }

        $coefficientOfVariation = $weightedAverage > 0 ? $standardDeviation / $weightedAverage : 0;
        $confidence = $historyDays >= 60 && $coefficientOfVariation <= 1 ? 'high' : ($coefficientOfVariation <= 2 ? 'medium' : 'low');
        $reason = $confidence === 'low'
            ? 'Consumo irregular; confianza baja.'
            : 'Prevision basada en medias moviles ponderadas de 7, 30 y 90 dias.';

        return $this->result(
            $availableUnits,
            $availablePallets,
            $pendingDemand,
            $coveredDemand,
            $netAvailable,
            $leadTimeDays,
            $safetyStockUnits,
            $historyDays,
            $average7,
            $average30,
            $average90,
            $weightedAverage,
            $standardDeviation,
            $confidence,
            $reason,
        );
    }

    private function pendingDemandUnits(Item $item): int
    {
        $orders = MerchandiseRequest::query()->where('client_id', $item->client_id)->whereIn('status', self::OPEN_ORDERS)
            ->whereHas('lines', fn ($query) => $query->where('item_id', $item->id))
            ->with([
                'lines' => fn ($query) => $query->where('item_id', $item->id),
                'lines.item', 'goodsDispatches.lines.allocations.stockPallet.location.warehouse',
                'goodsDispatches.lines.stockPallet.location.warehouse', 'goodsDispatches.lines.sourceRequestLine',
            ])->lazyById(100);

        return (int) $orders->sum(fn (MerchandiseRequest $order): int => $this->fulfillment->summary($order)['pending_units']);
    }

    /** @param array<string, float> $daily */
    private function calendarAverage(array $daily, int $days): float
    {
        $cutoff = now()->subDays($days - 1)->toDateString();
        $total = collect($daily)
            ->filter(fn (float $units, string $date): bool => $date >= $cutoff)
            ->sum();

        return round($total / $days, 4);
    }

    /** @param list<float> $values */
    private function standardDeviation(array $values): float
    {
        if (count($values) < 2) {
            return 0;
        }

        $average = array_sum($values) / count($values);
        $variance = array_sum(array_map(fn (float $value): float => ($value - $average) ** 2, $values)) / count($values);

        return round(sqrt($variance), 4);
    }

    /** @return array<string, mixed> */
    private function result(
        int $availableUnits,
        float $availablePallets,
        int $pendingDemand,
        int $coveredDemand,
        int $netAvailable,
        int $leadTimeDays,
        int $safetyStockUnits,
        int $historyDays,
        float $average7,
        float $average30,
        float $average90,
        float $weightedAverage,
        float $standardDeviation,
        string $confidence,
        string $reason,
    ): array {
        $coverageDays = $weightedAverage > 0 ? round($netAvailable / $weightedAverage, 2) : null;
        $exhaustionDate = $coverageDays !== null ? now()->addDays((int) floor($coverageDays))->toDateString() : null;

        return [
            'method' => 'Media movil ponderada 7/30/90 dias',
            'period_days' => min(90, $historyDays),
            'history_days' => $historyDays,
            'available_units' => $availableUnits,
            'available_pallets' => $availablePallets,
            'pending_demand_units' => $pendingDemand,
            'reserved_for_pending_units' => $coveredDemand,
            'uncovered_demand_units' => $pendingDemand - $coveredDemand,
            'suggested_replenishment_units' => $confidence === 'insufficient' || $leadTimeDays === 0 ? null
                : max(0, (int) ceil(round($weightedAverage * $leadTimeDays, 4)) + $safetyStockUnits - $availableUnits + $pendingDemand - $coveredDemand),
            'safety_stock_units' => $safetyStockUnits,
            'net_available_units' => $netAvailable,
            'lead_time_days' => $leadTimeDays,
            'average_daily_7' => $average7,
            'average_daily_30' => $average30,
            'average_daily_90' => $average90,
            'weighted_daily_average' => round($weightedAverage, 4),
            'standard_deviation' => $standardDeviation,
            'coverage_days' => $coverageDays,
            'estimated_exhaustion_date' => $exhaustionDate,
            'confidence' => $confidence,
            'reason' => $reason,
        ];
    }
}
