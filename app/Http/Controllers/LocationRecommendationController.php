<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Item;
use App\Models\OperationalTaskScope;
use App\Models\StockPallet;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\LocationMeasures;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\LocationIntegrityService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\LogisticUnits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class LocationRecommendationController extends Controller
{
    public function __invoke(
        Request $request,
        TaskAccess $access,
        LocationIntegrityService $locations,
        OperationalCapacity $capacity,
    ): JsonResponse {
        $actor = $access->actor($request->user());
        $input = $request->validate([
            'operation' => 'required|in:receipt,whole,split',
            'client_id' => 'required|integer|min:1',
            'item_id' => 'required|integer|min:1',
            'warehouse_id' => 'nullable|integer|min:1',
            'destination_id' => 'nullable|integer|min:1',
            'stock_pallet_id' => 'required_unless:operation,receipt|integer|min:1',
            'quantity' => 'required_unless:operation,whole|integer|min:1|max:2147483647',
            'physical_pallet_count' => 'nullable|integer|min:1|max:2147483647',
            'units_per_pallet' => 'nullable|integer|min:1|max:2147483647',
            'logistic_unit_codes' => 'nullable|string|max:6000',
        ]);

        $clientId = (int) $input['client_id'];
        abort_if($actor->client_id !== null && (int) $actor->client_id !== $clientId, 404);
        abort_unless(Client::query()->whereKey($clientId)->where('active', true)->exists(), 404);

        $scope = OperationalTaskScope::query()
            ->where('user_id', $actor->id)->where('client_id', $clientId)->where('enabled', true);
        abort_unless($actor->isSuperAdmin() || (clone $scope)->exists(), 404);

        $item = Item::query()->where('client_id', $clientId)->whereKey($input['item_id'])
            ->when($input['operation'] === 'receipt', fn ($query) => $query->where('active', true))->firstOrFail();
        $batch = null;
        $originWarehouse = null;
        if ($input['operation'] !== 'receipt') {
            $batch = StockPallet::query()->withPhysicalStock()->with(['location', 'item'])
                ->where('client_id', $clientId)->where('item_id', $item->id)
                ->whereKey($input['stock_pallet_id'])->firstOrFail();
            $originWarehouse = $batch->location?->warehouse_id ?? $batch->unlocated_warehouse_id;
            abort_if(
                $originWarehouse === null ? ! $actor->isSuperAdmin() : ! $access->allows($actor, $clientId, (int) $originWarehouse),
                404,
            );
        }

        $candidates = $locations->compatibleLocationOptionsForClient($clientId)->reject->retired()->groupBy('warehouse_id');
        $warehouses = Warehouse::query()->whereKey($candidates->keys()->all())
            ->when($batch?->isPendingPlacement(), fn ($query) => $query->whereKey($originWarehouse))
            ->when(! $actor->isSuperAdmin(), fn ($query) => $query->whereIn('id', $scope->select('warehouse_id')))
            ->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $warehouse = isset($input['warehouse_id'])
            ? $warehouses->get((int) $input['warehouse_id'])
            : ($warehouses->get($originWarehouse ?? 0) ?? $warehouses->first());
        abort_if(isset($input['warehouse_id']) && $warehouse === null, 404);

        $destinationId = isset($input['destination_id']) ? (int) $input['destination_id'] : null;
        if ($destinationId !== null) {
            $destinationWarehouse = $candidates->search(fn ($locations) => $locations->contains('id', $destinationId));
            $warehouse = $destinationWarehouse === false ? null : $warehouses->get($destinationWarehouse);
            abort_if($warehouse === null, 404);
        }

        $recommendations = [];
        if ($warehouse !== null) {
            $load = $batch === null
                ? $capacity->receiptLoad($item, (int) $input['quantity'], pallets: $this->receiptPallets($input, $item))
                : $this->relocationLoad($capacity, $batch, $input);
            $choices = $capacity->recommend(
                $warehouse,
                $item,
                $load,
                $batch?->location,
                $destinationId === null ? $candidates->get($warehouse->id)->pluck('id')->all() : [$destinationId],
            );
            $recommendations = collect($choices)
                ->reject(fn (array $candidate): bool => $candidate['reason'] === 'out_of_scope')
                ->groupBy('status')
                ->flatMap(fn ($group, string $status) => $group->take($status === 'eligible' ? 6 : 3))
                ->map(function (array $candidate) use ($actor): array {
                    $result = Arr::only($candidate, ['id', 'code', 'status', 'reason', 'message', 'metric', 'source', 'revision', 'warning', 'pallets_available']);
                    if (! $actor->isSuperAdmin() || $actor->client_id !== null) {
                        $result['source'] = filled($result['source'] ?? null) ? 'Ficha de capacidad' : null;
                    }

                    return $result;
                })->values()->all();
        }

        return response()->json([
            'warehouses' => $warehouses->values()->map->only(['id', 'name']),
            'warehouse_id' => $warehouse?->id,
            'recommendations' => $recommendations,
            'observed_at' => now()->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function relocationLoad(OperationalCapacity $capacity, StockPallet $batch, array $input): LocationMeasures
    {
        if ($input['operation'] === 'whole') {
            return $capacity->stockLoad($batch);
        }

        $quantity = (int) $input['quantity'];
        $loose = $batch->canSplitLooseUnits();
        $available = $loose ? (int) $batch->quantity_units : (int) $batch->full_pallets;
        if ($quantity > $available || (! $loose && (int) $batch->units_per_pallet < 1)) {
            throw ValidationException::withMessages([
                'quantity' => 'Indica una cantidad que se pueda repartir de esta partida.',
            ]);
        }

        $units = $loose ? $quantity : $quantity * (int) $batch->units_per_pallet;

        return $capacity->stockLoad($batch, $units, LogisticUnits::codes($input['logistic_unit_codes'] ?? null), pallets: $loose ? null : $quantity);
    }

    private function receiptPallets(array $input, Item $item): ?int
    {
        $pallets = (int) ($input['physical_pallet_count'] ?? 0);
        $unitsPerPallet = (int) ($input['units_per_pallet'] ?? $item->units_per_pallet);

        return $pallets > 0 && $unitsPerPallet > 0 && $pallets * $unitsPerPallet === (int) $input['quantity'] ? $pallets : null;
    }
}
