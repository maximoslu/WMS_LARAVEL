<?php

namespace App\Http\Middleware;

use App\Support\OperatorAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictWarehouseOperators
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isWarehouseOperator()) {
            abort_unless(OperatorAccess::allowsRoute($request->route()?->getName()), 403);
        }

        return $next($request);
    }
}
