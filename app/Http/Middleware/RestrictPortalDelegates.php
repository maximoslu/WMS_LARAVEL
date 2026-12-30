<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ClientPortalExtensions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RestrictPortalDelegates
{
    public const ACTIONS = [
        'cases' => 'Conversaciones',
        'reports' => 'Informes',
        'returns' => 'Consulta de devoluciones',
    ];

    public static function actions(): array
    {
        return self::ACTIONS + ClientPortalExtensions::delegatedActions();
    }

    public static function allowsRoute(User $actor, string $name): bool
    {
        if ($actor->portal_permissions === null) {
            return true;
        }

        $actions = self::actions();
        foreach ($actor->portal_permissions as $action) {
            if (is_string($action) && array_key_exists($action, $actions) && Str::startsWith($name, "client-portal.$action.")) {
                return true;
            }
        }

        return false;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        if (! $actor || $actor->portal_permissions === null || $request->routeIs('logout')) {
            return $next($request);
        }

        abort_unless($actor->active && $actor->client?->active, 403);
        if ($request->is('/') || $request->routeIs('dashboard')) {
            return to_route('client-portal.delegate');
        }

        if ($request->routeIs('client-portal.delegate', 'profile.edit', 'profile.security.*', 'notifications.index',
            'notifications.read', 'notifications.read-all', 'client-portal.preferences')) {
            return $next($request);
        }

        abort_unless(self::allowsRoute($actor, $request->route()?->getName() ?? ''), 403);

        return $next($request);
    }
}
