<?php

namespace App\Http\Controllers;

use App\Services\Integrations\ClientIntegrationCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ClientPortalIntegrationsController extends Controller
{
    public function index(Request $request, ClientIntegrationCatalog $catalog): View
    {
        return view('client.portal.integrations.index', [
            'connections' => $catalog->connections($request->user()->client_id),
        ]);
    }

    public function show(Request $request, ClientIntegrationCatalog $catalog, int $connection): View
    {
        $actor = $request->user();
        $store = collect($catalog->connections($actor->client_id))->firstWhere('id', $connection);
        abort_unless($store, 404);

        return view('client.portal.integrations.show', [
            'connection' => $store,
            'orders' => $catalog->orderSync($actor->client_id, $connection),
            'canConfigure' => $actor->portal_permissions === null && $store['provider'] === 'shop_lab' && ! $store['revoked']
                && CarbonImmutable::parse($store['expires_at'])->isFuture(),
        ]);
    }

    public function update(Request $request, ClientIntegrationCatalog $catalog, int $connection): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->portal_permissions === null, 403);
        $catalog->configureStore($actor, $connection, $request->only(['store_name', 'sync_enabled']));

        return to_route('client-portal.integrations.show', $connection)->with('status', 'Preferencias de la tienda guardadas.');
    }
}
