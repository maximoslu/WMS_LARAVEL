<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Activity\OperatorActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class OperatorActivityController extends Controller
{
    public function index(Request $request, OperatorActivity $activity): View
    {
        $viewer = $this->authorizeStaff($request);
        $filters = $request->validate([
            'worker_id' => ['nullable', 'integer', 'min:1'],
            'client_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'category' => ['nullable', Rule::in(array_keys(OperatorActivity::CATEGORIES))],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), 'after_or_equal:date_from')],
            'reference' => ['nullable', 'string', 'max:100'],
            'document' => ['nullable', 'string', 'max:100'],
        ]);
        $filters['date_to'] ??= now('Europe/Madrid')->toDateString();
        $filters['date_from'] ??= Carbon::parse($filters['date_to'], 'Europe/Madrid')->subDays(30)->toDateString();
        $query = $activity->query($filters, $viewer->client_id);
        $rows = (clone $query)->orderByDesc('happened_at')->orderByDesc('id')->orderBy('record_source')
            ->paginate(30)->withQueryString();
        $warehouses = Warehouse::query()->when($viewer->client_id !== null, fn ($sites) => $sites
            ->where(fn ($scope) => $scope->where('client_id', $viewer->client_id)->orWhereNull('client_id')))
            ->orderBy('name')->get(['id', 'name']);
        $workers = User::query()->whereHas('role', fn ($role) => $role->where('slug', Role::ALMACEN))
            ->when($viewer->client_id !== null, fn ($users) => $users->where(fn ($scope) => $scope
                ->where('client_id', $viewer->client_id)->orWhereExists(fn ($scopes) => $scopes->selectRaw('1')
                ->from('operational_task_scopes')->whereColumn('user_id', 'users.id')
                ->where('client_id', $viewer->client_id)->where('enabled', true))))
            ->orderBy('name')->get(['id', 'name', 'active']);
        $clients = Client::query()->when($viewer->client_id !== null, fn ($clients) => $clients->whereKey($viewer->client_id))
            ->orderBy('name')->get(['id', 'name']);

        return view('operators-activity.index', [
            'filters' => $filters,
            'categories' => OperatorActivity::CATEGORIES,
            'activities' => $rows,
            'summary' => $activity->summary($query),
            'users' => $workers,
            'warehouses' => $warehouses,
            'clients' => $clients,
            'clientNames' => $clients->pluck('name', 'id'),
            'warehouseNames' => $warehouses->pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, string $source, int $id, OperatorActivity $activity): View
    {
        $viewer = $this->authorizeStaff($request);
        $row = $activity->query(clientScope: $viewer->client_id)
            ->where('record_source', $source)->where('id', $id)->first();
        abort_if($row === null, 404);
        $movementWarehouses = DB::table('inventory_movements')->where('correlation_id', $row->correlation_id)
            ->where('client_id', $row->client_id)->distinct()->pluck('warehouse_id');
        $snapshotWarehouses = $source === 'audit'
            ? (AuditLog::query()->findOrFail($id)->metadata['warehouse_ids'] ?? [])
            : [];

        return view('operators-activity.show', [
            'activity' => $row,
            'category' => OperatorActivity::CATEGORIES[$row->category],
            'client' => Client::query()->find($row->client_id)?->name,
            'warehouses' => Warehouse::query()->whereKey($movementWarehouses->push($row->warehouse_id, $row->origin_warehouse_id, ...$snapshotWarehouses)
                ->filter()->unique()->values()->all())->orderBy('name')->pluck('name')->implode(' · '),
            'details' => $activity->detail($row),
        ]);
    }

    private function authorizeStaff(Request $request): User
    {
        $viewer = $request->user();
        abort_unless($viewer?->active && ($viewer->hasRole(Role::ADMINISTRACION) || $viewer->hasRole(Role::SUPERADMIN)), 403);

        return $viewer;
    }
}
