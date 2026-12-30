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

    public static function allowsReturns(?Client $client): bool
    {
        return self::allowsClient($client) && ! self::pilotMode();
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::enabled(), 404);
        if ($request->routeIs('client-portal.*')) {
            $client = $request->user()?->client;
            $allowed = $request->routeIs('client-portal.returns.*', 'client-portal.return-request.*')
                ? self::allowsReturns($client) : self::allowsClient($client);
            abort_unless($allowed, 404);
        }

        return $next($request);
    }
}
