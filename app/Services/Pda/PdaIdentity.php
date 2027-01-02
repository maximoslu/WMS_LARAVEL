<?php

namespace App\Services\Pda;

use App\Models\PdaDevice;
use App\Models\PdaPin;
use App\Models\PdaSession;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class PdaIdentity
{
    public const DEVICE_COOKIE = 'wms_pda_device';

    public const SESSION_COOKIE = 'wms_pda_session';

    public const COOKIE_PATH = '/terminal-pda';

    public const DEVICE_MINUTES = 129600;

    public const SESSION_MINUTES = 480;

    private const ATTEMPT_MINUTES = 15;

    private const ACCOUNT_ATTEMPTS = 5;

    private const DEVICE_ATTEMPTS = 15;

    private const DUMMY_HASH = '$2y$12$SVyf899w4xuj5aj2QD33UOaPKZzrTnJ8gNPs9Dk6UalHGvSkTwXqW';

    public function __construct(private TaskAccess $access, private AuditLogService $audit) {}

    public function registeredDevice(Request $request): ?PdaDevice
    {
        $device = $this->device($request);

        return $device && $this->access->compatibleWarehouse((int) $device->client_id, (int) $device->warehouse_id) ? $device : null;
    }

    /**
     * @return array{user: User, client_id: int, warehouse_id: int, session_hash: string, device: PdaDevice}
     */
    public function context(Request $request, bool $lock = false): array
    {
        abort_if($request->user() !== null, 403, 'Cierra la sesión web del WMS antes de operar en el terminal.');
        $hash = $this->cookieHash($request, self::SESSION_COOKIE);
        abort_if($hash === null, 401, 'Identifícate en el terminal.');

        // Lock the device before reading the session and its associated identity.
        $device = $this->device($request, $lock);
        abort_unless($device, 403, 'El dispositivo ya no está habilitado.');
        $session = PdaSession::query()->where('session_hash', $hash)->where('pda_device_id', $device->id)->first();
        abort_unless($session, 403, 'La sesión no pertenece a este dispositivo.');
        $pin = $session->pda_pin_id === null ? null
            : PdaPin::query()->when($lock, fn (Builder $query) => $query->lockForUpdate())->find($session->pda_pin_id);
        if ($lock) {
            $session = PdaSession::query()->lockForUpdate()->findOrFail($session->id);
        }

        abort_unless($session->revoked_at === null && $session->browser_session_hash === $this->browserHash($request),
            403, 'La sesión del terminal ya no está autorizada.');
        abort_unless($session->expires_at->isFuture(), 401, 'La sesión del terminal ha caducado.');
        if ($session->user_id !== null) {
            $user = User::query()->with('role')->when($lock, fn (Builder $query) => $query->lockForUpdate())->find($session->user_id);
            abort_unless($user?->isWarehouseOperator() && ! $user->must_change_password && $user->two_factor_secret === null
                && $user->operator_session_version === $session->operator_session_version, 403, 'La sesión del terminal ya no está autorizada.');
        } else {
            abort_unless($pin && $pin->revoked_at === null && $pin->generation === $session->pin_generation,
                403, 'La sesión del terminal ya no está autorizada.');
            $user = User::query()->with('role')->find($pin->user_id);
            abort_unless($user && $user->username === null && (int) $pin->client_id === (int) $device->client_id
                && (int) $pin->warehouse_id === (int) $device->warehouse_id, 403, 'El operario no tiene habilitación para este terminal.');
        }
        abort_unless($this->eligible($user, $device), 403, 'El operario no tiene habilitación para este terminal.');

        return ['user' => $user, 'client_id' => (int) $device->client_id, 'warehouse_id' => (int) $device->warehouse_id, 'session_hash' => $hash, 'device' => $device];
    }

    public function login(Request $request, string $identifier, #[\SensitiveParameter] string $credential, bool $byPassword = false): array
    {
        return DB::transaction(function () use ($request, $identifier, $credential, $byPassword): array {
            $device = $this->device($request, lock: true);
            abort_unless($device && $this->access->compatibleWarehouse((int) $device->client_id, (int) $device->warehouse_id),
                403, 'Este dispositivo necesita una habilitación de Administración.');
            $now = now();
            if ($device->attempts_expires_at?->isFuture() && $device->failed_attempts >= self::DEVICE_ATTEMPTS) {
                return ['retry_after' => max(1, (int) ceil($now->diffInSeconds($device->attempts_expires_at)))];
            }

            $identifier = mb_strtolower(trim($identifier));
            $accountKey = hash('sha256', $identifier);
            $attempts = DB::table('pda_pin_attempts');
            $attempts->insertOrIgnore(['account_hash' => $accountKey, 'expires_at' => $now->copy()->addMinutes(self::ATTEMPT_MINUTES)]);
            $account = $attempts->where('account_hash', $accountKey)->lockForUpdate()->first();
            $accountExpires = Carbon::parse($account->expires_at);
            if ($accountExpires->isFuture() && $account->failed_attempts >= self::ACCOUNT_ATTEMPTS) {
                return ['retry_after' => max(1, (int) ceil($now->diffInSeconds($accountExpires)))];
            }

            $user = User::query()->with('role')
                ->when($byPassword, fn (Builder $query) => $query->where('username', $identifier)->lockForUpdate(),
                    fn (Builder $query) => $query->whereRaw('LOWER(email) = ?', [$identifier])->whereNull('username'))->first();
            $pin = ! $byPassword && $user ? PdaPin::query()->where('user_id', $user->id)
                ->where('client_id', $device->client_id)->where('warehouse_id', $device->warehouse_id)
                ->whereNull('revoked_at')->lockForUpdate()->first() : null;
            $matched = $byPassword
                ? (strlen($credential) <= 72 && ($user
                    ? Hash::check($credential, $user->password)
                    : Hash::driver('bcrypt')->check($credential, self::DUMMY_HASH)))
                : Hash::driver('bcrypt')->check($this->pinMaterial($credential), $pin?->pin_hash ?? self::DUMMY_HASH);
            if (! $matched || ! $user || (! $byPassword && ! $pin) || ! $this->eligible($user, $device)) {
                $windowEnd = $now->copy()->addMinutes(self::ATTEMPT_MINUTES);
                $attempts->update([
                    'failed_attempts' => $accountExpires->isFuture() ? $account->failed_attempts + 1 : 1,
                    'expires_at' => $accountExpires->isFuture() ? $accountExpires : $windowEnd,
                ]);
                $deviceWindowOpen = $device->attempts_expires_at?->isFuture();
                $device->update([
                    'failed_attempts' => $deviceWindowOpen ? $device->failed_attempts + 1 : 1,
                    'attempts_expires_at' => $deviceWindowOpen ? $device->attempts_expires_at : $windowEnd,
                ]);

                return ['invalid' => true];
            }

            $attempts->delete();
            if ($byPassword && ($user->must_change_password || $user->two_factor_secret !== null)) {
                return ['web_only' => true];
            }
            $this->revokeBrowserSession($request, $device);
            $secret = bin2hex(random_bytes(32));
            $session = PdaSession::query()->create([
                'pda_device_id' => $device->id, 'pda_pin_id' => $pin?->id, 'pin_generation' => $pin?->generation ?? 0,
                'user_id' => $byPassword ? $user->id : null,
                'operator_session_version' => $byPassword ? $user->operator_session_version : null,
                'session_hash' => hash('sha256', $secret), 'browser_session_hash' => $this->browserHash($request),
                'expires_at' => $now->copy()->addMinutes(self::SESSION_MINUTES),
            ]);
            $this->audit->record('pda_session_opened', 'pda', 'Sesión de terminal iniciada.', auditable: $session, user: $user,
                clientId: (int) $device->client_id, metadata: ['device_id' => $device->id, 'warehouse_id' => $device->warehouse_id]);

            return ['secret' => $secret, 'user' => $user, 'device' => $device, 'expires_at' => $session->expires_at];
        }, 3);
    }

    public function logout(Request $request): void
    {
        if ($device = $this->device($request)) {
            $this->revokeBrowserSession($request, $device);
        }
    }

    public function admin(User $actor): array
    {
        $actor = $this->administrator($actor);
        $scopes = $this->scopes($actor);
        $scopeJoin = fn (JoinClause $join, string $table) => $join
            ->on('allowed.client_id', '=', "$table.client_id")->on('allowed.warehouse_id', '=', "$table.warehouse_id");
        $devices = PdaDevice::query()->joinSub($scopes, 'allowed', fn (JoinClause $join) => $scopeJoin($join, 'pda_devices'))
            ->select('pda_devices.*')->latest('pda_devices.id')->get();
        $credentials = PdaPin::query()->joinSub($scopes, 'allowed', fn (JoinClause $join) => $scopeJoin($join, 'pda_pins'))
            ->get(['pda_pins.user_id', 'pda_pins.client_id', 'pda_pins.warehouse_id', 'pda_pins.revoked_at']);
        $operators = User::query()->where('active', true)
            ->whereNull('username')
            ->whereHas('role', fn (Builder $query) => $query->where('slug', Role::ALMACEN))
            ->whereExists(fn (Query $query) => $query->selectRaw('1')->from('operational_task_scopes as operator_scopes')
                ->joinSub($scopes, 'allowed', fn (JoinClause $join) => $scopeJoin($join, 'operator_scopes'))
                ->whereColumn('operator_scopes.user_id', 'users.id')->where('operator_scopes.enabled', true)
                ->where(fn (Query $query) => $query->whereNull('users.client_id')->orWhereColumn('users.client_id', 'allowed.client_id')))
            ->orderBy('name')->get(['id', 'name', 'email']);

        return ['devices' => $devices, 'scopes' => $scopes->orderBy('client_name')->orderBy('warehouse_name')->get(), 'operators' => $operators, 'credentials' => $credentials];
    }

    public function provision(User $actor, array $data): string
    {
        return DB::transaction(function () use ($actor, $data): string {
            $actor = $this->administrator($actor, (int) $data['client_id'], (int) $data['warehouse_id']);
            $secret = bin2hex(random_bytes(32));
            $device = PdaDevice::query()->create([
                'client_id' => $data['client_id'], 'warehouse_id' => $data['warehouse_id'], 'registered_by' => $actor->id,
                'label' => $data['label'], 'device_hash' => hash('sha256', $secret),
            ]);
            $this->audit->record('pda_device_registered', 'pda', 'Dispositivo PDA registrado.', auditable: $device, user: $actor,
                clientId: (int) $device->client_id, metadata: ['warehouse_id' => $device->warehouse_id]);

            return $secret;
        }, 3);
    }

    public function savePin(User $actor, array $data): void
    {
        DB::transaction(function () use ($actor, $data): void {
            $clientId = (int) $data['client_id'];
            $warehouseId = (int) $data['warehouse_id'];
            $actor = $this->administrator($actor, $clientId, $warehouseId);
            $operator = User::query()->with('role')->lockForUpdate()->find($data['user_id']);
            if (! $operator?->hasRole(Role::ALMACEN) || $operator->username !== null) {
                throw ValidationException::withMessages(['user_id' => 'El operario debe estar habilitado para el cliente y la nave.']);
            }

            $pin = PdaPin::query()->where('user_id', $operator->id)->where('client_id', $clientId)
                ->where('warehouse_id', $warehouseId)->lockForUpdate()->firstOrNew([
                    'user_id' => $operator->id, 'client_id' => $clientId, 'warehouse_id' => $warehouseId,
                ]);
            if (! $this->access->allows($operator, $clientId, $warehouseId, lock: true)) {
                throw ValidationException::withMessages(['user_id' => 'El operario debe estar habilitado para el cliente y la nave.']);
            }
            $pin->fill([
                'pin_hash' => Hash::driver('bcrypt')->make($this->pinMaterial($data['pin'])), 'generation' => ($pin->generation ?? 0) + 1, 'revoked_at' => null,
            ])->save();
            $this->audit->record('pda_pin_changed', 'pda', 'PIN de operario establecido.', auditable: $pin, subject: $operator, user: $actor,
                clientId: $clientId, metadata: ['warehouse_id' => $warehouseId]);
        }, 3);
    }

    public function revokePin(User $actor, int $userId, int $clientId, int $warehouseId): void
    {
        DB::transaction(function () use ($actor, $userId, $clientId, $warehouseId): void {
            $actor = $this->administrator($actor, $clientId, $warehouseId);
            $pin = PdaPin::query()->where(['user_id' => $userId, 'client_id' => $clientId, 'warehouse_id' => $warehouseId])->lockForUpdate()->firstOrFail();
            if ($pin->revoked_at === null) {
                $pin->update(['revoked_at' => now(), 'generation' => $pin->generation + 1]);
                $this->audit->record('pda_pin_revoked', 'pda', 'PIN de operario revocado.', auditable: $pin, user: $actor,
                    clientId: $clientId, metadata: ['warehouse_id' => $warehouseId]);
            }
        }, 3);
    }

    public function revokeDevice(User $actor, int $deviceId): void
    {
        DB::transaction(function () use ($actor, $deviceId): void {
            $actor = $this->administrator($actor);
            $device = PdaDevice::query()->whereExists(fn (Query $query) => $query->selectRaw('1')
                ->fromSub($this->scopes($actor), 'allowed')
                ->whereColumn('allowed.client_id', 'pda_devices.client_id')->whereColumn('allowed.warehouse_id', 'pda_devices.warehouse_id'))
                ->lockForUpdate()->findOrFail($deviceId);
            if ($device->revoked_at === null) {
                $device->update(['revoked_at' => now()]);
                $this->audit->record('pda_device_revoked', 'pda', 'Dispositivo PDA revocado.', auditable: $device, user: $actor,
                    clientId: (int) $device->client_id, metadata: ['warehouse_id' => $device->warehouse_id]);
            }
        }, 3);
    }

    private function administrator(User $user, ?int $clientId = null, ?int $warehouseId = null): User
    {
        $actor = $this->access->actor($user);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION)
            && ($clientId === null || $this->access->allows($actor, $clientId, $warehouseId, lock: true)), 403);

        return $actor;
    }

    private function scopes(User $user): Query
    {
        return DB::table('clients')->crossJoin('warehouses')->where('clients.active', true)->where('warehouses.active', true)
            ->where(fn (Query $query) => $query->whereNull('warehouses.client_id')->orWhereColumn('warehouses.client_id', 'clients.id'))
            ->when($user->client_id !== null, fn (Query $query) => $query->where('clients.id', $user->client_id))
            ->unless($user->isSuperAdmin(), fn (Query $query) => $query->whereExists(fn (Query $scope) => $scope
                ->selectRaw('1')->from('operational_task_scopes')->where('user_id', $user->id)->where('enabled', true)
                ->whereColumn('client_id', 'clients.id')->whereColumn('warehouse_id', 'warehouses.id')))
            ->selectRaw('clients.id as client_id, warehouses.id as warehouse_id, clients.name as client_name, warehouses.name as warehouse_name');
    }

    private function eligible(User $user, PdaDevice $device): bool
    {
        return $user->hasRole(Role::ALMACEN) && $this->access->allows($user, (int) $device->client_id, (int) $device->warehouse_id);
    }

    private function device(Request $request, bool $lock = false): ?PdaDevice
    {
        $hash = $this->cookieHash($request, self::DEVICE_COOKIE);

        return $hash ? PdaDevice::query()->where('device_hash', $hash)->whereNull('revoked_at')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first() : null;
    }

    private function revokeBrowserSession(Request $request, PdaDevice $device): void
    {
        PdaSession::query()->where('pda_device_id', $device->id)
            ->where('browser_session_hash', $this->browserHash($request))->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function cookieHash(Request $request, string $name): ?string
    {
        $value = $request->cookie($name);

        return is_string($value) && strlen($value) === 64 && ctype_xdigit($value) ? hash('sha256', $value) : null;
    }

    private function pinMaterial(string $pin): string
    {
        return hash_hmac('sha256', $pin, app('encrypter')->getKey());
    }

    private function browserHash(Request $request): string
    {
        return hash('sha256', $request->session()->getId());
    }
}
