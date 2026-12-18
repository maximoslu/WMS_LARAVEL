<?php

namespace App\Http\Middleware;

use App\Models\IntegrationConnection;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateIntegration
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $token = $request->bearerToken();
        $connection = $token && preg_match('/\Awms_lab_[a-f0-9]{64}\z/', $token)
            ? IntegrationConnection::query()->with(['client', 'actor.role'])->where('token_hash', hash('sha256', $token))->first()
            : null;

        if (! $connection?->isUsable()) {
            return response()->json(['message' => 'Credencial de integración no válida.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        abort_unless(collect($scopes)->contains($connection->permits(...)), 403);
        $request->attributes->set(IntegrationConnection::class, $connection);

        return $next($request);
    }
}
