<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Client;
use App\Models\MobileSession;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Locations\Eligibility\PalletCapacity;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileExecutiveClientDirectoryFixture
{
    private const CLIENTS = ['A' => 'Central', 'B' => 'Levante', 'C' => 'Norte', 'D' => 'Histórico'];

    private const CAPACITY_LIMITS = ['A' => 24, 'B' => 16, 'C' => 12];

    private const ACTORS = [
        'admin' => ['administracion', Role::ADMINISTRACION],
        'executive' => ['direccion', Role::SUPERADMIN],
        'operator' => ['almacen', Role::ALMACEN],
        'portal' => ['aurora', Role::CLIENTE],
    ];

    private const AUTH_EVENTS = ['mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked'];

    public function __construct(private readonly string $cohort, private readonly bool $withCapacity = false)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de directorio inválida.');
        }
    }

    public function queueName(): string
    {
        return 'mobile-executive-clients-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (Client::query()->whereIn('code', $this->codes())->exists() || User::query()->whereIn('email', $this->logins())->exists()) {
                throw new RuntimeException('Se requiere una cohorte nueva de directorio.');
            }
            $clients = [];
            foreach (self::CLIENTS as $suffix => $label) {
                $clients[$suffix] = Client::query()->create([
                    'name' => $this->prefix().' '.$suffix.' '.$label, 'code' => $this->prefix().'-'.$suffix,
                    'active' => $suffix !== 'D',
                    'delivery_address' => $suffix === 'A' ? 'Dirección interna sintética del cliente A' : null,
                    'delivery_postal_code' => $suffix === 'A' ? '28001' : null,
                    'delivery_city' => $suffix === 'A' ? 'Madrid' : null,
                    'delivery_country' => $suffix === 'A' ? 'España' : null,
                ]);
            }
            $clients['A']->deliveryRecipients()->create([
                'name' => 'Destinatario interno sintético', 'address' => 'Domicilio interno de prueba',
            ]);

            $actors = [];
            foreach (self::ACTORS as $key => [$prototypeLogin, $role]) {
                $template = User::query()->where('email', $prototypeLogin.'@mobile-lab.test')->where('active', true)
                    ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
                $actors[$key] = User::query()->forceCreate([
                    'name' => 'Directorio de prueba '.$key, 'email' => $this->login($key), 'role_id' => $template->role_id,
                    'client_id' => $key === 'portal' ? $clients['A']->id : null,
                    'active' => true, 'portal_notices_enabled' => false, 'password' => $template->getAuthPassword(),
                ]);
            }
            $capacityFixture = $this->withCapacity ? new MobileLocationCapacityLabFixture($this->cohort) : null;
            $capacitySites = [];
            $sites = $this->withCapacity ? array_keys(self::CLIENTS) : ['A', 'B', 'D'];
            foreach ($sites as $position => $suffix) {
                $client = $clients[$suffix];
                $warehouse = Warehouse::query()->create([
                    'name' => 'Nave sintética '.$suffix, 'code' => $this->cohort.'-'.$suffix,
                    'active' => true, 'client_id' => $client->id,
                ]);
                $scope = ['client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true];
                if ($suffix !== 'C') {
                    OperationalTaskScope::query()->create($scope + ['user_id' => $actors['admin']->id]);
                }
                if ($suffix === 'A') {
                    OperationalTaskScope::query()->create($scope + ['user_id' => $actors['operator']->id]);
                }
                if ($capacityFixture !== null && isset(self::CAPACITY_LIMITS[$suffix])) {
                    $capacitySites[$suffix] = $this->capacitySite($capacityFixture, $warehouse,
                        $suffix === 'C' ? $actors['executive'] : $actors['admin'], $position + 1, self::CAPACITY_LIMITS[$suffix]);
                }
            }

            return [
                'query' => $this->prefix(), 'queue' => $this->queueName(),
                'clientA' => $this->client($clients['A']), 'clientB' => $this->client($clients['B']),
                'otherClient' => $this->client($clients['C']), 'inactiveClient' => $this->client($clients['D']),
                'adminLogin' => $actors['admin']->email, 'executiveLogin' => $actors['executive']->email,
                'operatorLogin' => $actors['operator']->email, 'portalLogin' => $actors['portal']->email,
                'baseline' => $this->snapshot(),
            ] + ($this->withCapacity ? ['capacitySites' => $capacitySites] : []);
        }, 3);
    }

    public function audit(array $expected): array
    {
        $current = $this->snapshot();
        $checks = ['base.campos' => count($expected) === count($current)];
        foreach ($current as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        $empty = ['recepciones', 'expediciones', 'stock', 'movimientos', 'reservas', 'avisos', 'cola'];
        if ($this->withCapacity) {
            array_push($empty, 'unidades_logisticas', 'compromisos_de_ubicacion');
        }
        foreach ($empty as $key) {
            $checks['vacio.'.$key] = $current[$key] === hash('sha256', '[]');
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileExecutiveClientDirectoryAuditException($failed);
        }

        return [
            'directoryClients' => count($this->clientIds()), 'directoryAccounts' => count($this->accountIds()),
            'directoryChanges' => 0, 'directoryMovements' => 0, 'directoryNotices' => 0, 'directoryJobs' => 0,
        ] + ($this->withCapacity ? ['capacitySites' => count(self::CAPACITY_LIMITS), 'capacityChanges' => 0] : []);
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = $this->clientIds();
            $accounts = $this->accountIds();
            MobileSession::query()->whereIn('user_id', $accounts)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $retiredAccounts = User::query()->whereKey($accounts)->where('active', true)->update(['active' => false]);
            $retiredScopes = OperationalTaskScope::query()->whereIn('client_id', $clients)->whereIn('user_id', $accounts)
                ->where('enabled', true)->update(['enabled' => false]);
            $retiredWarehouses = Warehouse::query()->whereIn('client_id', $clients)->where('active', true)->update(['active' => false]);
            $retiredClients = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false]);

            return [
                'retiredAccounts' => $retiredAccounts, 'retiredScopes' => $retiredScopes,
                'retiredWarehouses' => $retiredWarehouses, 'retiredClients' => $retiredClients,
                'archivedClients' => Client::query()->whereKey($clients)->where('active', false)->count(),
            ];
        }, 3);
    }

    private function snapshot(): array
    {
        $clients = $this->clientIds();
        $accounts = $this->accountIds();
        $data = [
            'clientes' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'cuentas' => DB::table('users')->whereIn('id', $accounts)->orderBy('id')
                ->get(['id', 'name', 'email', 'role_id', 'client_id', 'active', 'portal_permissions', 'portal_notices_enabled', 'updated_at']),
            'auditoria' => DB::table('audit_logs')->where(fn ($audit) => $audit->whereIn('client_id', $clients)->orWhereIn('user_id', $accounts))
                ->whereNotIn('event', self::AUTH_EVENTS)->orderBy('id')->get(),
            'avisos' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $accounts)->orderBy('id')->get(),
            'cola' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
        ];
        foreach ([
            'naves' => 'warehouses', 'ambitos' => 'operational_task_scopes', 'contactos' => 'client_delivery_recipients',
            'recepciones' => 'goods_receipts', 'expediciones' => 'goods_dispatches',
            'stock' => 'stock_pallets', 'movimientos' => 'inventory_movements', 'reservas' => 'stock_reservations',
        ] as $key => $table) {
            $data[$key] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }
        if ($this->withCapacity) {
            $warehouses = $data['naves']->pluck('id');
            $data['ubicaciones'] = DB::table('locations')->whereIn('warehouse_id', $warehouses)->orderBy('id')->get();
            $locations = $data['ubicaciones']->pluck('id');
            $data['medidas'] = DB::table('location_capacity_settings')->whereIn('location_id', $locations)->orderBy('location_id')->get();
            $data['unidades_logisticas'] = DB::table('logistic_units')->whereIn('client_id', $clients)->orderBy('id')->get();
            $data['compromisos_de_ubicacion'] = DB::table('stock_putaways')->whereIn('origin_location_id', $locations)
                ->orWhereIn('held_location_id', $locations)->orWhereIn('preferred_location_id', $locations)
                ->orWhereIn('replenishment_destination_id', $locations)->orderBy('operational_task_id')->get();
        }

        return array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $data);
    }

    private function capacitySite(MobileLocationCapacityLabFixture $fixture, Warehouse $warehouse, User $actor, int $position, int $limit): array
    {
        $location = $fixture->seedAccreditedLane($warehouse, $actor, $position, $limit);
        $metrics = app(PalletCapacity::class)->read([$location->id])->get($location->id);
        if (($metrics['max'] ?? null) !== $limit || ($metrics['occupied'] ?? null) !== 0 || ($metrics['available'] ?? null) !== $limit
            || ($metrics['committed'] ?? null) !== 0) {
            throw new RuntimeException('Cada nave del ensayo requiere una ubicación vacía con su capacidad acreditada.');
        }

        return [
            'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name,
            'locationCode' => $location->code, 'maxPallets' => $limit,
        ];
    }

    private function client(Client $client): array
    {
        return [
            'clientId' => (string) $client->id, 'name' => $client->name, 'code' => $client->code,
            'city' => $client->delivery_city, 'country' => $client->delivery_country,
        ];
    }

    private function prefix(): string
    {
        return 'MOB-'.$this->cohort.'-DIR';
    }

    private function codes(): array
    {
        return array_map(fn (string $suffix): string => $this->prefix().'-'.$suffix, array_keys(self::CLIENTS));
    }

    private function clientIds(): array
    {
        return Client::query()->whereIn('code', $this->codes())->orderBy('id')->pluck('id')->all();
    }

    private function login(string $key): string
    {
        return 'directorio-'.strtolower($this->cohort).'-'.$key.'@mobile-lab.test';
    }

    private function logins(): array
    {
        return array_map($this->login(...), array_keys(self::ACTORS));
    }

    private function accountIds(): array
    {
        return User::query()->whereIn('email', $this->logins())->orderBy('id')->pluck('id')->all();
    }
}
