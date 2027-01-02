<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureOperatorSession;
use App\Models\User;
use App\Services\Activity\UserActivityService;
use App\Services\Auth\AccountTwoFactor;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class AccountTwoFactorController extends Controller
{
    public function settings(Request $request, AccountTwoFactor $factor): Response
    {
        $pending = $this->pending($request);
        $actor = $request->user();
        $secret = $pending && $actor->two_factor_secret === null ? Crypt::decryptString($pending['secret']) : null;

        return response()->view('auth.two-factor-settings', [
            'enabled' => $actor->two_factor_secret !== null,
            'secret' => $secret,
            'qr' => $secret ? (new Writer(new ImageRenderer(new RendererStyle(180, 2), new SvgImageBackEnd)))
                ->writeString($factor->enrollmentUri($actor, $secret)) : null,
            'recoveryCodes' => ($codes = $request->session()->pull('two_factor_new_codes')) ? Crypt::decrypt($codes) : null,
        ], headers: ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function start(Request $request, AccountTwoFactor $factor): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $actor = $request->user();
        abort_unless($actor->active && $actor->two_factor_secret === null, 409);
        $request->session()->put('two_factor_pending', [
            'user' => $actor->id, 'secret' => Crypt::encryptString($factor->newSecret()),
            'until' => now()->addMinutes(10)->timestamp,
        ]);

        return to_route('profile.security.index');
    }

    public function enable(Request $request, AccountTwoFactor $factor): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $pending = $this->pending($request);
        abort_unless($pending, 409, 'El registro ha caducado. Inícialo de nuevo.');
        $secret = Crypt::decryptString($pending['secret']);
        $step = $factor->enrollmentStep($secret, $data['code']);
        if ($step === false) {
            throw ValidationException::withMessages(['code' => 'El código de tu aplicación no coincide.']);
        }

        $codes = $factor->newRecoveryCodes();
        $version = DB::transaction(function () use ($request, $secret, $step, $codes): int {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->active && $actor->two_factor_secret === null, 409);
            $actor->forceFill([
                'two_factor_secret' => $secret, 'two_factor_last_step' => $step,
                'two_factor_recovery_hashes' => array_map(fn ($value) => hash('sha256', $value), $codes),
                'two_factor_version' => $actor->two_factor_version + 1, 'remember_token' => Str::random(60),
            ])->save();

            return $actor->two_factor_version;
        });
        $request->session()->regenerate();
        $request->session()->forget('two_factor_pending');
        $request->session()->put(['two_factor_version' => $version, 'two_factor_new_codes' => Crypt::encrypt($codes)]);

        return to_route('profile.security.index')->with('status', 'Doble factor activado.');
    }

    public function disable(Request $request, AccountTwoFactor $factor): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'current_password'], 'code' => ['required', 'string', 'max:32']]);
        $version = DB::transaction(function () use ($request, $factor, $data): int {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->active && $actor->two_factor_secret !== null, 409);
            if (! $factor->consume($actor, $data['code'])) {
                throw ValidationException::withMessages(['code' => 'El código no es válido o ya se usó.']);
            }
            $actor->forceFill([
                'two_factor_secret' => null, 'two_factor_last_step' => null, 'two_factor_recovery_hashes' => null,
                'two_factor_version' => $actor->two_factor_version + 1, 'remember_token' => Str::random(60),
            ])->save();

            return $actor->two_factor_version;
        });
        $request->session()->regenerate();
        $request->session()->forget(['two_factor_pending', 'two_factor_new_codes']);
        $request->session()->put('two_factor_version', $version);

        return to_route('profile.security.index')->with('status', 'Doble factor revocado.');
    }

    public function challenge(Request $request): Response
    {
        if (! $this->loginPending($request)) {
            return to_route('login');
        }

        return response()->view('auth.two-factor-challenge', headers: ['Cache-Control' => 'no-store']);
    }

    public function verify(Request $request, AccountTwoFactor $factor, UserActivityService $activity): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $pending = $this->loginPending($request);
        if (! $pending) {
            return to_route('login');
        }

        $actor = DB::transaction(function () use ($pending, $factor, $data): User {
            $actor = User::query()->lockForUpdate()->find($pending['user']);
            abort_unless($actor?->active && $actor->two_factor_secret !== null
                && $actor->two_factor_version === $pending['version'], 403);
            abort_if($actor->isWarehouseOperator()
                && $actor->operator_session_version !== ($pending[EnsureOperatorSession::VERSION] ?? null), 403);
            if (! $factor->consume($actor, $data['code'])) {
                throw ValidationException::withMessages(['code' => 'El código no es válido o ya se usó.']);
            }

            return $actor;
        });
        $request->session()->forget('two_factor_login');
        Auth::login($actor);
        $request->session()->regenerate();
        $request->session()->put('two_factor_version', $actor->two_factor_version);
        $activity->startSession($request, $actor);
        if ($actor->isWarehouseOperator()) {
            $request->session()->put(EnsureOperatorSession::VERSION, $actor->operator_session_version);

            return $actor->must_change_password
                ? to_route('operator.password.edit')
                : redirect()->intended(route('stock.index'));
        }

        return redirect()->intended(route('dashboard'));
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get('two_factor_pending');

        return $pending && $pending['user'] === $request->user()->id && $pending['until'] >= now()->timestamp ? $pending : null;
    }

    private function loginPending(Request $request): ?array
    {
        $pending = $request->session()->get('two_factor_login');

        return $pending && $pending['until'] >= now()->timestamp ? $pending : null;
    }
}
