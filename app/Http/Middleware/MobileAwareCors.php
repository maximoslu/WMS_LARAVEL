<?php

namespace App\Http\Middleware;

use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileLabBoundary;
use App\Support\Mobile\MobileProblem;
use Closure;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class MobileAwareCors extends HandleCors
{
    public function handle($request, Closure $next)
    {
        if (! $request->is('api/mobile/v1', 'api/mobile/v1/*')) {
            return parent::handle($request, $next);
        }

        $origin = $request->headers->get('Origin');
        $native = in_array($origin, ['https://localhost', 'capacitor://localhost'], true);
        $sameOrigin = $origin === null || $origin === 'https://localhost:18191';

        if (MobileLabBoundary::allowsDatabase()) {
            Request::setTrustedProxies(['127.0.0.1', '::1'], Request::HEADER_X_FORWARDED_PROTO);
        }
        if (! MobileLabBoundary::allowsRequest($request)) {
            throw new MobileProblem(404, 'not_found');
        }

        if (! $native && ! $sameOrigin) {
            throw new MobileProblem(403, 'origin_forbidden');
        }

        if ($request->isMethod('OPTIONS')) {
            $response = MobileApiResponse::protect($request, response()->noContent());
        } else {
            $response = $next($request);
        }

        if ($native && $response instanceof Response) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, DELETE, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type, Idempotency-Key, X-Mobile-Revision');
            $exposed = 'X-Correlation-Id, Retry-After, Content-Length, Cache-Control';
            if ($request->routeIs('mobile.returns.evidence.content', 'mobile.portal.incident-cases.attachment-content', 'mobile.tasks.receipt-check-document.content', 'mobile.shipments.delivery-note.content')) {
                $exposed .= ', X-Content-Type-Options';
            }
            if ($request->routeIs('mobile.tasks.receipt-check-document.content', 'mobile.shipments.delivery-note.content')) {
                $exposed .= ', Content-Disposition';
            }
            $response->headers->set('Access-Control-Expose-Headers', $exposed);
            $response->setVary('Origin', false);
        }

        return $response;
    }
}
