<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Activity\UserActivityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $request->session()->forget('two_factor_login');
        $challenge = null;
        $signedIn = Auth::attemptWhen([...$credentials, 'active' => true],
            function (User $actor) use (&$challenge): bool {
                if ($actor->two_factor_secret === null) {
                    return true;
                }

                $challenge = ['user' => $actor->id, 'version' => $actor->two_factor_version, 'until' => now()->addMinutes(5)->timestamp];

                return false;
            },
            $request->boolean('remember')
        );
        if ($challenge !== null) {
            $request->session()->regenerate();
            $request->session()->put('two_factor_login', $challenge);

            return to_route('login.two-factor');
        }

        if (! $signedIn) {
            throw ValidationException::withMessages([
                'email' => 'No hemos podido validar tus credenciales. Revisa el email y la contraseña.',
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user();

        if ($user instanceof User) {
            $request->session()->put('two_factor_version', $user->two_factor_version);
            $this->activity->startSession($request, $user);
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
