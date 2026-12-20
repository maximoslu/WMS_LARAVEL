<?php

namespace App\Http\Middleware;

use App\Models\Client;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureClientPortalSelfService
{
    public static function enabled(): bool
    {
        return config('wms.client_portal_self_service_enabled') === true;
    }

    public static function pilotMode(): bool
    {
        return config('wms.client_portal_self_service_pilot_only') === true;
    }

    public static function allowsClient(?Client $client): bool
    {
        return self::enabled() && $client?->active
            && (! self::pilotMode() || $client->portal_self_service_pilot_enabled);
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::enabled(), 404);
        if ($request->routeIs('client-portal.*')) {
            abort_unless(self::allowsClient($request->user()?->client), 404);
            abort_if(self::pilotMode() && $request->routeIs('client-portal.returns.*', 'client-portal.return-request.*'), 404);
        }

        return $next($request);
    }
}
