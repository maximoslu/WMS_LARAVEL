<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class WarehouseOperatorController extends Controller
{
    public function index(): View
    {
        return view('shift-board.operators', [
            'operators' => $this->operators()->orderBy('name')->orderBy('id')->paginate(25),
        ]);
    }

    public function store(Request $request, AuditLogService $audit): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $data, $audit): void {
            $role = Role::query()->where('slug', Role::OPERARIO)->firstOrFail();
            $operator = User::query()->create($data + [
                'role_id' => $role->id,
                'active' => true,
                'password' => Hash::make(Str::random(64)),
            ]);
            $audit->record('warehouse_operator_created', 'operational_tasks', 'Cuenta nominativa de Operario creada.',
                auditable: $operator, user: $request->user());
        });

        return to_route('warehouse-operators.index')->with('status', 'Operario guardado. Habilita su ámbito y PIN en Terminal PDA.');
    }

    public function update(Request $request, int $operator, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $operator, $audit): void {
            $account = $this->operators()->lockForUpdate()->findOrFail($operator);
            $previous = $account->only(['name', 'email', 'active']);
            $account->update($this->validated($request, $account) + ['active' => $request->boolean('active')]);
            if ($account->wasChanged(['email', 'active'])) {
                DB::table('pda_sessions')->whereNull('revoked_at')
                    ->whereIn('pda_pin_id', DB::table('pda_pins')->where('user_id', $account->id)->select('id'))
                    ->update(['revoked_at' => now()]);
            }
            if ($account->wasChanged()) {
                $audit->record('warehouse_operator_updated', 'operational_tasks', 'Cuenta nominativa de Operario actualizada.',
                    auditable: $account, user: $request->user(), oldValues: $previous,
                    newValues: $account->only(['name', 'email', 'active']));
            }
        });

        return to_route('warehouse-operators.index')->with('status', 'Operario actualizado.');
    }

    private function operators(): Builder
    {
        return User::query()->whereHas('role', fn (Builder $role) => $role->where('slug', Role::OPERARIO));
    }

    private function validated(Request $request, ?User $operator = null): array
    {
        $email = Rule::unique('users', 'email');
        if ($operator) {
            $email->ignore($operator);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', $email],
        ]);
    }
}
