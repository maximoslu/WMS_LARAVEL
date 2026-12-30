<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureClientPortalAccess
{
    public static function allows(?User $user): bool
    {
        return $user?->active && $user->hasRole(Role::CLIENTE) && $user->client?->active;
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::allows($request->user()), 403);

        return $next($request);
    }
}
