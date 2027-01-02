<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureOperatorSession;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\OperatorPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class OperatorPasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        abort_unless($request->user()->isWarehouseOperator(), 403);

        return response()->view('auth.operator-password', headers: ['Cache-Control' => 'no-store']);
    }

    public function update(Request $request, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()->isWarehouseOperator(), 403);
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:4096'],
            'password' => [...OperatorPassword::rules(), 'different:current_password'],
        ]);
        $version = DB::transaction(function () use ($validated, $request, $audit): int {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->active && $user->isWarehouseOperator()
                && $user->operator_session_version === $request->session()->get(EnsureOperatorSession::VERSION), 403);
            if (strlen($validated['current_password']) > 72 || ! Hash::check($validated['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual no coincide.']);
            }

            $user->rotateOperatorSessions();
            $user->forceFill(['password' => Hash::make($validated['password']), 'must_change_password' => false])->save();
            $audit->record('password_changed', 'users', 'Cambio de contraseña del operario.', auditable: $user, user: $user);

            return $user->operator_session_version;
        }, 3);

        $request->session()->put(EnsureOperatorSession::VERSION, $version);
        $request->session()->regenerateToken();

        return redirect()->intended(route('stock.index'))->with('status', 'Contraseña actualizada.');
    }
}
