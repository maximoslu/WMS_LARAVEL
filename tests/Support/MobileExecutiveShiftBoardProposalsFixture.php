<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Client;
use App\Models\DispatchManifest;
use App\Models\DispatchTransportService;
use App\Models\GoodsDispatch;
use App\Models\MobileSession;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Notifications\NotificationDeliveryService;
use App\Services\ShiftBoard\ShiftBoardProposals;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileExecutiveShiftBoardProposalsFixture
{
    private const ACTORS = [
        'admin' => ['administracion', Role::ADMINISTRACION],
        'executive' => ['direccion', Role::SUPERADMIN],
        'control' => ['almacen', Role::ALMACEN],
    ];

    private const AUTH_EVENTS = ['mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked'];

    private readonly MobileReceiptTaskCreationFixture $receipts;

    public function __construct(private readonly string $cohort)
    {
        $this->receipts = new MobileReceiptTaskCreationFixture($cohort);
    }

    public function queueName(): string
    {
        return 'mobile-executive-shift-proposals-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $source = $this->receipts->seed();
            $scope = ['client_id' => (int) $source['clientId'], 'warehouse_id' => (int) $source['warehouseId']];
            $actors = [];
            foreach (self::ACTORS as $key => [$prototype, $role]) {
                $template = User::query()->where('email', $prototype.'@mobile-lab.test')->where('active', true)
                    ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
                $actor = User::query()->forceCreate([
                    'name' => 'Propuestas de turno '.$key.' de prueba', 'email' => $this->login($key), 'role_id' => $template->role_id,
                    'active' => true, 'portal_notices_enabled' => false, 'password' => $template->getAuthPassword(),
                ]);
                OperationalTaskScope::query()->create($scope + ['user_id' => $actor->id, 'enabled' => true]);
                $actors[$key] = $actor;
            }
            $manifest = $this->manifest($scope, $actors['admin']);
            $items = app(ShiftBoardProposals::class)->readPair($actors['admin'], $scope['client_id'], $scope['warehouse_id'], null, 1, 50)['items'];
            $expected = [$source['reference'] => 'recepcion', $source['controlReference'] => 'recepcion', $manifest->vehicle_plate => 'carga'];
            $observed = array_column($items, 'type', 'reference');
            ksort($expected);
            ksort($observed);
            if ($observed !== $expected || count($items) !== 3) {
                throw new RuntimeException('Las fuentes WMS de la cohorte no producen las tres propuestas previstas.');
            }
            $baseline = $this->snapshot();
            $this->audit($baseline);

            return [
                'clientId' => $source['clientId'], 'warehouseId' => $source['warehouseId'],
                'otherClientId' => $source['otherClientId'], 'otherWarehouseId' => $source['otherWarehouseId'],
                'otherReference' => $source['otherReference'], 'excludedReference' => $source['noNoticeReference'],
                'adminLogin' => $actors['admin']->email, 'executiveLogin' => $actors['executive']->email, 'controlLogin' => $actors['control']->email,
                'proposals' => $items, 'baseline' => $baseline, 'queue' => $this->queueName(),
            ];
        }, 3);
    }

    public function audit(array $expected): array
    {
        $this->receipts->audit($this->receipts->originSnapshot(), false);
        $actual = $this->snapshot();
        $checks = ['base.campos' => count($expected) === count($actual)];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach (['avisos', 'entregas', 'cola'] as $key) {
            $checks[$key.'.vacio'] = $actual[$key] === hash('sha256', '[]');
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileExecutiveShiftBoardProposalsAuditException($failed);
        }

        return ['shiftBoardProposalsRead' => 3, 'shiftBoardProposalsChanges' => 0, 'shiftBoardProposalsMovements' => 0,
            'shiftBoardProposalsNotifications' => 0, 'shiftBoardProposalsJobs' => 0];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $accounts = $this->accounts();
            MobileSession::query()->whereIn('user_id', $accounts)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $retired = User::query()->whereKey($accounts)->where('active', true)->update(['active' => false]);
            $warehouses = Warehouse::query()->whereIn('client_id', $this->clients())->where('active', true)->update(['active' => false]);

            return ['retiredAccounts' => $retired, 'retiredWarehouses' => $warehouses] + $this->receipts->close();
        }, 3);
    }

    private function manifest(array $scope, User $actor): DispatchManifest
    {
        $service = DispatchTransportService::query()->create($scope + [
            'mode' => 'subcontracted', 'carrier_name' => 'Transportista sintético de propuestas', 'carrier_tax_id' => 'MOB-LAB',
            'service' => 'Servicio sintético', 'zone' => 'Muelle privado de prueba', 'timezone' => 'Europe/Madrid',
            'cutoff_time' => '16:00', 'working_days' => [1, 2, 3, 4, 5], 'holidays' => [],
        ]);
        $departure = today()->addWeekday()->toDateString();
        $manifest = DispatchManifest::query()->create($scope + [
            'transport_service_id' => $service->id, 'departure_date' => $departure, 'cutoff_at' => $service->cutoffFor($departure),
            'vehicle_type' => 'rigid', 'vehicle_plate' => 'LAB-'.substr($this->cohort, 2).'-P', 'created_by' => $actor->id,
        ]);
        $dispatch = GoodsDispatch::query()->create([
            'client_id' => $scope['client_id'],
            'dispatch_number' => 'MOB-'.$this->cohort.'-TP', 'type' => GoodsDispatch::TYPE_MANUAL, 'status' => GoodsDispatch::STATUS_PREPARING,
            'notes' => 'Nota privada de la expedición sintética', 'created_by' => $actor->id,
        ]);
        $manifest->shipments()->create(['goods_dispatch_id' => $dispatch->id, 'assigned_by' => $actor->id, 'previous_transport' => []]);

        return $manifest;
    }

    private function snapshot(): array
    {
        $clients = $this->clients();
        $accounts = $this->accounts();
        $dispatches = DB::table('goods_dispatches')->whereIn('client_id', $clients)->orderBy('id')->get();
        $manifests = DB::table('dispatch_manifests')->whereIn('client_id', $clients)->orderBy('id')->get();
        $shipments = DB::table('dispatch_manifest_shipments')->whereIn('dispatch_manifest_id', $manifests->pluck('id'))->orderBy('id')->get();
        $state = [
            'cuentas' => DB::table('users')->whereIn('id', $accounts)->orderBy('id')
                ->get(['id', 'name', 'email', 'role_id', 'client_id', 'active', 'portal_permissions', 'portal_notices_enabled', 'updated_at']),
            'manifiestos' => $manifests,
            'carga.salidas' => $dispatches,
            'carga.lineas' => DB::table('goods_dispatch_lines')->whereIn('goods_dispatch_id', $dispatches->pluck('id'))->orderBy('id')->get(),
            'carga.vinculos' => $shipments,
            'carga.unidades' => DB::table('dispatch_manifest_units')->whereIn('dispatch_manifest_shipment_id', $shipments->pluck('id'))->orderBy('id')->get(),
            'carga.servicios' => DB::table('dispatch_transport_services')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'auditoria' => DB::table('audit_logs')->where(fn ($audit) => $audit->whereIn('client_id', $clients)->orWhereIn('user_id', $accounts))
                ->whereNotIn('event', self::AUTH_EVENTS)->orderBy('id')->get(),
            'avisos' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $accounts)->orderBy('id')->get(),
            'entregas' => DB::table('notification_deliveries')->where(fn ($delivery) => $delivery
                ->whereIn('recipient_hash', array_map(fn (int $id): string => hash('sha256', app(NotificationDeliveryService::class)->userRecipient($id)), $accounts))
                ->orWhere(fn ($receipt) => $receipt->where('source_type', 'goods_receipt')->whereIn('source_id',
                    DB::table('goods_receipts')->select('id')->whereIn('client_id', $clients))))->orderBy('id')->get(),
            'cola' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
        ];

        return $this->receipts->originSnapshot() + array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $state);
    }

    private function clients(): array
    {
        $prefix = 'MOB-'.$this->cohort.'-DOC-';

        return Client::query()->whereIn('code', [$prefix.'A', $prefix.'B'])->orderBy('id')->pluck('id')->all();
    }

    private function accounts(): array
    {
        return User::query()->whereIn('email', array_map($this->login(...), array_keys(self::ACTORS)))->orderBy('id')->pluck('id')->all();
    }

    private function login(string $key): string
    {
        return 'propuestas-turno-'.strtolower($this->cohort).'-'.$key.'@mobile-lab.test';
    }
}
