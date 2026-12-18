<?php

namespace App\Http\Middleware;

use App\Services\Integrations\BuyerOperationAccess;
use App\Services\Integrations\BuyerOperations;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureBuyerPortalAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('wms.buyer_portal_enabled')
            && class_exists(BuyerOperationAccess::class) && class_exists(BuyerOperations::class)
            && IntegrationLabEnabled::enabled(), 404);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
