<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\ProcessBookingStatusChangedJob;
use App\Jobs\ProcessBookingSubmittedNotificationsJob;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\NotificationDelivery;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\CustomerBookingStatusChangedNotification;
use App\Services\Bookings\BookingNotificationService;
use App\Services\Mobile\MobileBookingApproval;
use App\Services\Mobile\MobileBookingPlanning;
use App\Services\Notifications\NotificationDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileBookingLifecycleFixture
{
    public const CARRIER = 'Transporte sintetico del ciclo';

    public const NOTES = 'Solicitud sintetica de Agenda para el ciclo completo';

    public const SLOT = ['timeFrom' => '10:15', 'timeTo' => '11:00', 'loadingDock' => 'Muelle sintetico 2', 'palletsExpected' => 4];

    public const REASON = 'Planificacion sintetica de nave y franja';

    private const EVENTS = ['booking_submitted', 'booking_operational_slot_assigned', 'booking_approved'];

    private const ACCOUNTS = ['owner', 'peer', 'foreign', 'admin'];

    private readonly string $prefix;

    public function __construct(private readonly string $cohort)
    {
        $this->requireChecks(['cohorte.valida' => preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) === 1]);
        $this->prefix = 'MOB-'.$cohort.'-BOOK-CYCLE';
    }

    public function queueName(): string
    {
        return 'mobile-booking-lifecycle-'.strtolower($this->cohort);
    }

    public function usesDedicatedQueue(): bool
    {
        return config('queue.default') === 'database'
            && config('queue.connections.database.connection') === config('database.default')
            && config('queue.connections.database.table') === 'jobs'
            && config('queue.connections.database.queue') === $this->queueName();
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $codes = [$this->code('A'), $this->code('B'), $this->code('X')];
            $this->requireChecks([
                'cohorte.nueva' => ! Client::query()->whereIn('code', $codes)->exists()
                    && ! Warehouse::query()->whereIn('code', $codes)->exists()
                    && ! User::query()->whereIn('email', $this->logins())->exists()
                    && ! Booking::query()->whereIn('booking_code', $codes)->exists(),
                'cola.nueva' => $this->usesDedicatedQueue() && $this->jobs()->doesntExist()
                    && DB::table('failed_jobs')->where('queue', $this->queueName())->doesntExist(),
            ]);
            $portal = User::query()->where('email', 'aurora@mobile-lab.test')->where('active', true)
                ->whereNull('portal_permissions')->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
                ->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA')->where('active', true))->sole();
            $admin = User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)->whereNull('client_id')
                ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->sole();

            $own = Client::query()->create(['code' => $codes[0], 'name' => 'Cliente sintético del ciclo A', 'active' => true]);
            $other = Client::query()->create(['code' => $codes[1], 'name' => 'Cliente sintético del ciclo B', 'active' => true]);
            $warehouse = $this->createWarehouse($own, 'A');
            $outside = $this->createWarehouse($other, 'B');
            $unscoped = $this->createWarehouse($own, 'X');
            $owner = $this->createUser('owner', $portal, $own);
            $this->createUser('peer', $portal, $own);
            $foreign = $this->createUser('foreign', $portal, $other);
            $supervisor = $this->createUser('admin', $admin, null);
            OperationalTaskScope::query()->create([
                'user_id' => $supervisor->id, 'client_id' => $own->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);

            $date = CarbonImmutable::today('Europe/Madrid')->addDay()->toDateString();
            $control = Booking::query()->create([
                'client_id' => $other->id, 'warehouse_id' => $outside->id, 'requested_by' => $foreign->id,
                'booking_code' => $this->code('B'), 'type' => Booking::TYPE_ENTRY, 'status' => Booking::STATUS_REQUESTED,
                'scheduled_date' => $date, 'carrier_name' => 'Transporte sintético de control',
            ]);
            $manifest = [
                'clientId' => (string) $own->id, 'otherClientId' => (string) $other->id,
                'warehouseId' => (string) $warehouse->id, 'warehouseName' => $warehouse->name,
                'unscopedWarehouseId' => (string) $unscoped->id, 'otherWarehouseId' => (string) $outside->id,
                'ownerLogin' => $owner->email, 'peerLogin' => $this->login('peer'), 'foreignLogin' => $foreign->email,
                'adminLogin' => $supervisor->email, 'scheduledDate' => $date, 'carrierName' => self::CARRIER,
                'notes' => self::NOTES, 'reason' => self::REASON, 'otherBookingId' => (string) $control->id,
                'otherReference' => $control->referenceCode(), 'queue' => $this->queueName(),
            ] + self::SLOT;
            $manifest['baseline'] = $this->snapshot($own, $other);
            $this->audit($manifest['baseline'], $date, false);

            return $manifest;
        }, 3);
    }

    public function deliver(array $baseline, string $date): array
    {
        return DB::transaction(function () use ($baseline, $date): array {
            [$own, $other] = $this->clients();
            $this->verifyBaseline($baseline, $own, $other);
            [$booking, $owner] = $this->verifiedBooking($own, $other, $date, lock: true);
            $jobs = $this->jobs()->lockForUpdate()->get();
            $approval = $this->approvalJob($booking);
            $this->verifyQueue($booking, $jobs, $approval);
            $this->requireChecks([
                'avisos.sin_entrega_previa' => $this->deliveries($booking)->doesntExist()
                    && $this->notices($booking)->doesntExist(),
            ]);

            // The submission job has a global recipient selector. Do not reserve or fire it.
            // Invoke only the exact approval job validated above, on the same connection and transaction.
            $approval->handle(app(BookingNotificationService::class));
            $notice = $this->verifiedNotice($booking, $owner, false);
            $this->requireChecks(['cola.retiro_aprobacion_exacta' => $this->jobs()->where('id', $jobs[1]->id)->delete() === 1]);
            $this->verifyQueue($booking, $this->jobs()->get());

            return [
                'bookingId' => (string) $booking->id, 'reference' => $booking->referenceCode(), 'noticeId' => (string) $notice->id,
                'bookingLifecycleApprovalJobsProcessed' => 1, 'bookingLifecycleSubmissionJobsIsolated' => 1,
            ];
        }, 3);
    }

    public function audit(array $baseline, string $date, bool $read): array
    {
        [$own, $other] = $this->clients();
        $this->verifyBaseline($baseline, $own, $other);
        $this->requireChecks(['cola.sin_fallos' => DB::table('failed_jobs')->where('queue', $this->queueName())->doesntExist()]);
        if (! $read) {
            $this->requireChecks([
                'alta.aun_vacia' => Booking::query()->where('client_id', $own->id)->doesntExist(),
                'acuses.aun_vacios' => DB::table('mobile_portal_booking_submission_receipts')->where('client_id', $own->id)->doesntExist()
                    && DB::table('mobile_operation_receipts')->whereIn('client_id', [$own->id, $other->id])->doesntExist(),
                'cola.aun_vacia' => $this->jobs()->doesntExist(),
            ]);

            return ['bookingLifecycleBookings' => 0];
        }
        [$booking, $owner] = $this->verifiedBooking($own, $other, $date);
        $this->verifyQueue($booking, $this->jobs()->get());
        $this->verifiedNotice($booking, $owner, true);

        return [
            'bookingLifecycleBookings' => 1, 'bookingLifecycleEvents' => 3, 'bookingLifecycleReceipts' => 3,
            'bookingLifecycleNotices' => 1, 'bookingLifecycleMarkedRead' => 1, 'bookingLifecycleSubmissionJobsIsolated' => 1,
            'bookingLifecycleOtherDeliveries' => 0, 'bookingLifecycleStockMovements' => 0,
        ];
    }

    private function verifiedBooking(Client $own, Client $other, string $date, bool $lock = false): array
    {
        $owner = $this->user('owner', $own);
        $supervisor = $this->user('admin', null);
        $warehouse = Warehouse::query()->where('code', $this->code('A'))->where('client_id', $own->id)->where('active', true)->sole();
        $booking = Booking::query()->where('client_id', $own->id)->when($lock, fn ($query) => $query->lockForUpdate())->sole();
        $this->requireChecks([
            'cita.flujo' => $booking->status === Booking::STATUS_APPROVED && (int) $booking->requested_by === $owner->id
                && (int) $booking->approved_by === $supervisor->id && $booking->approved_at !== null
                && $booking->type === Booking::TYPE_ENTRY && $booking->scheduled_date->toDateString() === $date
                && $booking->carrier_name === self::CARRIER && $booking->notes === self::NOTES,
            'cita.nave_y_franja' => (int) $booking->warehouse_id === $warehouse->id
                && substr($booking->scheduled_time_from, 0, 5) === self::SLOT['timeFrom']
                && substr($booking->scheduled_time_to, 0, 5) === self::SLOT['timeTo']
                && $booking->loading_dock === self::SLOT['loadingDock'] && (int) $booking->pallets_expected === self::SLOT['palletsExpected'],
            'cita.sin_calendario' => $booking->google_calendar_event_id === null && $booking->google_calendar_synced_at === null
                && $booking->google_calendar_sync_error === null,
        ]);
        $events = AuditLog::query()->whereIn('client_id', [$own->id, $other->id])->where('module', 'bookings')->orderBy('id')->get();
        $this->requireChecks(['eventos.orden' => $events->pluck('event')->all() === self::EVENTS]);
        $submitted = DB::table('mobile_portal_booking_submission_receipts')->whereIn('client_id', [$own->id, $other->id])->sole();
        $allReceipts = DB::table('mobile_operation_receipts')->whereIn('client_id', [$own->id, $other->id])->get();
        $receipts = $allReceipts->keyBy('operation');
        $this->requireChecks([
            'acuses.dos_operativos' => $allReceipts->count() === 2 && $receipts->has([MobileBookingPlanning::OPERATION, MobileBookingApproval::OPERATION]),
            'acuses.alta' => (int) $submitted->booking_id === $booking->id && $submitted->completed_at !== null,
            'eventos.alta_sin_nave' => ($events[0]->new_values['status'] ?? null) === Booking::STATUS_REQUESTED
                && ($events[0]->new_values['booking_code'] ?? null) === $booking->referenceCode()
                && ($events[0]->new_values['scheduled_date'] ?? null) === $date
                && array_key_exists('warehouseId', $events[1]->old_values) && $events[1]->old_values['warehouseId'] === null,
            'eventos.plan_solicitado' => ($events[1]->new_values['state'] ?? null) === Booking::STATUS_REQUESTED
                && ($events[1]->metadata['reason'] ?? null) === self::REASON,
            'eventos.aprobacion' => $events[2]->old_values === ['status' => Booking::STATUS_REQUESTED]
                && $events[2]->new_values === ['status' => Booking::STATUS_APPROVED],
        ]);
        foreach ([$submitted, $receipts[MobileBookingPlanning::OPERATION], $receipts[MobileBookingApproval::OPERATION]] as $index => $receipt) {
            $event = $events[$index];
            $actor = $index === 0 ? $owner : $supervisor;
            $this->requireChecks([
                'evento.actor_y_cita' => $event->source === 'mobile' && (int) $event->user_id === $actor->id
                    && (int) $event->client_id === $own->id && (int) $event->auditable_id === $booking->id
                    && $event->auditable_type === $booking->getMorphClass(),
                'acuse.actor_y_clave' => (int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === $own->id
                    && Str::isUuid($receipt->operation_key) && $receipt->operation_key === $event->correlation_id
                    && $receipt->completed_at !== null,
                'acuse.pareja_y_sujeto' => $index === 0 || ((int) $receipt->warehouse_id === $warehouse->id
                    && (int) $receipt->subject_id === $booking->id && $receipt->correlation_id === $event->correlation_id),
            ]);
        }

        return [$booking, $owner];
    }

    private function approvalJob(Booking $booking): ProcessBookingStatusChangedJob
    {
        return (new ProcessBookingStatusChangedJob(
            $booking->id, Booking::STATUS_REQUESTED, Booking::STATUS_APPROVED, $this->eventVersion($booking),
        ))->afterCommit();
    }

    private function eventVersion(Booking $booking): string
    {
        return Booking::STATUS_REQUESTED.'>'.Booking::STATUS_APPROVED.':'.$booking->updated_at->format('Y-m-d H:i:s.u');
    }

    private function verifyQueue(Booking $booking, Collection $jobs, ?ProcessBookingStatusChangedJob $approval = null): void
    {
        $this->requireChecks(['cola.exclusiva_y_exacta' => $this->usesDedicatedQueue() && $jobs->count() === ($approval ? 2 : 1)
            && DB::table('failed_jobs')->where('queue', $this->queueName())->doesntExist()]);
        $expected = [(new ProcessBookingSubmittedNotificationsJob($booking->id))->afterCommit()];
        if ($approval) {
            $expected[] = $approval;
        }
        foreach ($expected as $index => $job) {
            $pending = $jobs[$index];
            $payload = json_decode($pending->payload, true, flags: JSON_THROW_ON_ERROR);
            $this->requireChecks(['cola.payload_canonico' => (int) $pending->attempts === 0 && $pending->reserved_at === null
                && ($payload['data']['commandName'] ?? null) === $job::class && ($payload['data']['command'] ?? null) === serialize($job)]);
        }
    }

    private function verifiedNotice(Booking $booking, User $owner, bool $read): object
    {
        $delivery = $this->deliveries($booking)->sole();
        $notice = $this->notices($booking)->sole();
        $data = json_decode($notice->data, true, flags: JSON_THROW_ON_ERROR);
        $service = app(NotificationDeliveryService::class);
        $identity = $service->identity('booking.status_changed', 'booking', $booking->id, $this->eventVersion($booking), 'database',
            $service->userRecipient($owner->id));
        $this->requireChecks([
            'aviso.destinatario_unico' => (int) $booking->requested_by === $owner->id && (int) $notice->notifiable_id === $owner->id
                && $notice->notifiable_type === $owner->getMorphClass() && $notice->type === CustomerBookingStatusChangedNotification::class,
            'aviso.entrega_exclusiva_database' => $delivery->status === NotificationDelivery::STATUS_SENT && $delivery->channel === 'database'
                && $delivery->idempotency_key === $identity['idempotency_key'] && $delivery->recipient_hash === $identity['recipient_hash']
                && $delivery->provider_message_id === null,
            'aviso.enlaza_cita' => ($data['reference'] ?? null) === $booking->referenceCode()
                && ($data['previous_status'] ?? null) === Booking::STATUS_REQUESTED
                && ($data['status'] ?? null) === Booking::STATUS_APPROVED,
            'aviso.lectura_esperada' => ($notice->read_at !== null) === $read,
        ]);

        return $notice;
    }

    private function snapshot(Client $own, Client $other): array
    {
        $clients = [$own->id, $other->id];
        $control = Booking::query()->where('client_id', $other->id)->where('booking_code', $this->code('B'))->sole();
        $actorIds = User::query()->whereIn('email', $this->logins())->pluck('id');
        $data = [
            'control' => $control->getRawOriginal(),
            'clientes' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'naves' => DB::table('warehouses')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'ambitos' => DB::table('operational_task_scopes')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'cuentas' => DB::table('users')->whereIn('id', $actorIds)->orderBy('id')->get(['id', 'email', 'active', 'client_id', 'role_id', 'portal_permissions']),
            'avisos_del_control' => $this->notices($control)->orderBy('id')->get(),
            'entregas_del_control' => $this->deliveries($control)->orderBy('id')->get(),
            'otras_colas' => DB::table('jobs')->where('queue', '<>', $this->queueName())->orderBy('id')->get(),
        ];
        foreach (['goods_receipts', 'goods_dispatches', 'inventory_movements', 'stock_pallets', 'stock_reservations'] as $table) {
            $rows = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
            $this->requireChecks([$table.'.sin_stock' => $rows->isEmpty()]);
            $data[$table] = $rows;
        }

        return array_map(fn (mixed $value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)), $data);
    }

    private function verifyBaseline(array $baseline, Client $own, Client $other): void
    {
        $this->requireChecks(['huella.conservada' => $this->snapshot($own, $other) === $baseline]);
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            [$own, $other] = $this->clients();
            $clients = [$own->id, $other->id];
            $actors = User::query()->whereIn('email', $this->logins());
            $ids = (clone $actors)->pluck('id');
            $scopeCount = OperationalTaskScope::query()->whereIn('user_id', $ids)->whereIn('client_id', $clients)->where('enabled', true)
                ->update(['enabled' => false]);
            $sessionCount = MobileSession::query()->whereIn('user_id', $ids)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $accountCount = $actors->where('active', true)->update(['active' => false]);
            $warehouseCount = Warehouse::query()->whereIn('client_id', $clients)->whereIn('code', [$this->code('A'), $this->code('B'), $this->code('X')])
                ->where('active', true)->update(['active' => false]);
            $clientCount = Client::query()->whereIn('id', $clients)->where('active', true)->update(['active' => false]);

            return [
                'bookingLifecycleScopesRetired' => $scopeCount, 'bookingLifecycleAccountsRetired' => $accountCount,
                'bookingLifecycleWarehousesRetired' => $warehouseCount, 'bookingLifecycleClientsArchived' => $clientCount,
                'bookingLifecycleSessionsRevoked' => $sessionCount,
            ];
        }, 3);
    }

    private function jobs(): Builder
    {
        return DB::table('jobs')->where('queue', $this->queueName())->orderBy('id');
    }

    private function notices(Booking $booking): Builder
    {
        return DB::table('notifications')->where('data->reference', $booking->referenceCode());
    }

    private function deliveries(Booking $booking): Builder
    {
        return DB::table('notification_deliveries')->where('source_type', 'booking')->where('source_id', $booking->id);
    }

    private function clients(): array
    {
        return array_map(fn (string $side): Client => Client::query()->where('code', $this->code($side))->where('active', true)->sole(), ['A', 'B']);
    }

    private function createWarehouse(Client $client, string $side): Warehouse
    {
        return Warehouse::query()->create([
            'client_id' => $client->id, 'code' => $this->code($side), 'name' => 'Nave sintética del ciclo '.$side, 'active' => true,
        ]);
    }

    private function createUser(string $kind, User $prototype, ?Client $client): User
    {
        return User::query()->create([
            'name' => 'Cuenta sintética del ciclo '.$kind, 'email' => $this->login($kind), 'active' => true,
            'client_id' => $client?->id, 'role_id' => $prototype->role_id, 'password' => $prototype->getAuthPassword(),
            'portal_permissions' => null, 'portal_notices_enabled' => $kind === 'owner',
        ]);
    }

    private function user(string $kind, ?Client $client): User
    {
        return User::query()->where('email', $this->login($kind))->where('client_id', $client?->id)
            ->where('active', true)->whereNull('portal_permissions')->whereHas('role', fn ($query) => $query
            ->where('slug', $kind === 'admin' ? Role::ADMINISTRACION : Role::CLIENTE))->sole();
    }

    private function code(string $side): string
    {
        return $this->prefix.'-'.$side;
    }

    private function login(string $kind): string
    {
        return strtolower($this->prefix.'-'.$kind).'@mobile-lab.test';
    }

    private function logins(): array
    {
        return array_map(fn (string $kind): string => $this->login($kind), self::ACCOUNTS);
    }

    private function requireChecks(array $checks): void
    {
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new RuntimeException('Controles del ciclo de Agenda: '.implode(', ', $failed));
        }
    }
}
