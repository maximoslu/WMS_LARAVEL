<?php

namespace App\Support\Mobile;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class MobileApiResponse
{
    public static function correlation(Request $request): string
    {
        return $request->attributes->get('mobile_correlation_id') ?? tap(
            (string) Str::uuid(),
            fn (string $id) => $request->attributes->set('mobile_correlation_id', $id),
        );
    }

    public static function protect(Request $request, Response $response): Response
    {
        $response->headers->set('X-Correlation-Id', self::correlation($request));
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public static function requireEmptyJsonObject(Request $request): void
    {
        abort_unless(preg_match('/\A[ \t\r\n]*\{[ \t\r\n]*\}[ \t\r\n]*\z/', $request->getContent()) === 1, 422);
    }

    public static function exception(Throwable $error, Request $request): ?Response
    {
        if (! $request->is('api/mobile/v1', 'api/mobile/v1/*')) {
            return null;
        }

        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
        $status = $error instanceof ValidationException ? 422 : $status;
        $body = [
            'code' => $error instanceof MobileProblem ? $error->problemCode : match ($status) {
                400 => 'invalid_request',
                401 => 'invalid_credentials',
                403 => 'forbidden',
                404 => 'not_found',
                405 => 'method_not_allowed',
                409 => 'conflict',
                413 => 'request_too_large',
                422 => 'validation_failed',
                429 => 'rate_limited',
                default => 'request_failed',
            },
            'correlationId' => self::correlation($request),
        ];

        if ($error instanceof ValidationException) {
            $body['invalidFields'] = array_slice(array_values(array_filter(
                array_keys($error->errors()),
                fn (string $key): bool => preg_match('/\A[A-Za-z][A-Za-z0-9._-]{0,95}\z/', $key) === 1,
            )), 0, 30);
        }

        $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];

        return self::protect($request, response()->json($body, $status, $headers));
    }
}
