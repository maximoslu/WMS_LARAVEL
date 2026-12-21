<?php

namespace App\Http\Middleware;

use App\Models\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictWarehouseOperators
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->hasRole(Role::OPERARIO) && ! $request->is('terminal-pda', 'terminal-pda/*')
            && ! $request->routeIs('logout')) {
            if ($request->routeIs('dashboard') && ! $request->expectsJson()) {
                return redirect()->route('pda.terminal');
            }

            abort(403);
        }

        return $next($request);
    }
}
