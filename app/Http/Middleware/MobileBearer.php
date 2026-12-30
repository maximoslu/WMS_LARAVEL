<?php

namespace App\Http\Middleware;

use App\Services\Mobile\MobileSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class MobileBearer
{
    public function __construct(private readonly MobileSessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->sessions->user($request);
        $request->setUserResolver(static fn () => $user);

        return $next($request);
    }
}
