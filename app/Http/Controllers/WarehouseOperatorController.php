<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperatorProfileRequest;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Support\OperatorPassword;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WarehouseOperatorController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? 'all';
        $operators = User::query()->whereNotNull('username')->whereHas('role', fn ($query) => $query->where('slug', Role::ALMACEN))
            ->with('operatorWarehouses')
            ->when($status !== 'all', fn ($query) => $query->where('active', $status === 'active'))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$search.'%')->orWhere('username', 'like', '%'.$search.'%')))
            ->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();

        return view('operators.index', compact('operators', 'search', 'status'));
    }

    public function create(): View
    {
        return $this->form(null);
    }

    public function edit(User $operator): View
    {
        abort_unless($operator->isWarehouseOperator(), 404);

        return $this->form($operator);
    }

    public function store(OperatorProfileRequest $request): RedirectResponse
    {
        $operator = $this->saveProfile($request, null);

        return redirect()->route('operators.edit', $operator)->with('status', 'Operario creado.');
    }

    public function update(OperatorProfileRequest $request, User $operator): RedirectResponse
    {
        $this->saveProfile($request, $operator);

        return redirect()->route('operators.edit', $operator)->with('status', 'Operario actualizado.');
    }

    public function status(Request $request, User $operator): RedirectResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $active = (bool) $data['active'];
        DB::transaction(function () use ($operator, $active): void {
            $locked = $this->lockOperator($operator);
            if ($locked->active === $active) {
                return;
            }

            $locked->forceFill(['active' => $active]);
            $locked->rotateOperatorSessions();
            $locked->save();
            $this->record($locked, $active ? 'operator_activated' : 'operator_deactivated',
                $active ? 'Operario activado.' : 'Operario desactivado.', ['active' => ! $active], ['active' => $active]);
        }, 3);

        return redirect()->route('operators.edit', $operator)->with('status', $active ? 'Cuenta activada.' : 'Cuenta desactivada.');
    }

    public function resetPassword(Request $request, User $operator): RedirectResponse
    {
        abort_unless($operator->isWarehouseOperator(), 404);
        $data = $request->validate([
            'password' => OperatorPassword::rules(),
            'must_change_password' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($operator, $data): void {
            $locked = $this->lockOperator($operator);
            $locked->forceFill([
                'password' => Hash::make($data['password']),
                'must_change_password' => $data['must_change_password'],
            ]);
            $locked->rotateOperatorSessions();
            $locked->save();
            $this->record($locked, 'operator_credentials_reset', 'Contraseña del operario restablecida.');
        }, 3);

        return redirect()->route('operators.edit', $operator)->with('status', 'Contraseña restablecida. Las sesiones anteriores han caducado.');
    }

    private function saveProfile(OperatorProfileRequest $request, ?User $operator): User
    {
        $data = $request->validated();
        try {
            return DB::transaction(function () use ($data, $operator): User {
                $managed = $operator === null ? new User : $this->lockOperator($operator);
                $old = $managed->exists ? $this->snapshot($managed) : [];
                $managed->forceFill([
                    'name' => $data['name'],
                    'username' => $data['username'],
                    'email' => $data['email'] ?? null,
                ]);
                $emailChanged = $managed->isDirty('email');
                if ($emailChanged) {
                    $managed->email_verified_at = null;
                }
                if (! $managed->exists) {
                    $managed->forceFill([
                        'role_id' => Role::query()->where('slug', Role::ALMACEN)->firstOrFail()->id,
                        'active' => $data['active'],
                        'password' => Hash::make($data['password']),
                        'must_change_password' => $data['must_change_password'],
                    ])->save();
                }

                $this->assignWarehouses($managed, $data['warehouse_ids'], $data['warehouse_clients'] ?? []);
                $new = $this->snapshot($managed);
                if ($old !== [] && ($old['warehouse_ids'] !== $new['warehouse_ids']
                    || $old['scopes'] !== $new['scopes'] || $managed->isDirty('username'))) {
                    $managed->rotateOperatorSessions();
                }
                $managed->save();
                if ($old !== $new || $emailChanged) {
                    $this->record($managed, $operator === null ? 'operator_created' : 'operator_updated',
                        $operator === null ? 'Operario creado.' : 'Datos o ámbitos del operario actualizados.',
                        $old, $new + ['email_changed' => $emailChanged]);
                }

                return $managed;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'El nombre de usuario o el correo ya están registrados.']);
        }
    }

    private function assignWarehouses(User $operator, array $ids, array $clientsByWarehouse): void
    {
        $warehouses = Warehouse::query()->whereKey($ids)->where('active', true)->orderBy('id')->lockForUpdate()->get();
        if ($warehouses->count() !== count($ids)) {
            throw ValidationException::withMessages(['warehouse_ids' => 'Alguna nave seleccionada ya no está disponible.']);
        }
        $pairs = [];
        foreach ($warehouses as $warehouse) {
            $requested = $warehouse->client_id === null ? ($clientsByWarehouse[$warehouse->id] ?? []) : [$warehouse->client_id];
            $clientIds = array_unique(array_map('intval', $requested));
            if ($clientIds === []) {
                continue;
            }
            $activeIds = Client::query()->whereKey($clientIds)->where('active', true)->orderBy('id')->lockForUpdate()->pluck('id');
            if ($activeIds->count() !== count($clientIds)) {
                throw ValidationException::withMessages(['warehouse_ids' => 'Alguna nave tiene asignado un cliente inactivo.']);
            }
            foreach ($activeIds as $clientId) {
                $pairs[] = ['user_id' => $operator->id, 'warehouse_id' => $warehouse->id, 'client_id' => $clientId, 'enabled' => true];
            }
        }

        $operator->operatorWarehouses()->sync($warehouses->modelKeys());
        OperationalTaskScope::query()->where('user_id', $operator->id)->where('enabled', true)->update(['enabled' => false]);
        if ($pairs !== []) {
            OperationalTaskScope::query()->upsert($pairs, ['user_id', 'client_id', 'warehouse_id'], ['enabled']);
        }
    }

    private function lockOperator(User $operator): User
    {
        $locked = User::query()->lockForUpdate()->findOrFail($operator->id);
        abort_unless($locked->isWarehouseOperator(), 404);

        return $locked;
    }

    private function snapshot(User $operator): array
    {
        return $operator->only(['name', 'username', 'active']) + [
            'warehouse_ids' => $operator->operatorWarehouses()->orderBy('warehouses.id')->pluck('warehouses.id')->all(),
            'scopes' => OperationalTaskScope::query()->where('user_id', $operator->id)->where('enabled', true)
                ->orderBy('warehouse_id')->orderBy('client_id')->get(['warehouse_id', 'client_id'])->toArray(),
        ];
    }

    private function record(User $operator, string $event, string $description, array $old = [], array $new = []): void
    {
        $warehouseIds = array_values(array_unique(array_merge(
            $old['warehouse_ids'] ?? [],
            $new['warehouse_ids'] ?? $operator->operatorWarehouses()->pluck('warehouses.id')->all(),
        )));
        $this->audit->record(
            event: $event, module: 'warehouse_operators', description: $description,
            auditable: $operator, subject: $operator, oldValues: $old, newValues: $new,
            metadata: ['warehouse_ids' => $warehouseIds],
        );
    }

    private function form(?User $operator): View
    {
        $operator?->load('operatorWarehouses');
        $warehouses = Warehouse::query()->with('client')->where('active', true)->orderBy('name')->get();
        $clients = Client::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
        $scopes = $operator === null ? [] : OperationalTaskScope::query()->where('user_id', $operator->id)->where('enabled', true)
            ->get()->groupBy('warehouse_id')->map(fn ($rows) => $rows->pluck('client_id')->all())->all();

        return view('operators.form', compact('operator', 'warehouses', 'clients', 'scopes'));
    }
}
