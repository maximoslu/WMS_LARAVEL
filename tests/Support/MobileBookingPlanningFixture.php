<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\NotificationDelivery;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileBookingSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileBookingPlanningFixture
{
    private const SLOT = ['timeFrom' => '10:15', 'timeTo' => '11:00', 'loadingDock' => 'Muelle sintetico 2', 'palletsExpected' => 4];

    private const REASON = 'Planificacion sintetica de nave y franja';

    private const NOTES = 'Nota original sintetica del titular';

    private const AUDIT_EVENT = 'booking_operational_slot_assigned';

    private readonly string $prefix;

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de planificación de Agenda inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-BOOK-PLAN';
    }

    public function queueName(): string
    {
        return 'mobile-booking-planning-'.strtolower($this->cohort);
    }

    public function usesDedicatedQueue(): bool
    {
        return config('queue.default') === 'database'
            && config('queue.connections.database.connection') === config('database.default')
            && config('queue.connections.database.table') === 'jobs'
            && config('queue.connections.database.queue') === $this->queueName();
    }

    public function seedWithAgenda(MobileAgendaBlindFixture $agenda): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(
            fn (): array => $agenda->seed() + ['bookingPlanning' => $this->seed()], 3,
        ), [EvaluateStockAlertsJob::class]);
    }

    private function seed(): array
    {
        $date = CarbonImmutable::today('Europe/Madrid')->addDay()->toDateString();
        $bookings = [];
        $warehouses = [];
        $logins = [];
        foreach (['A' => 'aurora', 'B' => 'brisa'] as $side => $sample) {
            $code = $this->prefix.'-'.$side;
            $login = strtolower($code).'@mobile-lab.test';
            if (Client::query()->where('code', $code)->exists() || User::query()->where('email', $login)->exists()
                || Booking::query()->where('booking_code', $code)->exists()) {
                throw new RuntimeException('La cohorte de planificación de Agenda debe ser nueva.');
            }
            $prototype = User::query()->where('email', $sample.'@mobile-lab.test')->where('active', true)
                ->whereNull('portal_permissions')->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
                ->whereHas('client', fn ($query) => $query->where('code', 'MOB-'.strtoupper($sample))->where('active', true))->sole();
            $client = Client::query()->create(['code' => $code, 'name' => 'Cliente sintético de planificación '.$side, 'active' => true]);
            $owner = User::query()->create([
                'name' => 'Titular sintético de planificación '.$side, 'email' => $login, 'active' => true,
                'client_id' => $client->id, 'role_id' => $prototype->role_id, 'password' => $prototype->getAuthPassword(),
            ]);
            $warehouses[$side] = Warehouse::query()->create([
                'client_id' => $client->id, 'code' => $code, 'name' => 'Nave sintética de planificación '.$side, 'active' => true,
            ]);
            $logins[$side] = $login;
            $bookings[$side] = Booking::query()->create([
                'client_id' => $client->id, 'warehouse_id' => null, 'requested_by' => $owner->id, 'booking_code' => $code,
                'type' => Booking::TYPE_ENTRY, 'status' => Booking::STATUS_REQUESTED, 'scheduled_date' => $date,
                'notes' => self::NOTES, 'carrier_name' => 'Transporte sintetico de planificacion',
            ]);
        }
        $booking = $bookings['A']->refresh();
        $other = $bookings['B']->refresh();
        $warehouse = $warehouses['A'];
        $unscoped = Warehouse::query()->create([
            'client_id' => $booking->client_id, 'code' => $warehouse->code.'-X',
            'name' => 'Nave sintética activa sin pareja acreditada', 'active' => true,
        ]);
        OperationalTaskScope::query()->create([
            'user_id' => $this->supervisor()->id, 'client_id' => $booking->client_id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $baseline = $this->snapshot($booking, $other);
        $this->audit($baseline, false);

        return [
            'bookingId' => (string) $booking->id, 'reference' => $booking->referenceCode(), 'clientId' => (string) $booking->client_id,
            'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name, 'warehouseCode' => $warehouse->code,
            'unscopedWarehouseId' => (string) $unscoped->id, 'scheduledDate' => $date, 'reason' => self::REASON, 'notes' => self::NOTES,
            'otherBookingId' => (string) $other->id, 'otherReference' => $other->referenceCode(), 'otherClientId' => (string) $other->client_id,
            'ownerLogin' => $logins['A'], 'otherOwnerLogin' => $logins['B'], 'baseline' => $baseline, 'queue' => $this->queueName(),
        ] + self::SLOT;
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $booking = $this->booking('A');
        $other = $this->booking('B');
        $clients = [$booking->client_id, $other->client_id];
        $bookingIds = [$booking->id, $other->id];
        $admin = $this->supervisor();
        $warehouse = Warehouse::query()->where('client_id', $booking->client_id)->where('code', $this->prefix.'-A')->sole();
        $events = AuditLog::query()->where('event', self::AUDIT_EVENT)->where('auditable_type', $booking->getMorphClass())
            ->whereIn('auditable_id', $bookingIds)->get();
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)->get();
        $actual = $this->snapshot($booking, $other);
        $count = (int) $consumerStarted;
        $context = MobileBookingSnapshot::context($booking);
        $unplanned = ['warehouseId' => null, 'timeFrom' => null, 'timeTo' => null, 'loadingDock' => null, 'palletsExpected' => null];
        $planned = ['warehouseId' => (string) $warehouse->id] + self::SLOT;
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'planificacion.un_evento' => $events->count() === $count,
            'planificacion.un_acuse' => $receipts->count() === $count,
            'cola.aislada_sin_emision' => $this->usesDedicatedQueue() && ! DB::table('jobs')->where('queue', $this->queueName())->exists()
                && ! DB::table('failed_jobs')->where('queue', $this->queueName())->exists(),
            'planificacion.estado_solicitado' => $booking->status === Booking::STATUS_REQUESTED && $booking->notes === self::NOTES
                && $booking->approved_by === null && $booking->approved_at === null && $booking->cancelled_by === null && $booking->cancelled_at === null,
            'planificacion.cita' => array_intersect_key($context, $unplanned) === ($consumerStarted ? $planned : $unplanned),
            'ajena.sigue_solicitada' => $other->status === Booking::STATUS_REQUESTED && $other->warehouse_id === null
                && $other->approved_at === null && $other->approved_by === null,
            'ambito.exacto' => OperationalTaskScope::query()->where('user_id', $admin->id)->whereIn('client_id', $clients)
                ->where('enabled', true)->pluck('warehouse_id')->map(fn ($id): int => (int) $id)->all() === [$warehouse->id],
            'avisos.sin_entrega' => ! NotificationDelivery::query()->where('source_type', 'booking')->whereIn('source_id', $bookingIds)->exists()
                && ! DB::table('notifications')->whereIn('data->reference', [$booking->referenceCode(), $other->referenceCode()])->exists(),
            'calendario.sin_sincronizar' => collect([$booking, $other])->every(fn (Booking $item): bool => $item->google_calendar_event_id === null
                && $item->google_calendar_synced_at === null && $item->google_calendar_sync_error === null),
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        if ($consumerStarted) {
            $event = $events->first();
            $receipt = $receipts->first();
            $before = $event?->old_values ?? [];
            $after = $event?->new_values ?? [];
            $plannedContext = $context + ['state' => Booking::STATUS_REQUESTED];
            $same = $plannedContext;
            unset($same['state']);
            $same = array_replace($same, $unplanned);
            $checks += [
                'planificacion.evento_canonico' => $event !== null && $event->source === 'mobile' && $event->module === 'bookings'
                    && (int) $event->auditable_id === $booking->id && (int) $event->user_id === $admin->id && (int) $event->client_id === (int) $booking->client_id
                    && (int) ($event->metadata['warehouse_id'] ?? 0) === $warehouse->id && ($event->metadata['reason'] ?? null) === self::REASON
                    && $this->matches($same, $before) && $this->matches($plannedContext, $after),
                'planificacion.acuse_y_correlacion' => $receipt !== null && $event !== null && $receipt->operation === 'bookings.plan'
                    && (int) $receipt->subject_id === $booking->id && (int) $receipt->actor_id === $admin->id
                    && (int) $receipt->client_id === (int) $booking->client_id && (int) $receipt->warehouse_id === $warehouse->id
                    && $receipt->inventory_movement_id === null && Str::isUuid($receipt->operation_key)
                    && $receipt->operation_key === $event->correlation_id && $receipt->correlation_id === $event->correlation_id
                    && $receipt->completed_at !== null && (string) $receipt->completed_at === (string) $event->getRawOriginal('occurred_at'),
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileBookingPlanningAuditException($failed);
        }

        return [
            'bookingPlanningState' => $booking->status, 'bookingPlanningControlState' => $other->status,
            'bookingPlanningEvents' => $events->count(), 'bookingPlanningReceipts' => $receipts->count(),
            'bookingPlanningDeliveries' => 0, 'bookingPlanningCalendarSyncs' => 0, 'bookingPlanningNewStockMovements' => 0,
        ];
    }

    private function matches(array $expected, array $actual): bool
    {
        ksort($expected);
        ksort($actual);

        return $expected === $actual;
    }

    private function snapshot(Booking $booking, Booking $other): array
    {
        $clients = [$booking->client_id, $other->client_id];
        $ownerIds = [$booking->requested_by, $other->requested_by];
        $appointment = $booking->getRawOriginal();
        unset($appointment['warehouse_id'], $appointment['scheduled_time_from'], $appointment['scheduled_time_to'], $appointment['loading_dock'],
            $appointment['pallets_expected'], $appointment['updated_at']);
        $rows = [
            'titular.cita' => $appointment, 'ajena.cita' => $other->getRawOriginal(),
            'clientes' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'titulares' => DB::table('users')->whereIn('id', $ownerIds)->orderBy('id')->get(['id', 'client_id', 'role_id', 'active', 'portal_permissions']),
            'jobs' => DB::table('jobs')->orderBy('id')->get(),
            'auditoria_previa' => DB::table('audit_logs')->whereIn('client_id', $clients)->whereNotIn('event', [
                self::AUDIT_EVENT, 'mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked',
            ])->orderBy('id')->get(),
        ];
        foreach (['warehouses', 'operational_task_scopes', 'inventory_movements', 'stock_pallets', 'stock_reservations', 'goods_dispatches', 'goods_receipts'] as $table) {
            $rows[$table] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }

        return array_map(fn (mixed $value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)), $rows);
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $booking = $this->booking('A');
            $other = $this->booking('B');
            $clients = [$booking->client_id, $other->client_id];
            $owners = [$booking->requested_by, $other->requested_by];
            $scopes = OperationalTaskScope::query()->whereIn('client_id', $clients)->where('enabled', true)->update(['enabled' => false]);
            $accounts = User::query()->whereIn('id', $owners)->whereIn('client_id', $clients)->where('active', true)->update(['active' => false]);
            $sessions = MobileSession::query()->whereIn('user_id', $owners)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $archived = Client::query()->whereIn('id', $clients)->where('active', true)->update(['active' => false]);

            return ['bookingPlanningScopesRetired' => $scopes, 'bookingPlanningAccountsRetired' => $accounts,
                'bookingPlanningSessionsRevoked' => $sessions, 'bookingPlanningClientsArchived' => $archived];
        }, 3);
    }

    private function booking(string $side): Booking
    {
        $code = $this->prefix.'-'.$side;

        return Booking::query()->where('booking_code', $code)->whereHas('client', fn ($query) => $query->where('code', $code))
            ->whereHas('requestedBy', fn ($query) => $query->whereColumn('users.client_id', 'bookings.client_id'))->sole();
    }

    private function supervisor(): User
    {
        return User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->sole();
    }
}
