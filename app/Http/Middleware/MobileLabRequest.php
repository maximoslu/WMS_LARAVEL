<?php

namespace App\Http\Middleware;

use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileLabBoundary;
use App\Support\Mobile\MobileProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class MobileLabRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! MobileLabBoundary::allowsRequest($request) || ! MobileLabBoundary::hasMarkedSchema()) {
            throw new MobileProblem(404, 'not_found');
        }

        if (! $request->routeIs('mobile.environment')) {
            $supported = (string) config('mobile.revision');
            if ($request->header('X-Mobile-Revision') !== $supported) {
                throw new MobileProblem(426, 'client_revision_unsupported');
            }
        }

        if ($request->isMethod('POST') && ! $request->isJson()) {
            throw new MobileProblem(415, 'content_type_unsupported');
        }

        if (strlen($request->getContent()) > 8192) {
            throw new MobileProblem(413, 'request_too_large');
        }

        return MobileApiResponse::protect($request, $next($request));
    }
}
