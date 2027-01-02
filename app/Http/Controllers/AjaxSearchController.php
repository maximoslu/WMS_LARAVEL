<?php

namespace App\Http\Controllers;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Search\SearchTerm;
use App\Support\Locations\LocationCode;
use App\Support\OperatorAccess;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockVariantCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AjaxSearchController extends Controller
{
    public function stockVariants(Request $request, StockVariantCatalog $variantCatalog): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'active_only' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'include_boxes' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $clientId = $this->resolveClientId($user, $validated['client_id'] ?? null);
        $query = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['data' => []]);
        }

        $limit = (int) ($validated['limit'] ?? 10);
        $activeOnly = $user->hasRole(Role::CLIENTE)
            ? true
            : filter_var($validated['active_only'] ?? false, FILTER_VALIDATE_BOOL);

        return response()->json([
            'data' => $variantCatalog->search($query, $clientId, $limit, $activeOnly,
                includeBoxes: $user->canAccessRole(Role::ALMACEN) && $request->boolean('include_boxes')),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function items(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'status' => ['nullable', Rule::in(Item::statuses())],
            'active_only' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $user = $request->user();
        $clientId = $this->resolveClientId($user, $validated['client_id'] ?? null);
        $query = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['data' => []]);
        }

        $limit = (int) ($validated['limit'] ?? 10);
        $activeOnly = $user->hasRole(Role::CLIENTE)
            ? true
            : filter_var($validated['active_only'] ?? false, FILTER_VALIDATE_BOOL);

        $items = Item::query()
            ->with('client')
            ->when($user->isWarehouseOperator(), fn (Builder $items) => $items
                ->whereIn('client_id', OperatorAccess::clients($user)))
            ->when($clientId !== null, fn (Builder $builder) => $builder->where('client_id', $clientId))
            ->when($activeOnly, fn (Builder $builder) => $builder->where('active', true))
            ->when(
                isset($validated['status']) && $validated['status'] !== null,
                fn (Builder $builder) => $builder->where('status', $validated['status'])
            )
            ->where(function (Builder $builder) use ($query): void {
                $builder
                    ->where('sku', 'like', '%'.$query.'%')
                    ->orWhere('description', 'like', '%'.$query.'%')
                    ->orWhereHas('codes', fn (Builder $codes) => $codes->whereColumn('item_codes.client_id', 'items.client_id')->whereRaw("item_codes.value LIKE ? ESCAPE '!'", ['%'.SearchTerm::escapeLike($query).'%']));
            })
            ->orderBy('sku')
            ->limit($limit)
            ->get()
            ->map(fn (Item $item): array => [
                'id' => $item->id,
                'label' => $item->sku.' - '.$item->description,
                'value' => $item->sku,
                'meta' => ($item->client?->name ? $item->client->name.' · ' : '')
                    .($item->effectiveMerchandiseManagementMode() === MerchandiseManagementMode::Units
                        ? 'Por unidades'
                        : number_format($item->units_per_pallet, 0, ',', '.').' uds/pallet'),
                'sku' => $item->sku,
                'description' => $item->description,
                'client_id' => $item->client_id,
                'units_per_pallet' => $item->units_per_pallet,
                'merchandise_management_mode' => $item->effectiveMerchandiseManagementMode()->value,
                'shelf_life_policy' => (object) ($item->catalog['shelf_life'] ?? []),
                'default_location_id' => $user->isWarehouseOperator() ? null : $item->default_location_id,
                'status' => $item->status,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $items]);
    }

    public function suppliers(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAccessRole(Role::ALMACEN), 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['data' => []]);
        }

        $clientId = isset($validated['client_id']) ? (int) $validated['client_id'] : null;

        $suppliers = Supplier::query()
            ->where('active', true)
            ->when($request->user()->isWarehouseOperator(), fn (Builder $suppliers) => $suppliers
                ->where(fn (Builder $scope) => $scope->whereNull('client_id')->orWhereIn('client_id', OperatorAccess::clients($request->user()))))
            ->when($clientId !== null, function (Builder $builder) use ($clientId): void {
                $builder->where(function (Builder $builder) use ($clientId): void {
                    $builder
                        ->whereNull('client_id')
                        ->orWhere('client_id', $clientId);
                });
            })
            ->where('name', 'like', '%'.$query.'%')
            ->orderBy('name')
            ->limit((int) ($validated['limit'] ?? 10))
            ->get()
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'label' => $supplier->name,
                'value' => $supplier->name,
                'meta' => $supplier->client_id === null ? 'Proveedor global' : null,
                'name' => $supplier->name,
                'client_id' => $supplier->client_id,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $suppliers]);
    }

    public function clients(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAccessRole(Role::ALMACEN), 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['data' => []]);
        }

        $clients = Client::query()
            ->where('active', true)
            ->where(function (Builder $builder) use ($query): void {
                $builder
                    ->where('name', 'like', '%'.$query.'%')
                    ->orWhere('code', 'like', '%'.$query.'%');
            })
            ->orderBy('name')
            ->limit((int) ($validated['limit'] ?? 10))
            ->get()
            ->map(fn (Client $client): array => [
                'id' => $client->id,
                'label' => $client->name,
                'value' => $client->name,
                'meta' => $client->code,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $clients]);
    }

    public function locations(Request $request, LocationIntegrityService $integrity): JsonResponse
    {
        abort_unless($request->user()->canAccessRole(Role::ALMACEN), 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($query) < 1) {
            return response()->json(['data' => []]);
        }

        $normalizedQuery = LocationCode::normalize($query);
        $aliases = LocationCodeAlias::query()->where('code', $normalizedQuery)->pluck('warehouse_id', 'location_id');
        $authorized = $request->user()->isWarehouseOperator()
            ? OperatorAccess::warehouses($request->user())->pluck('warehouse_id')->map(fn ($id) => (int) $id)->all()
            : null;
        $locations = (isset($validated['client_id']) && (int) $validated['client_id'] > 0
            ? $integrity->compatibleLocationOptionsForClient((int) $validated['client_id'])
            : $integrity->activeCanonicalLocationOptions())
            ->when($authorized !== null, fn ($locations) => $locations->filter(
                fn (Location $location): bool => in_array((int) $location->warehouse_id, $authorized, true)
            ))
            ->filter(fn ($location): bool => str_contains(LocationCode::normalize($location->code), $normalizedQuery)
                || str_contains(LocationCode::normalize($location->displayLabel()), $normalizedQuery)
                || (! $location->retired() && (int) $aliases->get($location->id) === $location->warehouse_id))
            ->take((int) ($validated['limit'] ?? 10))
            ->map(fn (Location $location): array => [
                'id' => $location->id,
                'label' => $location->displayLabel(),
                'value' => $location->code,
                'meta' => 'Codigo '.$location->code,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $locations]);
    }

    public function lots(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAccessRole(Role::ALMACEN), 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'item_id' => ['nullable', 'integer', 'exists:items,id'],
            'stock_status' => ['nullable', Rule::in(StockPallet::statuses())],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $lotQuery = LotNormalizer::isNoLotAlias($query) ? LotNormalizer::NO_LOT : $query;

        if (mb_strlen($query) < 2) {
            return response()->json(['data' => []]);
        }

        $lots = StockPallet::query()
            ->with('item')
            ->when($request->user()->isWarehouseOperator(), fn (Builder $stock) => OperatorAccess::stock($stock, $request->user()))
            ->where('active', true)
            ->whereNotNull('lot')
            ->where('lot', '<>', '')
            ->when(isset($validated['client_id']) && $validated['client_id'] !== null, fn (Builder $builder) => $builder->where('client_id', $validated['client_id']))
            ->when(isset($validated['item_id']) && $validated['item_id'] !== null, fn (Builder $builder) => $builder->where('item_id', $validated['item_id']))
            ->when(
                isset($validated['stock_status']) && $validated['stock_status'] !== null,
                fn (Builder $builder) => $builder->where('status', $validated['stock_status'])
            )
            ->where('lot', 'like', '%'.$lotQuery.'%')
            ->orderByDesc('received_at')
            ->orderBy('lot')
            ->limit(40)
            ->get()
            ->unique(fn (StockPallet $batch) => implode('|', [$batch->lot, $batch->item_id, $batch->client_id]))
            ->take((int) ($validated['limit'] ?? 10))
            ->map(fn (StockPallet $batch): array => [
                'id' => $batch->id,
                'label' => (string) $batch->lot,
                'value' => (string) $batch->lot,
                'meta' => trim(($batch->item?->sku ? $batch->item->sku.' · ' : '').(optional($batch->received_at)->format('d/m/Y') ?: 'Sin fecha')),
                'item_id' => $batch->item_id,
                'client_id' => $batch->client_id,
                'status' => $batch->status,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $lots]);
    }

    private function resolveClientId(User $user, mixed $requestedClientId): ?int
    {
        if ($user->hasRole(Role::CLIENTE)) {
            abort_if($user->client_id === null, 403);

            return (int) $user->client_id;
        }

        return isset($requestedClientId) && (int) $requestedClientId > 0
            ? (int) $requestedClientId
            : null;
    }
}
