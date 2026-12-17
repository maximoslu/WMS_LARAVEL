<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockInventoryCountLine;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\BlindStockCount;
use App\Services\Stock\PickingShortageCounts;
use App\Support\WmsNavigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockInventoryCountController extends Controller
{
    public function index(Request $request): View
    {
        $actor = $request->user();
        $manager = $actor->canAccessRole(Role::ADMINISTRACION);
        $filter = $request->validate(['status' => ['nullable', Rule::in(['in_progress', 'completed'])]]);

        return view('stock.inventory.counts.index', [
            'manager' => $manager,
            'sessions' => StockInventorySession::query()->where('mode', StockInventorySession::MODE_BLIND)
                ->when($actor->client_id !== null, fn (Builder $query) => $query->where('client_id', $actor->client_id))
                ->when(! $manager, fn (Builder $query) => $query->where(fn (Builder $staff) => $staff->where('counter_id', $actor->id)->orWhere('recounter_id', $actor->id)))
                ->when(filled($filter['status'] ?? null), fn (Builder $query) => $query->where('status', $filter['status']))
                ->with(['client', 'counter', 'recounter'])
                ->withCount(['countLines', 'countLines as resolved_count' => fn (Builder $query) => $query->whereIn('state', ['matched', 'adjusted', 'dismissed'])])
                ->latest('id')->paginate(20)->withQueryString(),
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function create(Request $request): View
    {
        return view('stock.inventory.counts.create', [
            'clients' => Client::where('active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::where('active', true)->orderBy('name')->get(),
            'zones' => Location::query()->where('active', true)->whereNotNull('zone')->where('zone', '<>', '')
                ->select('warehouse_id', 'zone')->distinct()->orderBy('zone')->get(),
            'operators' => $this->operators(),
            'schedules' => StockInventorySchedule::query()
                ->when($request->user()->client_id !== null, fn (Builder $query) => $query->where('scope->client_id', $request->user()->client_id))
                ->latest('id')->paginate(12),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function store(Request $request, BlindStockCount $counts): RedirectResponse
    {
        $input = $request->validate([
            ...$this->scopeRules(),
            'origin' => ['required', Rule::in(['manual', 'shortage'])],
            'operation_key' => ['required', 'uuid'],
            'location_code' => ['exclude_unless:origin,shortage', 'required', 'string', 'max:100'],
            'sku' => ['exclude_unless:origin,shortage', 'required', 'string', 'max:150'],
            'shortage_reference' => ['exclude_unless:origin,shortage', 'required', 'string', 'max:240'],
        ]);
        $session = $counts->start(
            $request->user(), collect($input)->except(['operation_key', 'origin'])->all(), $input['origin'], $input['operation_key'],
        );

        if ($session === null) {
            throw ValidationException::withMessages(['count' => 'No hay partidas positivas en el alcance seleccionado.']);
        }

        return redirect()->route('stock.counts.show', $session)->with('status', 'Recuento creado y asignado.');
    }

    public function show(Request $request, StockInventorySession $inventoryCount): View
    {
        abort_unless($inventoryCount->mode === StockInventorySession::MODE_BLIND
            && ($request->user()->client_id === null || $request->user()->client_id === $inventoryCount->client_id), 404);
        $filter = $request->validate(['state' => ['nullable', Rule::in(array_keys(StockInventoryCountLine::STATES))]]);

        return view('stock.inventory.counts.show', [
            'inventory' => $inventoryCount->load(['client', 'counter', 'recounter']),
            'lines' => $inventoryCount->countLines()->with(['inventoryLocation', 'readings.user', 'decider'])
                ->when(filled($filter['state'] ?? null), fn (Builder $query) => $query->where('state', $filter['state']))
                ->orderBy('id')->paginate(20)->withQueryString(),
            'operators' => $this->operators(),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function repeatShortage(Request $request, StockInventorySession $inventoryCount, PickingShortageCounts $shortages): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $replacement = $shortages->repeat($request->user(), $inventoryCount, $data['reason']);

        return to_route('stock.counts.show', $replacement)->with('status', 'Nuevo recuento asignado para el faltante.');
    }

    public function reconcileShortage(Request $request, StockInventorySession $inventoryCount, PickingShortageCounts $shortages): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $shortages->reconcile($request->user(), $inventoryCount, $data['reason']);

        return back()->with('status', 'Faltante de picking conciliado.');
    }

    public function decide(Request $request, StockInventorySession $inventoryCount, StockInventoryCountLine $countLine, BlindStockCount $counts): RedirectResponse
    {
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'decision' => ['required', Rule::in(['approve', 'restart', 'dismiss'])],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        return $counts->decide($request->user(), $inventoryCount, $countLine, $input) === 'stale'
            ? back()->withErrors(['count' => 'El stock cambió. Reinicia las lecturas sobre una fotografía actualizada.'])
            : back()->with('status', 'Decisión guardada.');
    }

    public function assign(Request $request, StockInventorySession $inventoryCount, BlindStockCount $counts): RedirectResponse
    {
        $staff = $request->validate($this->assignmentRules());
        $counts->assign($request->user(), $inventoryCount, $staff['counter_id'], $staff['recounter_id']);

        return back()->with('status', 'Asignación actualizada.');
    }

    public function schedule(Request $request, BlindStockCount $counts): RedirectResponse
    {
        $input = $request->validate([
            ...$this->scopeRules(),
            'abc' => ['required', Rule::in(['A', 'B', 'C'])],
            'interval_days' => ['required', 'integer', 'min:1', 'max:365'],
            'next_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $this->authorizeClient($request, (int) $input['client_id']);
        $counts->validateStaff($input['counter_id'], $input['recounter_id'], $input['client_id']);
        if (! Location::query()->where('warehouse_id', $input['warehouse_id'])->where('zone', $input['zone'])->where('active', true)
            ->whereHas('warehouse', fn (Builder $query) => $query->where('active', true)
                ->where(fn (Builder $owner) => $owner->whereNull('client_id')->orWhere('client_id', $input['client_id'])))->exists()) {
            throw ValidationException::withMessages(['zone' => 'Selecciona una zona activa de una nave válida para el cliente.']);
        }

        StockInventorySchedule::query()->create([
            'created_by' => $request->user()->id,
            'scope' => [
                ...collect($input)->except(['interval_days', 'next_date'])->all(),
                'client_id' => (int) $input['client_id'], 'warehouse_id' => (int) $input['warehouse_id'],
            ],
            'interval_days' => $input['interval_days'],
            'next_date' => $input['next_date'],
        ]);

        return back()->with('status', 'Regla cíclica guardada.');
    }

    public function toggleSchedule(Request $request, StockInventorySchedule $schedule): RedirectResponse
    {
        $this->authorizeClient($request, (int) $schedule->scope['client_id']);
        $request->validate(['active' => ['required', 'boolean']]);
        $schedule->update(['active' => $request->boolean('active')]);

        return back()->with('status', 'Estado de la regla actualizado.');
    }

    public function classify(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'sku' => ['required', 'string', 'max:150'],
            'abc' => ['nullable', Rule::in(['A', 'B', 'C'])],
        ]);
        $this->authorizeClient($request, (int) $input['client_id']);
        $items = Item::query()->where('client_id', $input['client_id'])->where('sku', $input['sku']);
        if (! $items->exists()) {
            throw ValidationException::withMessages(['sku' => 'El SKU no pertenece al cliente seleccionado.']);
        }
        $items->update(['inventory_abc' => $input['abc'] ?? null]);

        return back()->with('status', 'Clasificación ABC guardada para el SKU.');
    }

    private function authorizeClient(Request $request, int $client): void
    {
        abort_unless($request->user()->client_id === null || $request->user()->client_id === $client, 403);
    }

    private function operators(): Collection
    {
        return User::query()->where('active', true)->whereHas('role', fn (Builder $query) => $query->where('slug', Role::ALMACEN))->orderBy('name')->get();
    }

    private function scopeRules(): array
    {
        return [
            ...$this->assignmentRules(),
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')->where('active', true)],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'zone' => ['required', 'string', 'max:255'],
        ];
    }

    private function assignmentRules(): array
    {
        return [
            'counter_id' => ['required', 'integer', 'exists:users,id'],
            'recounter_id' => ['required', 'integer', 'different:counter_id', 'exists:users,id'],
        ];
    }
}
