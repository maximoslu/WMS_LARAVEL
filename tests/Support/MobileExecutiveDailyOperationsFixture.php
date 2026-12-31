<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Client;
use App\Models\DailyOperationDay;
use App\Models\DailyOperationLine;
use App\Models\MobileSession;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DailyOperations\DailyOperationLineAutomationService;
use App\Services\DailyOperations\DailyOperationTotalsService;
use App\Services\Notifications\NotificationDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileExecutiveDailyOperationsFixture
{
    private const ACTORS = [
        'executive' => ['direccion', Role::SUPERADMIN],
        'admin' => ['administracion', Role::ADMINISTRACION],
        'control' => ['almacen', Role::ALMACEN],
    ];

    private const AUTH_EVENTS = ['mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked'];

    private const EMPTY = [
        'stock.partidas', 'stock.movimientos', 'stock.reservas', 'stock.entradas', 'stock.salidas',
        'facturacion.tarifas', 'facturacion.periodos', 'facturacion.cargos', 'facturacion.ajustes', 'facturacion.trabajos',
        'facturacion.documentos', 'avisos', 'entregas', 'cola',
    ];

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de Operaciones diarias inválida.');
        }
    }

    public function queueName(): string
    {
        return 'mobile-executive-daily-operations-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if ($this->clientQuery()->exists() || $this->accountQuery()->exists()) {
                throw new RuntimeException('Las Operaciones diarias requieren una cohorte sintética nueva.');
            }
            $clients = [];
            foreach (['A', 'B', 'C'] as $side) {
                $clients[$side] = Client::query()->create([
                    'name' => $this->prefix().' '.$side, 'code' => $this->prefix().'-'.$side, 'active' => $side !== 'C',
                ]);
            }
            $sites = [];
            foreach (['A1' => 'A', 'A2' => 'A', 'B1' => 'B'] as $site => $side) {
                $sites[$site] = Warehouse::query()->create([
                    'name' => 'Nave sintética '.$site, 'code' => $this->prefix().'-'.$site, 'active' => true, 'client_id' => $clients[$side]->id,
                ]);
            }
            $actors = [];
            foreach (self::ACTORS as $key => [$prototype, $role]) {
                $template = User::query()->where('email', $prototype.'@mobile-lab.test')->where('active', true)
                    ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
                $actors[$key] = User::query()->forceCreate([
                    'name' => 'Cuenta sintética Operaciones diarias '.$key, 'email' => $this->login($key), 'role_id' => $template->role_id,
                    'active' => true, 'portal_notices_enabled' => false, 'password' => $template->getAuthPassword(),
                ]);
                if ($key !== 'executive') {
                    OperationalTaskScope::query()->create([
                        'user_id' => $actors[$key]->id, 'client_id' => $clients['A']->id, 'warehouse_id' => $sites['A1']->id, 'enabled' => true,
                    ]);
                }
            }
            $today = CarbonImmutable::today('Europe/Madrid');
            $date = $today->subDays(2)->toDateString();
            $emptyDate = $today->subDay()->toDateString();
            $admin = $actors['admin'];
            $day = $this->day($clients['A'], $admin, $date, 37, [
                DailyOperationLine::SECTION_DESCARGA => 6, DailyOperationLine::SECTION_ENVIO => 4, DailyOperationLine::SECTION_HORAS_OPERARIO => 2,
            ]);
            $other = $this->day($clients['B'], $admin, $date, 12, [DailyOperationLine::SECTION_CARGA => 3]);
            $this->day($clients['B'], $admin, $emptyDate, 0, []);
            $this->day($clients['C'], $admin, $date, 91, [DailyOperationLine::SECTION_DESCARGA => 8]);
            $baseline = $this->snapshot();
            $this->audit($baseline);

            return [
                'query' => $this->prefix(), 'clientId' => (string) $clients['A']->id, 'clientName' => $clients['A']->name,
                'otherClientId' => (string) $clients['B']->id, 'otherClientName' => $clients['B']->name,
                'inactiveClientId' => (string) $clients['C']->id, 'date' => $date, 'emptyDate' => $emptyDate,
                'executiveLogin' => $actors['executive']->email, 'adminLogin' => $actors['admin']->email, 'controlLogin' => $actors['control']->email,
                'day' => $this->summary($day), 'items' => $this->lines($day),
                'otherDay' => $this->summary($other), 'otherItems' => $this->lines($other),
                'baseline' => $baseline, 'queue' => $this->queueName(),
            ];
        }, 3);
    }

    public function audit(array $expected): array
    {
        $actual = $this->snapshot();
        $checks = ['base.campos' => count($expected) === count($actual)];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach (self::EMPTY as $key) {
            $checks[$key.'.vacio'] = $actual[$key] === hash('sha256', '[]');
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileExecutiveDailyOperationsAuditException($failed);
        }

        return ['dailyOperationsChanges' => 0, 'dailyOperationsMovements' => 0, 'dailyOperationsBillingWrites' => 0,
            'dailyOperationsNotifications' => 0, 'dailyOperationsJobs' => 0];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = $this->clientQuery()->pluck('id');
            $accounts = $this->accountQuery()->pluck('id');
            MobileSession::query()->whereIn('user_id', $accounts)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $retiredAccounts = User::query()->whereKey($accounts)->where('active', true)->update(['active' => false]);
            $retiredScopes = OperationalTaskScope::query()->whereIn('user_id', $accounts)->whereIn('client_id', $clients)
                ->where('enabled', true)->update(['enabled' => false]);
            $retiredWarehouses = Warehouse::query()->whereIn('client_id', $clients)->where('active', true)->update(['active' => false]);
            $retiredClients = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false]);

            return ['retiredAccounts' => $retiredAccounts, 'retiredScopes' => $retiredScopes, 'retiredWarehouses' => $retiredWarehouses,
                'retiredClients' => $retiredClients, 'archivedClients' => Client::query()->whereKey($clients)->where('active', false)->count()];
        }, 3);
    }

    private function day(Client $client, User $actor, string $date, int $opening, array $lines): DailyOperationDay
    {
        $day = DailyOperationDay::query()->create([
            'client_id' => $client->id, 'operation_date' => $date, 'opening_pallets' => $opening,
            'notes' => 'Nota privada de Operaciones diarias '.$this->prefix(), 'created_by' => $actor->id,
        ]);
        $automation = app(DailyOperationLineAutomationService::class);
        foreach ($lines as $section => $quantity) {
            $line = $day->lines()->create([
                'section' => $section, 'counterparty_name' => 'Contraparte sintética no pública', 'pallets' => $quantity,
                'observations' => 'Observaciones privadas y matrícula sintética LAB-9999',
                'sort_order' => (int) $day->lines()->max('sort_order') + 1, 'created_by' => $actor->id,
            ]);
            $automation->syncAssociatedLinesForManualLine($line, $actor->id);
        }

        return app(DailyOperationTotalsService::class)->syncDay($day, $opening, updatedBy: $actor->id);
    }

    private function summary(DailyOperationDay $day): array
    {
        return [
            'openingPallets' => $day->opening_pallets, 'storedPalletsToday' => $day->stored_pallets_today,
            'movedPalletsToday' => $day->moved_pallets_today, 'expectedPalletsTomorrow' => $day->expected_pallets_tomorrow,
            'sectionTotals' => app(DailyOperationTotalsService::class)->sectionBreakdown($day),
        ];
    }

    private function lines(DailyOperationDay $day): array
    {
        return $day->lines->map(fn (DailyOperationLine $line): array => ['section' => $line->section, 'quantity' => $line->pallets])->all();
    }

    private function snapshot(): array
    {
        $clients = $this->clientQuery()->pluck('id');
        $accounts = $this->accountQuery()->pluck('id');
        $days = DB::table('daily_operation_days')->whereIn('client_id', $clients)->orderBy('id')->get();
        $state = [
            'dias' => $days,
            'lineas' => DB::table('daily_operation_lines')->whereIn('day_id', $days->pluck('id'))->orderBy('id')->get(),
            'clientes' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'cuentas' => DB::table('users')->whereIn('id', $accounts)->orderBy('id')
                ->get(['id', 'name', 'email', 'role_id', 'client_id', 'active', 'portal_permissions', 'portal_notices_enabled', 'updated_at']),
            'auditoria' => DB::table('audit_logs')->where(fn ($audit) => $audit->whereIn('client_id', $clients)->orWhereIn('user_id', $accounts))
                ->whereNotIn('event', self::AUTH_EVENTS)->orderBy('id')->get(),
            'avisos' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $accounts)->orderBy('id')->get(),
            'entregas' => DB::table('notification_deliveries')->whereIn('recipient_hash', $accounts
                ->map(fn ($id): string => hash('sha256', app(NotificationDeliveryService::class)->userRecipient($id))))->orderBy('id')->get(),
            'cola' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
        ];
        foreach ([
            'naves' => 'warehouses', 'ambitos' => 'operational_task_scopes',
            'stock.partidas' => 'stock_pallets', 'stock.movimientos' => 'inventory_movements', 'stock.reservas' => 'stock_reservations',
            'stock.entradas' => 'goods_receipts', 'stock.salidas' => 'goods_dispatches',
            'facturacion.tarifas' => 'billing_rates', 'facturacion.periodos' => 'billing_periods', 'facturacion.cargos' => 'billing_operations',
            'facturacion.ajustes' => 'billing_adjustments', 'facturacion.trabajos' => 'billing_service_works', 'facturacion.documentos' => 'billing_external_documents',
        ] as $key => $table) {
            $state[$key] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }

        return array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $state);
    }

    private function clientQuery(): Builder
    {
        return Client::query()->whereIn('code', array_map(fn (string $side): string => $this->prefix().'-'.$side, ['A', 'B', 'C']));
    }

    private function accountQuery(): Builder
    {
        return User::query()->whereIn('email', array_map($this->login(...), array_keys(self::ACTORS)));
    }

    private function prefix(): string
    {
        return 'MOB-'.$this->cohort.'-DO';
    }

    private function login(string $key): string
    {
        return 'operaciones-diarias-'.strtolower($this->cohort).'-'.$key.'@mobile-lab.test';
    }
}
