<?php

namespace App\Http\Controllers\Pda;

use App\Http\Controllers\Controller;
use App\Services\Pda\PdaIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Cookie;

final class PdaIdentityController extends Controller
{
    public function __construct(private PdaIdentity $identity) {}

    public function login(Request $request): JsonResponse
    {
        abort_if($request->user() !== null, 409, 'Cierra la sesión web del WMS antes de identificarte en el terminal.');
        $byPassword = $request->has('username');
        $data = $this->validatePrivateInput($request, $byPassword
            ? [
                'username' => ['required', 'string', 'max:64'],
                'password' => ['required', 'string', 'max:72'],
            ]
            : [
                'email' => ['required', 'string', 'email', 'max:255'],
                'pin' => ['required', 'string', 'regex:/\A[0-9]{6,12}\z/'],
            ]);
        $outcome = $byPassword
            ? $this->identity->login($request, $data['username'], $data['password'], byPassword: true)
            : $this->identity->login($request, $data['email'], $data['pin']);
        if (isset($outcome['retry_after'])) {
            return response()->json(['message' => 'Demasiados intentos. Espera antes de volver a identificarte.'], 429)
                ->header('Retry-After', (string) $outcome['retry_after'])->header('Cache-Control', 'private, no-store');
        }
        if (isset($outcome['invalid'])) {
            throw ValidationException::withMessages([
                $byPassword ? 'username' : 'pin' => 'No se ha podido identificar al operario en este dispositivo.',
            ]);
        }
        if (isset($outcome['web_only'])) {
            return response()->json(['message' => 'Completa el acceso en el WMS web y cierra esa sesión antes de volver al terminal.'], 428)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->json([
            'user' => $outcome['user']->only('id', 'name'),
            'device' => $outcome['device']->only('id', 'label', 'client_id', 'warehouse_id'),
            'expires_at' => $outcome['expires_at']->toJSON(),
        ])->withCookie($this->cookie($request, PdaIdentity::SESSION_COOKIE, $outcome['secret'], PdaIdentity::SESSION_MINUTES))
            ->header('Cache-Control', 'private, no-store');
    }

    public function logout(Request $request): JsonResponse
    {
        $this->identity->logout($request);

        return response()->json(['ok' => true])->withCookie($this->cookie($request, PdaIdentity::SESSION_COOKIE, '', -1))
            ->header('Cache-Control', 'private, no-store');
    }

    public function admin(Request $request): View
    {
        return view('pda.admin', $this->identity->admin($request->user()));
    }

    public function provision(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate($this->scopeRules() + ['label' => ['required', 'string', 'max:80']]);
        $secret = $this->identity->provision($request->user(), $data);

        return $this->acknowledge($request, 'Dispositivo PDA registrado en este navegador.')
            ->withCookie($this->cookie($request, PdaIdentity::DEVICE_COOKIE, $secret, PdaIdentity::DEVICE_MINUTES));
    }

    public function savePin(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validatePrivateInput($request, $this->scopeRules() + [
            'user_id' => ['required', 'integer', 'min:1'],
            'pin' => ['required', 'string', 'regex:/\A[0-9]{6,12}\z/', 'confirmed'],
        ]);
        $this->identity->savePin($request->user(), $data);

        return $this->acknowledge($request, 'PIN de operario establecido.');
    }

    public function revokePin(Request $request, int $user): JsonResponse|RedirectResponse
    {
        $data = $request->validate($this->scopeRules());
        $this->identity->revokePin($request->user(), $user, (int) $data['client_id'], (int) $data['warehouse_id']);

        return $this->acknowledge($request, 'PIN de operario revocado.');
    }

    public function revokeDevice(Request $request, int $device): JsonResponse|RedirectResponse
    {
        $this->identity->revokeDevice($request->user(), $device);

        return $this->acknowledge($request, 'Dispositivo PDA revocado.');
    }

    private function scopeRules(): array
    {
        return ['client_id' => ['required', 'integer', 'min:1'], 'warehouse_id' => ['required', 'integer', 'min:1']];
    }

    private function validatePrivateInput(Request $request, array $rules): array
    {
        $input = $request->all();
        $request->replace($request->except(['pin', 'pin_confirmation', 'password', 'password_confirmation']));

        return Validator::make($input, $rules)->validate();
    }

    private function acknowledge(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message])->header('Cache-Control', 'private, no-store')
            : back()->with('status', $message);
    }

    private function cookie(Request $request, string $name, string $value, int $minutes): Cookie
    {
        return Cookie::create($name, $value, now()->addMinutes($minutes), PdaIdentity::COOKIE_PATH,
            secure: $request->isSecure() || app()->isProduction() || (bool) config('session.secure'),
            httpOnly: true, sameSite: Cookie::SAMESITE_STRICT);
    }
}
