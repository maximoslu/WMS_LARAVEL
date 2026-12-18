<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\PickingExceptions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

final class PickingExceptionsController extends Controller
{
    public function __invoke(Request $request, TaskAccess $access, PickingExceptions $query): Response
    {
        abort_unless(GuidedPicking::enabled(), 404);
        $actor = $access->actor($request->user());
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);

        $kinds = OrderProcesses::enabled() ? PickingExceptions::FILTERS : array_slice(PickingExceptions::FILTERS, 0, 3, true);
        $input = $request->validate(['kind' => ['nullable', Rule::in(array_keys($kinds))]]);
        $kind = $input['kind'] ?? 'all';
        $scopes = $this->scopes($actor);
        $scope = $request->query('scope', $scopes->keys()->first());
        abort_if($scope !== null && (! is_string($scope) || ! $scopes->has($scope)), 404);
        [$client, $warehouse] = $scopes->get($scope, [null, null]);
        $rows = null;
        $orders = collect();
        if ($client && $warehouse) {
            abort_unless($access->allows($actor, $client->id, $warehouse->id), 404);
            $rows = $query->forScope($client->id, $warehouse->id, $kind);
            $orders = MerchandiseRequest::query()->where('client_id', $client->id)
                ->whereKey($rows->getCollection()->pluck('order_id')->unique())->get()->keyBy('id');
        }

        return response()->view('picking.exceptions.index', compact('scope', 'scopes', 'client', 'warehouse', 'kind', 'kinds', 'rows', 'orders'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function scopes(User $actor): Collection
    {
        $grants = OperationalTaskScope::query()->where('user_id', $actor->id)->where('enabled', true);
        $clients = Client::query()->where('active', true)->whereNotNull('stock_reservations_enabled_at')
            ->when($actor->client_id !== null, fn ($query) => $query->whereKey($actor->client_id))
            ->unless($actor->isSuperAdmin(), fn ($query) => $query->whereIn('id', (clone $grants)->select('client_id')))
            ->orderBy('name')->get()->reject(fn (Client $client) => $client->allowsUnitStockDeficit());
        $warehouses = Warehouse::query()->where('active', true)
            ->unless($actor->isSuperAdmin(), fn ($query) => $query->whereIn('id', (clone $grants)->select('warehouse_id')))
            ->orderBy('name')->get();
        $pairs = $grants->get(['client_id', 'warehouse_id'])->keyBy(fn ($grant) => $grant->client_id.':'.$grant->warehouse_id);

        return $clients->flatMap(fn ($client) => $warehouses
            ->filter(fn ($warehouse) => ($warehouse->client_id === null || (int) $warehouse->client_id === $client->id)
                && ($actor->isSuperAdmin() || $pairs->has($client->id.':'.$warehouse->id)))
            ->mapWithKeys(fn ($warehouse) => [$client->id.':'.$warehouse->id => [$client, $warehouse]]));
    }
}
