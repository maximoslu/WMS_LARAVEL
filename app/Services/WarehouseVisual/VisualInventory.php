<?php

namespace App\Services\WarehouseVisual;

use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class VisualInventory
{
    public function __construct(private readonly VisualAccess $access) {}

    public function locations(Warehouse $warehouse): Collection
    {
        return $warehouse->locations()->orderBy('code')
            ->get(['id', 'code', 'name', 'zone', 'aisle', 'rack', 'level', 'position', 'active']);
    }

    public function occupancy(User $actor, Warehouse $warehouse, Collection $locations, array $filters = []): array
    {
        $complete = $warehouse->client_id !== null || $this->access->unrestricted($actor);
        $batches = $this->stock($actor, $warehouse)->whereIn('location_id', $locations->modelKeys())
            ->with(['item:id,sku,inventory_abc'])
            ->withSum(['reservations as reserved' => fn (Builder $query) => $query->active()], 'remaining_units')
            ->get(['id', 'location_id', 'client_id', 'item_id', 'lot', 'pallet_code', 'quantity_units', 'status', 'stock_category', 'blocked_reason']);
        $label = trim($filters['label'] ?? '');
        $labelled = $label === '' ? collect() : LogisticUnit::query()->inStock()
            ->whereIn('stock_pallet_id', $batches->modelKeys())->where('code', mb_strtoupper($label))
            ->pluck('stock_pallet_id')->flip();
        $byLocation = $batches->groupBy('location_id');
        $settings = LocationCapacitySetting::query()->whereIn('location_id', $locations->modelKeys())->get()->keyBy('location_id');

        return $locations->mapWithKeys(function (Location $location) use ($complete, $byLocation, $settings, $filters, $label, $labelled): array {
            $entries = $byLocation->get($location->id, collect());
            $facts = $settings->get($location->id)?->facts ?? [];
            $use = $this->accredited($facts, 'use');
            $quantity = $entries->sum(fn (StockPallet $batch) => max(0, $batch->quantity_units));
            $reserved = (int) $entries->sum('reserved');
            $matched = $entries->filter(fn (StockPallet $batch) => (
                (empty($filters['client']) || $batch->client_id === (int) $filters['client'])
                && $this->matches($batch->item?->sku, $filters['sku'] ?? '')
                && $this->matches($batch->lot, $filters['lot'] ?? '')
                && ($label === '' || $this->matches($batch->pallet_code, $label, exact: true) || $labelled->has($batch->id))
                && (empty($filters['abc']) || $batch->item?->inventory_abc === $filters['abc'])
            ));
            $limit = $complete ? $this->accredited($facts, 'product_units') : null;
            $state = match (true) {
                $use === 'quarantine', $entries->contains(fn (StockPallet $batch) => $this->quarantined($batch)) => 'quarantine',
                ! $location->active, $use === 'blocked', $entries->contains(fn (StockPallet $batch) => $this->blocked($batch)) => 'blocked',
                $reserved > 0 => 'reserved',
                $entries->isNotEmpty() => 'occupied',
                $complete => 'free',
                default => 'unknown',
            };

            return [$location->id => [
                'state' => $state,
                'units' => $quantity,
                'reserved' => $reserved,
                'capacity' => $limit,
                'occupation' => $limit > 0 ? (int) round($quantity / $limit * 100) : null,
                'use' => $use,
                'dimensions' => $this->accredited($facts, 'dimensions'),
                'clients' => $entries->pluck('client_id')->unique()->values(),
                'abc' => $entries->map(fn (StockPallet $batch) => $batch->item?->inventory_abc)->filter()->unique()->sort()->values(),
                'matches' => $matched->isNotEmpty(),
            ]];
        })->all();
    }

    public function detail(User $actor, Warehouse $warehouse, Location $location): array
    {
        $query = $this->stock($actor, $warehouse)->where('location_id', $location->id);
        $batches = $query->with(['client:id,name', 'item:id,sku,description,inventory_abc',
            'logisticUnits' => fn ($units) => $units->inStock()->orderBy('code')])
            ->withSum(['reservations as reserved' => fn (Builder $query) => $query->active()], 'remaining_units')
            ->orderBy('id')->simplePaginate(50)->through(fn (StockPallet $batch) => [
                'sku' => $batch->item?->sku,
                'description' => $batch->item?->description,
                'abc' => $batch->item?->inventory_abc,
                'client' => $batch->client?->name,
                'lot' => $batch->lot,
                'units' => $batch->quantity_units,
                'pallets' => $batch->full_pallets,
                'reserved' => (int) $batch->reserved,
                'state' => $this->quarantined($batch) ? 'quarantine' : ($this->blocked($batch) ? 'blocked' : 'occupied'),
                'labels' => $batch->logisticUnits->pluck('code')->when($batch->pallet_code, fn (Collection $codes) => $codes->push($batch->pallet_code))->unique()->values(),
            ]);

        return [
            'location' => $location->only(['id', 'code', 'name', 'zone', 'aisle', 'rack', 'level', 'position']),
            'batches' => $batches->items(),
            'page' => $batches->currentPage(),
            'more' => $batches->hasMorePages(),
            'stock_url' => $this->access->unrestricted($actor) || $warehouse->client_id !== null
                ? route('stock.index', array_filter(['location_id' => $location->id, 'client_id' => $warehouse->client_id]), false)
                : null,
        ];
    }

    private function stock(User $actor, Warehouse $warehouse): Builder
    {
        return StockPallet::query()->withPhysicalStock()->whereIn('client_id', $this->access->clients($actor, $warehouse)->select('id'));
    }

    private function accredited(array $facts, string $key): mixed
    {
        return ($facts[$key]['status'] ?? null) === 'accredited' ? $facts[$key]['value'] : null;
    }

    private function matches(?string $value, string $filter, bool $exact = false): bool
    {
        $needle = mb_strtolower(trim($filter));
        $value = mb_strtolower($value ?? '');

        return $needle === '' || ($exact ? $value === $needle : str_contains($value, $needle));
    }

    private function quarantined(StockPallet $batch): bool
    {
        return str_starts_with((string) $batch->blocked_reason, ReceiptQuarantineCase::BATCH_MARKER);
    }

    private function blocked(StockPallet $batch): bool
    {
        return $batch->status !== StockPallet::STATUS_AVAILABLE || $batch->stock_category === StockPallet::CATEGORY_BLOCKED;
    }
}
