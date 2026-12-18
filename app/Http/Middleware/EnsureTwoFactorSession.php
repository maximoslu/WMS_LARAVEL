<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTwoFactorSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        if ($actor?->two_factor_version > 0 && $request->session()->get('two_factor_version') !== $actor->two_factor_version) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->with('status', 'Inicia sesión de nuevo para verificar tu acceso.');
        }

        return $next($request);
    }
}
