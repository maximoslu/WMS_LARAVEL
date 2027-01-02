<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureOperatorSession
{
    public const VERSION = 'operator_session_version';

    public function handle(Request $request, Closure $next): Response
    {
        $operator = $request->user();
        if ($operator?->username === null) {
            return $next($request);
        }

        if (! $operator->active || ! $operator->isWarehouseOperator()
            || $request->session()->get(self::VERSION) !== $operator->operator_session_version) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'La sesión ya no está autorizada.'], 401)
                : to_route('login')->with('status', 'Inicia sesión de nuevo para verificar tu acceso.');
        }

        if ($operator->must_change_password && ! $request->routeIs('operator.password.*', 'logout')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Cambia la contraseña inicial para continuar.'], 428)
                : to_route('operator.password.edit');
        }

        return $next($request);
    }
}
