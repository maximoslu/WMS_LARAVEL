<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureOperatorSession;
use App\Models\User;
use App\Services\Activity\UserActivityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(private readonly UserActivityService $activity) {}

    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required_without:username', 'nullable', 'string', 'max:255'],
            'username' => ['required_without:email', 'nullable', 'string', 'max:64', 'prohibits:email'],
            'password' => ['required', 'string', 'max:4096'],
        ]);
        $identifier = Str::lower(trim($validated['username'] ?? $validated['email']));
        $byEmail = str_contains($identifier, '@') && ! isset($validated['username']);
        $credentials = $byEmail
            ? ['username' => null, fn (Builder $query) => $query->whereRaw('LOWER(email) = ?', [$identifier])]
            : ['username' => $identifier];
        $account = 'wms-login:account:'.hash('sha256', $identifier);
        $address = 'wms-login:address:'.hash('sha256', (string) $request->ip());

        if (RateLimiter::tooManyAttempts($account, 10) || RateLimiter::tooManyAttempts($address, 30)) {
            $retry = max(RateLimiter::availableIn($account), RateLimiter::availableIn($address));
            abort(429, 'Demasiados intentos. Espera antes de volver a iniciar sesión.', ['Retry-After' => (string) $retry]);
        }

        $request->session()->forget('two_factor_login');
        $challenge = null;
        $signedIn = ($byEmail || strlen($validated['password']) <= 72) && Auth::attemptWhen(
            [...$credentials, 'password' => $validated['password'], 'active' => true],
            function (User $actor) use (&$challenge, $byEmail): bool {
                if (! $byEmail && ! $actor->isWarehouseOperator()) {
                    return false;
                }
                if ($actor->two_factor_secret === null) {
                    return true;
                }

                $challenge = [
                    'user' => $actor->id, 'version' => $actor->two_factor_version,
                    EnsureOperatorSession::VERSION => $actor->operator_session_version,
                    'until' => now()->addMinutes(5)->timestamp,
                ];

                return false;
            },
            $byEmail && $request->boolean('remember')
        );
        if ($signedIn || $challenge !== null) {
            RateLimiter::clear($account);
        }
        if ($challenge !== null) {
            $request->session()->regenerate();
            $request->session()->put('two_factor_login', $challenge);

            return to_route('login.two-factor');
        }

        if (! $signedIn) {
            RateLimiter::hit($account, 60);
            RateLimiter::hit($address, 60);
            throw ValidationException::withMessages([
                isset($validated['username']) ? 'username' : 'email' => 'No hemos podido validar tus credenciales. Revisa el usuario y la contraseña.',
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user();

        if ($user instanceof User) {
            $request->session()->put('two_factor_version', $user->two_factor_version);
            $this->activity->startSession($request, $user);
            if ($user->isWarehouseOperator()) {
                $request->session()->put(EnsureOperatorSession::VERSION, $user->operator_session_version);

                return $user->must_change_password
                    ? to_route('operator.password.edit')
                    : redirect()->intended(route('stock.index'));
            }
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $this->activity->closeSession($request, $user);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
