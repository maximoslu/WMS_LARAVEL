<?php

namespace App\Http\Middleware;

use App\Services\ClientExperience\PortalExperience;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureClientExperienceAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(PortalExperience::class)->availableFor($request->user()), 403);

        return $next($request);
    }
}
