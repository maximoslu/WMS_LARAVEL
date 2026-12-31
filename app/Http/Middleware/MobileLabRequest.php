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

        if ($request->routeIs('mobile.returns.inspection.evidence.store')) {
            $mediaType = strtolower(trim(explode(';', $request->header('Content-Type', ''), 2)[0]));
            if ($mediaType !== 'multipart/form-data') {
                throw new MobileProblem(415, 'content_type_unsupported');
            }
            // The laboratory proxy also enforces this limit while forwarding the body.
            $length = $request->header('Content-Length');
            if ($length !== null && (! ctype_digit($length) || (int) $length > 2 * 1024 * 1024)) {
                throw new MobileProblem(413, 'request_too_large');
            }
        } else {
            if ($request->isMethod('POST') && ! $request->isJson()) {
                throw new MobileProblem(415, 'content_type_unsupported');
            }
            if (strlen($request->getContent()) > 8192) {
                throw new MobileProblem(413, 'request_too_large');
            }
        }

        return MobileApiResponse::protect($request, $next($request));
    }
}
