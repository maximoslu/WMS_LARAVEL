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
use App\Services\Bookings\BookingStatusChanges;
use App\Services\Bookings\BookingSubmission;
use App\Services\Notifications\NotificationDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

final class MobileBookingOperationFixture
{
    private const AUDIT_EVENT = 'booking_operational_status_changed';

    private const AUTH_EVENTS = ['mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked'];

    private const STATES = [Booking::STATUS_PLANNED, Booking::STATUS_IN_PROGRESS, Booking::STATUS_COMPLETED];

    private const ACTORS = ['operator' => ['almacen', Role::ALMACEN], 'admin' => ['administracion', Role::ADMINISTRACION], 'owner' => ['aurora', Role::CLIENTE]];

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de citas operativas inválida.');
        }
    }

    public function queueName(): string
    {
        return 'mobile-booking-operation-'.strtolower($this->cohort);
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
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            $codes = [$this->code('A'), $this->code('B')];
            if (Client::query()->whereIn('code', $codes)->exists() || Booking::query()->whereIn('booking_code', $codes)->exists()
                || Warehouse::query()->whereIn('code', $codes)->exists() || User::query()->whereIn('email', $this->logins())->exists()) {
                throw new RuntimeException('Usa una cohorte nueva de citas operativas.');
            }
            [$client, $warehouse] = $this->seedPair('A');
            [$otherClient, $otherWarehouse] = $this->seedPair('B');
            foreach (self::ACTORS as $key => [$login, $role]) {
                $template = User::query()->where('email', $login.'@mobile-lab.test')->where('active', true)
                    ->whereHas('role', fn ($query) => $query->where('slug', $role))->sole();
                $actors[$key] = User::query()->forceCreate([
                    'name' => 'Cita de prueba '.$key, 'email' => $this->login($key), 'role_id' => $template->role_id,
                    'active' => true, 'client_id' => $key === 'owner' ? $client->id : null,
                    'portal_notices_enabled' => false, 'password' => $template->getAuthPassword(),
                ]);
            }
            foreach (['operator', 'admin'] as $key) {
                OperationalTaskScope::query()->create([
                    'user_id' => $actors[$key]->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                ]);
            }
            $date = CarbonImmutable::today('Europe/Madrid')->toDateString();
            $bookings = app(BookingSubmission::class);
            $status = app(BookingStatusChanges::class);
            $admin = $actors['admin'];
            foreach (['A' => $warehouse, 'B' => $otherWarehouse] as $suffix => $site) {
                $booking = $bookings->submit($admin, [
                    'client_id' => $site->client_id, 'warehouse_id' => $site->id, 'type' => Booking::TYPE_ENTRY, 'scheduled_date' => $date,
                    'scheduled_time_from' => '09:00', 'scheduled_time_to' => '09:30', 'pallets_expected' => 2,
                    'loading_dock' => 'Muelle sintético '.$suffix, 'notes' => 'Observaciones de cita sintética.',
                    'internal_notes' => 'Notas internas de cita sintética.',
                ]);
                $booking->update(['booking_code' => $this->code($suffix)]);
                if (! $status->apply($admin, $booking, ['status' => Booking::STATUS_PLANNED])) {
                    throw new RuntimeException('WMS no planificó la cita sintética.');
                }
            }
            $primary = $this->booking('A');
            $other = $this->booking('B');
            $baseline = $this->snapshot($primary, $other);
            $this->audit($baseline, false);

            return [
                'bookingId' => (string) $primary->id, 'reference' => $primary->referenceCode(), 'clientId' => (string) $client->id, 'warehouseId' => (string) $warehouse->id,
                'otherBookingId' => (string) $other->id, 'otherReference' => $other->referenceCode(),
                'otherClientId' => (string) $otherClient->id, 'otherWarehouseId' => (string) $otherWarehouse->id,
                'operatorLogin' => $actors['operator']->email, 'adminLogin' => $admin->email, 'ownerLogin' => $actors['owner']->email,
                'scheduledDate' => $date, 'timeFrom' => '09:00', 'timeTo' => '09:30', 'loadingDock' => $primary->loading_dock,
                'pallets' => $primary->pallets_expected, 'queue' => $this->queueName(), 'baseline' => $baseline,
            ];
        }, 3), [ProcessBookingSubmittedNotificationsJob::class, ProcessBookingStatusChangedJob::class]);
    }

    public function deliver(): array
    {
        $booking = $this->booking('A');
        $events = $this->events($booking)->all();
        $jobs = DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get();
        $recipient = User::query()->where('email', $this->login('admin'))->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->sole();
        $operator = User::query()->where('email', $this->login('operator'))->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', Role::ALMACEN))->sole();
        $this->assertChecks([
            'cola.privada' => $this->usesDedicatedQueue(),
            'cola.cita_cerrada' => $booking->status === Booking::STATUS_COMPLETED,
            'cola.destinatario_sintetico' => (int) $booking->requested_by === $recipient->id,
            'cola.dos_eventos' => count($events) === 2, 'cola.dos_trabajos' => $jobs->count() === 2,
        ]);
        foreach ($jobs as $index => $pending) {
            $event = $events[$index];
            $previous = self::STATES[$index];
            $next = self::STATES[$index + 1];
            $version = $this->eventVersion($event, $previous, $next);
            $expected = (new ProcessBookingStatusChangedJob($booking->id, $previous, $next, $version))->afterCommit();
            $payload = json_decode($pending->payload, true, flags: JSON_THROW_ON_ERROR);
            $this->assertChecks([
                'cola.evento_de_almacen' => $event->source === 'mobile' && (int) $event->user_id === $operator->id
                    && (int) $event->client_id === $booking->client_id && (int) ($event->metadata['warehouse_id'] ?? 0) === $booking->warehouse_id
                    && $event->old_values === ['status' => $previous] && $event->new_values === ['status' => $next],
                'cola.trabajo_canonico' => (int) $pending->attempts === 0 && $pending->reserved_at === null
                    && ($payload['data']['commandName'] ?? null) === ProcessBookingStatusChangedJob::class
                    && ($payload['data']['command'] ?? null) === serialize($expected),
            ]);
        }

        foreach ($jobs as $index => $pending) {
            $job = Queue::connection('database')->pop($this->queueName());
            $this->assertChecks(['cola.trabajo_aislado' => $job !== null && (string) $job->getJobId() === (string) $pending->id
                && $job->resolveName() === ProcessBookingStatusChangedJob::class]);
            $job->fire();
            $this->assertChecks(['cola.trabajo_consumido' => $job->isDeleted(),
                'aviso.estado_vigente' => NotificationDelivery::query()->where('source_type', 'booking')->where('source_id', $booking->id)->count() === $index]);
        }

        return ['bookingOperationJobsProcessed' => 2, 'bookingOperationObsoleteJobs' => 1];
    }

    public function audit(array $expected, bool $consumerStarted): array
    {
        $booking = $this->booking('A');
        $outside = $this->booking('B');
        $events = $this->events($booking, $outside);
        $total = $consumerStarted ? 2 : 0;
        $operationReceipts = DB::table('mobile_operation_receipts')->whereIn('client_id', [$booking->client_id, $outside->client_id])->get();
        $deliveries = NotificationDelivery::query()->where('source_type', 'booking')->whereIn('source_id', [$booking->id, $outside->id])->get();
        $notifications = DB::table('notifications')->where(fn ($query) => $query->whereIn('notifiable_id', $this->accountIds())
            ->orWhereIn('data->reference', [$booking->referenceCode(), $outside->referenceCode()]))->get();
        $snapshot = $this->snapshot($booking, $outside);
        $checks = [
            'base.campos' => count($snapshot) === count($expected),
            'cita.estado' => $booking->status === ($consumerStarted ? Booking::STATUS_COMPLETED : Booking::STATUS_PLANNED),
            'cita.controles' => $outside->status === Booking::STATUS_PLANNED,
            'transiciones.cantidad' => $events->count() === $total, 'acuses.cantidad' => $operationReceipts->count() === $total,
            'aviso.final_unico' => $deliveries->count() === (int) $consumerStarted && $notifications->count() === (int) $consumerStarted,
            'cola.vacia' => DB::table('jobs')->where('queue', $this->queueName())->doesntExist()
                && DB::table('failed_jobs')->where('queue', $this->queueName())->doesntExist(),
        ];
        foreach ($snapshot as $label => $hash) {
            $checks[$label] = is_string($expected[$label] ?? null) && hash_equals($expected[$label], $hash);
        }
        foreach (['recepciones', 'expediciones', 'existencias', 'movimientos', 'reservas'] as $label) {
            $checks[$label.'.vacio'] = $snapshot[$label] === hash('sha256', '[]');
        }
        if ($consumerStarted && $events->count() === 2) {
            $actor = User::query()->where('email', $this->login('operator'))->sole();
            $last = $events->last();
            $actualDelivery = $deliveries->first();
            $notice = $notifications->first();
            $data = $notice === null ? [] : json_decode($notice->data, true, flags: JSON_THROW_ON_ERROR);
            $version = $this->eventVersion($last, Booking::STATUS_IN_PROGRESS, Booking::STATUS_COMPLETED);
            $identityService = app(NotificationDeliveryService::class);
            $identity = $identityService->identity('booking.status_changed', 'booking', $booking->id, $version, 'database',
                $identityService->userRecipient($booking->requested_by));

            $checks['transiciones.auditadas'] = $events->every(function (AuditLog $event, int $index) use ($actor, $booking, $operationReceipts): bool {
                $receipt = $operationReceipts->firstWhere('operation_key', $event->correlation_id);

                return (int) $event->auditable_id === $booking->id && (int) $event->user_id === $actor->id && $event->source === 'mobile'
                    && (int) $event->client_id === $booking->client_id && (int) ($event->metadata['warehouse_id'] ?? 0) === $booking->warehouse_id
                    && ($event->metadata['action'] ?? null) === ['start', 'complete'][$index]
                    && $event->old_values === ['status' => self::STATES[$index]] && $event->new_values === ['status' => self::STATES[$index + 1]]
                    && $receipt !== null && $receipt->operation === 'bookings.operate' && (int) $receipt->actor_id === $actor->id
                    && (int) $receipt->client_id === $booking->client_id && (int) $receipt->warehouse_id === $booking->warehouse_id
                    && (int) $receipt->subject_id === $booking->id && $receipt->completed_at !== null && $receipt->correlation_id === $event->correlation_id;
            });
            $checks['aviso.solo_bd_solicitante'] = $actualDelivery !== null && $actualDelivery->channel === 'database'
                && $actualDelivery->status === NotificationDelivery::STATUS_SENT && $actualDelivery->provider_message_id === null
                && $actualDelivery->idempotency_key === $identity['idempotency_key'] && $actualDelivery->recipient_hash === $identity['recipient_hash']
                && $notice !== null && $notice->type === CustomerBookingStatusChangedNotification::class
                && (int) $notice->notifiable_id === (int) $booking->requested_by && ($data['reference'] ?? null) === $booking->referenceCode()
                && ($data['previous_status'] ?? null) === Booking::STATUS_IN_PROGRESS && ($data['status'] ?? null) === Booking::STATUS_COMPLETED;
        }
        $this->assertChecks($checks);

        return [
            'bookingOperationState' => $booking->status, 'bookingOperationEvents' => $events->count(),
            'bookingOperationReceipts' => $operationReceipts->count(), 'bookingOperationDatabaseNotifications' => $notifications->count(),
            'bookingOperationExternalDeliveries' => 0, 'bookingOperationCalendarSyncs' => 0, 'bookingOperationStockMovements' => 0,
        ];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = Client::query()->whereIn('code', [$this->code('A'), $this->code('B')])->pluck('id');
            $accounts = $this->accountIds();
            MobileSession::query()->whereIn('user_id', $accounts)->whereNull('revoked_at')->update(['revoked_at' => now()]);

            return [
                'bookingOperationScopesRetired' => OperationalTaskScope::query()->whereIn('client_id', $clients)->whereIn('user_id', $accounts)
                    ->where('enabled', true)->update(['enabled' => false]),
                'bookingOperationAccountsRetired' => User::query()->whereKey($accounts)->where('active', true)->update(['active' => false]),
                'bookingOperationWarehousesRetired' => Warehouse::query()->whereIn('client_id', $clients)->where('active', true)->update(['active' => false]),
                'bookingOperationClientsArchived' => Client::query()->whereKey($clients)->where('active', true)->update(['active' => false]),
            ];
        }, 3);
    }

    private function seedPair(string $suffix): array
    {
        $code = $this->code($suffix);
        $client = Client::query()->create(['code' => $code, 'name' => 'Cliente sintético de citas '.$suffix, 'active' => true]);
        $warehouse = Warehouse::query()->create(['client_id' => $client->id, 'code' => $code, 'name' => 'Nave sintética de citas '.$suffix, 'active' => true]);

        return [$client, $warehouse];
    }

    private function snapshot(Booking $booking, Booking $outside): array
    {
        $clients = [$booking->client_id, $outside->client_id];
        $state = [
            'cita.misma_ficha' => $booking->getRawOriginal(), 'cita.ajena' => $outside->getRawOriginal(),
            'cuentas' => DB::table('users')->whereIn('id', $this->accountIds())->orderBy('id')
                ->get(['id', 'name', 'email', 'role_id', 'client_id', 'active', 'portal_permissions', 'portal_notices_enabled', 'updated_at']),
            'clientes' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'otra_auditoria' => DB::table('audit_logs')->where(fn ($query) => $query->whereIn('client_id', $clients)->orWhereIn('user_id', $this->accountIds()))
                ->whereNotIn('event', [...self::AUTH_EVENTS, self::AUDIT_EVENT])->orderBy('id')->get(),
        ];
        unset($state['cita.misma_ficha']['status'], $state['cita.misma_ficha']['updated_at']);
        foreach ([
            'naves' => 'warehouses', 'ambitos' => 'operational_task_scopes', 'recepciones' => 'goods_receipts', 'expediciones' => 'goods_dispatches',
            'existencias' => 'stock_pallets', 'movimientos' => 'inventory_movements', 'reservas' => 'stock_reservations',
        ] as $key => $table) {
            $state[$key] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }

        return array_map(static fn ($value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)), $state);
    }

    private function events(Booking ...$bookings): Collection
    {
        return AuditLog::query()->where('event', self::AUDIT_EVENT)->where('auditable_type', (new Booking)->getMorphClass())
            ->whereIn('auditable_id', array_map(static fn (Booking $booking) => $booking->id, $bookings))->orderBy('id')->get();
    }

    private function eventVersion(AuditLog $event, string $previous, string $next): string
    {
        $updated = $event->metadata['booking_updated_at'] ?? null;
        $this->assertChecks(['cola.version_canonica' => is_string($updated) && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\z/', $updated) === 1]);

        return $previous.'>'.$next.':'.$updated;
    }

    private function booking(string $suffix): Booking
    {
        return Booking::query()->where('booking_code', $this->code($suffix))->sole();
    }

    private function accountIds(): array
    {
        return User::query()->whereIn('email', $this->logins())->orderBy('id')->pluck('id')->all();
    }

    private function logins(): array
    {
        return array_map($this->login(...), array_keys(self::ACTORS));
    }

    private function login(string $type): string
    {
        return 'citas-'.strtolower($this->cohort).'-'.$type.'@mobile-lab.test';
    }

    private function code(string $suffix): string
    {
        return 'MOB-'.$this->cohort.'-BOP-'.$suffix;
    }

    private function assertChecks(array $checks): void
    {
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileBookingOperationAuditException($failed);
        }
    }
}
