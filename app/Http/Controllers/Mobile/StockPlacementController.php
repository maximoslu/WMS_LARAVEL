<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\StockPallet;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\StockRelocationPrecondition;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Locations\LocationCode;
use App\Support\Mobile\MobileProblem;
use App\Support\Stock\LogisticBarcode;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StockPlacementController
{
    public function __invoke(
        Request $request,
        string $stockId,
        MobileAccess $mobile,
        TaskAccess $scopes,
        LocationIntegrityService $catalog,
        OperationalCapacity $capacity,
    ): JsonResponse {
        $actor = $request->user();
        if (! $mobile->hasOperationalScope($actor)) {
            throw new MobileProblem(403, 'forbidden');
        }

        $input = $request->validate([
            'code' => ['bail', 'required', 'string', function (string $attribute, string $value, Closure $fail): void {
                if (! LogisticBarcode::supportsLocation(strtoupper($value))) {
                    $fail('Introduce un código de ubicación del catálogo.');
                }
            }],
            'warehouseId' => ['sometimes', 'integer', 'min:1'],
        ]);
        $id = filter_var($stockId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        $batch = StockPallet::query()->withPhysicalStock()->with(['location', 'item'])
            ->whereHas('item', fn (Builder $item) => $item->whereColumn('items.client_id', 'stock_pallets.client_id'))
            ->when($actor->client_id !== null, fn (Builder $stock) => $stock->where('client_id', $actor->client_id))
            ->findOrFail($id);
        $clientId = (int) $batch->client_id;
        $origin = $batch->location;
        $pending = $batch->isPendingPlacement();
        $originWarehouse = (int) ($origin?->warehouse_id ?? ($pending ? $batch->unlocated_warehouse_id : 0));
        abort_unless($originWarehouse !== 0 && $scopes->allows($actor, $clientId, $originWarehouse), 404);

        $warehouseId = (int) ($input['warehouseId'] ?? $originWarehouse);
        abort_if($pending && $warehouseId !== $originWarehouse, 404);
        abort_unless($warehouseId === $originWarehouse || $scopes->allows($actor, $clientId, $warehouseId), 404);

        $code = strtoupper($input['code']);
        $allowedLocations = $catalog->compatibleLocationOptionsForClient($clientId)
            ->filter(fn (Location $location): bool => (int) $location->warehouse_id === $warehouseId && ! $location->retired());
        $destination = $allowedLocations->first(fn (Location $location): bool => $location->code === $code || LocationCode::normalize($location->code) === $code);
        if ($destination === null) {
            $aliasOwner = LocationCodeAlias::owner($warehouseId, $code);
            $destination = $aliasOwner === null ? null : $allowedLocations->firstWhere('id', $aliasOwner);
        }
        abort_if($destination === null || $destination->is($origin), 404);

        $decisions = $capacity->recommend(
            $destination->warehouse, $batch->item, $capacity->stockLoad($batch), $origin, [(int) $destination->id],
        );
        $decision = $decisions[0] ?? null;
        abort_if($decision === null, 404);

        // The pallet-space warning can reflect occupancy from other clients in a shared warehouse.
        $message = $decision['warning'] === null
            ? $decision['message']
            : str_replace(' '.$decision['warning'], '', $decision['message']);

        return response()->json([
            'stockId' => (string) $batch->id,
            'clientId' => (string) $clientId,
            'origin' => [
                'warehouseId' => (string) $originWarehouse,
                'locationId' => $origin === null ? null : (string) $origin->id,
                'code' => $origin?->code,
                'pendingPlacement' => $pending,
            ],
            'destination' => [
                'warehouseId' => (string) $warehouseId,
                'locationId' => (string) $destination->id,
                'code' => $code,
            ],
            'capacity' => ['status' => $decision['status'], 'reason' => $decision['reason'], 'message' => $message],
            'observedAt' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            ...($decision['status'] === 'eligible' && $mobile->canRelocateStock($actor)
                ? ['relocationPrecondition' => StockRelocationPrecondition::for($actor, $batch, $destination)]
                : []),
        ]);
    }
}
