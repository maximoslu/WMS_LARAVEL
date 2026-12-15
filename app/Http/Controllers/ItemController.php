<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Services\Audit\AuditLogService;
use App\Services\Items\SaveItemCatalog;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Search\SearchTerm;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ItemController extends Controller
{
    public function index(Request $request): View
    {
        $clientFilter = $request->integer('client_id');
        $search = trim((string) $request->string('search'));
        $status = (string) $request->string('status', 'active');
        $view = (string) $request->string('view', 'list');
        $view = in_array($view, ['list', 'cards'], true) ? $view : 'list';

        $items = Item::query()
            ->with(['client', 'defaultLocation.warehouse'])
            ->when($clientFilter > 0, fn ($query) => $query->where('client_id', $clientFilter))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('sku', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%')
                        ->orWhereHas('codes', fn ($codes) => $codes->whereColumn('item_codes.client_id', 'items.client_id')->whereRaw("item_codes.value LIKE ? ESCAPE '!'", ['%'.SearchTerm::escapeLike($search).'%']));
                });
            })
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderBy('client_id')
            ->orderBy('sku')
            ->paginate($view === 'cards' ? 12 : 20)
            ->withQueryString();

        return view('items.index', [
            'items' => $items,
            'clients' => Client::query()->orderBy('name')->get(),
            'filters' => [
                'client_id' => $clientFilter > 0 ? $clientFilter : null,
                'search' => $search,
                'status' => in_array($status, [...Item::statuses(), 'all'], true) ? $status : Item::STATUS_ACTIVE,
                'view' => $view,
            ],
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        $clients = Client::query()->orderBy('name')->get();
        $locations = $this->locationOptions($this->selectedClientId($request));

        return view('items.create', [
            'item' => new Item([
                'status' => Item::STATUS_ACTIVE,
                'active' => true,
            ]),
            'clients' => $clients,
            'locations' => $locations,
            'locationClientOptions' => app(LocationIntegrityService::class)->clientIdsForLocationOptions($locations, $clients),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function store(StoreItemRequest $request, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $audit): void {
            $item = new Item;
            app(SaveItemCatalog::class)->save($item, $this->payload($request->validated()), $request->validated());
            $audit->record(
                event: 'item_created',
                module: 'items',
                description: 'Articulo creado.',
                auditable: $item,
                user: $request->user(),
                clientId: $item->client_id,
                newValues: $item->load('codes')->toArray(),
            );
        }, 3);

        return redirect()
            ->route('items.index')
            ->with('status', 'Articulo creado correctamente.');
    }

    public function edit(Request $request, Item $item): View
    {
        $clients = Client::query()->orderBy('name')->get();
        $locations = $this->locationOptions($this->selectedClientId($request, $item));
        $item->load('codes');

        return view('items.edit', [
            'item' => $item,
            'clients' => $clients,
            'locations' => $locations,
            'locationClientOptions' => app(LocationIntegrityService::class)->clientIdsForLocationOptions($locations, $clients),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function update(UpdateItemRequest $request, Item $item, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $item, $audit): void {
            $item = Item::query()->lockForUpdate()->findOrFail($item->getKey());
            $old = app(SaveItemCatalog::class)->save($item, $this->payload($request->validated()), $request->validated());
            $audit->record(
                event: 'item_updated',
                module: 'items',
                description: 'Articulo actualizado.',
                auditable: $item,
                user: $request->user(),
                clientId: $item->client_id,
                oldValues: $old,
                newValues: $item->load('codes')->toArray(),
            );
        }, 3);

        return redirect()
            ->route('items.index')
            ->with('status', 'Articulo actualizado correctamente.');
    }

    public function toggleActive(Request $request, Item $item, AuditLogService $audit): RedirectResponse
    {
        $old = $item->toArray();
        DB::transaction(function () use ($request, $item, $audit, $old): void {
            $item->update([
                'status' => $item->status === Item::STATUS_ACTIVE
                    ? Item::STATUS_BLOCKED
                    : Item::STATUS_ACTIVE,
            ]);
            $audit->record(
                event: $item->fresh()->status === Item::STATUS_ACTIVE ? 'item_unblocked' : 'item_blocked',
                module: 'items',
                description: $item->fresh()->status === Item::STATUS_ACTIVE ? 'Articulo desbloqueado.' : 'Articulo bloqueado.',
                auditable: $item,
                user: $request->user(),
                clientId: $item->client_id,
                oldValues: $old,
                newValues: $item->fresh()->toArray(),
            );
        });

        return redirect()
            ->route('items.index')
            ->with('status', $item->fresh()->status === Item::STATUS_ACTIVE
                ? 'Artículo activado correctamente.'
                : 'Artículo bloqueado correctamente.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function payload(array $validated): array
    {
        return [
            'client_id' => $validated['client_id'],
            'sku' => $validated['sku'],
            'description' => $validated['description'],
            ...array_intersect_key($validated, ['merchandise_management_mode' => true]),
            'units_per_pallet' => $validated['units_per_pallet'] ?? 0,
            'status' => $validated['status'],
            'default_location_id' => $validated['default_location_id'] ?? null,
            'active' => $validated['status'] === Item::STATUS_ACTIVE,
        ];
    }

    /** @return Collection<int, Location> */
    private function locationOptions(?int $clientId = null): Collection
    {
        $integrity = app(LocationIntegrityService::class);

        return $clientId !== null && $clientId > 0
            ? $integrity->compatibleLocationOptionsForClient($clientId)
            : $integrity->activeCanonicalLocationOptions();
    }

    private function selectedClientId(Request $request, ?Item $item = null): ?int
    {
        $clientId = $request->old('client_id', $item?->client_id);

        return is_numeric($clientId) && (int) $clientId > 0 ? (int) $clientId : null;
    }
}
