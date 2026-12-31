<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Jobs\ProcessBookingSubmittedNotificationsJob;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\NotificationDelivery;
use App\Models\Role;
use App\Models\User;
use App\Notifications\InternalBookingSubmittedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileBookingSubmissionFixture
{
    private const CARRIER = 'Transporte sintetico de Agenda';

    private const NOTES = 'Solicitud sintetica sin franja ni muelle confirmados';

    private const ACCOUNTS = ['owner' => null, 'delegate' => ['reports'], 'peer' => null, 'other' => null];

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de alta en Agenda inválida.');
        }
    }

    public function queueName(): string
    {
        return 'mobile-booking-submission-'.strtolower($this->cohort);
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
            fn (): array => $agenda->seed() + ['bookingSubmission' => $this->seed()], 3,
        ), [EvaluateStockAlertsJob::class]);
    }

    private function seed(): array
    {
        $codes = $this->codes();
        $logins = $this->logins();
        if (Client::query()->whereIn('code', $codes)->exists() || User::query()->whereIn('email', $logins)->exists()) {
            throw new RuntimeException('La cohorte de alta en Agenda debe ser nueva.');
        }
        $prototype = User::query()->where('email', 'aurora@mobile-lab.test')->where('active', true)
            ->whereNull('portal_permissions')->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
            ->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA')->where('active', true))->sole();
        $clients = [];
        foreach ($codes as $side => $code) {
            $clients[$side] = Client::query()->create(['code' => $code, 'name' => 'Cliente sintético de alta en Agenda '.$side, 'active' => true]);
        }
        foreach (self::ACCOUNTS as $actor => $permissions) {
            $client = $clients[$actor === 'other' ? 'B' : 'A'];
            User::query()->create([
                'name' => 'Cuenta sintética de alta en Agenda '.$actor, 'email' => $logins[$actor], 'active' => true,
                'client_id' => $client->id, 'role_id' => $prototype->role_id, 'password' => $prototype->getAuthPassword(),
                'portal_permissions' => $permissions,
            ]);
        }
        $date = CarbonImmutable::today('Europe/Madrid')->addDay()->toDateString();
        $baseline = $this->snapshot($clients['A'], $clients['B']);
        $this->audit($baseline, $date, false);

        return [
            'clientId' => (string) $clients['A']->id, 'ownerLogin' => $logins['owner'], 'otherOwnerLogin' => $logins['other'],
            'delegateLogin' => $logins['delegate'], 'peerOwnerLogin' => $logins['peer'], 'type' => Booking::TYPE_ENTRY, 'scheduledDate' => $date,
            'carrierName' => self::CARRIER, 'notes' => self::NOTES, 'queue' => $this->queueName(), 'baseline' => $baseline,
        ];
    }

    public function audit(array $expected, string $date, bool $consumerStarted): array
    {
        [$own, $other] = $this->clients();
        $clients = [$own->id, $other->id];
        $logins = $this->logins();
        $owner = User::query()->where('email', $logins['owner'])->where('client_id', $own->id)->sole();
        $bookings = Booking::query()->whereIn('client_id', $clients)->get();
        $events = AuditLog::query()->whereIn('client_id', $clients)->where('event', 'booking_submitted')->get();
        $receipts = DB::table('mobile_portal_booking_submission_receipts')->whereIn('client_id', $clients)->get();
        $jobs = DB::table('jobs')->where('queue', $this->queueName())->get();
        $actual = $this->snapshot($own, $other);
        $count = (int) $consumerStarted;
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'alta.unica' => $bookings->count() === $count && ! $bookings->contains('client_id', $other->id),
            'alta.un_evento' => $events->count() === $count,
            'alta.un_acuse' => $receipts->count() === $count,
            'cola.aislada' => $this->usesDedicatedQueue(),
            'cola.trabajo_unico' => $jobs->count() === $count && ! DB::table('failed_jobs')->where('queue', $this->queueName())->exists(),
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        if ($consumerStarted) {
            $booking = $bookings->first();
            $event = $events->first();
            $receipt = $receipts->first();
            $job = $jobs->first();
            $payload = $job === null ? [] : json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
            $jobExpected = $booking === null ? null : (new ProcessBookingSubmittedNotificationsJob($booking->id))->afterCommit();
            $checks += [
                'alta.solicitud_canonica' => $booking !== null && (int) $booking->client_id === $own->id
                    && (int) $booking->requested_by === $owner->id && $booking->status === Booking::STATUS_REQUESTED
                    && $booking->type === Booking::TYPE_ENTRY && $booking->scheduled_date->toDateString() === $date
                    && $booking->carrier_name === self::CARRIER && $booking->notes === self::NOTES,
                'alta.campos_operativos_vacios' => $booking !== null && collect($booking->only([
                    'warehouse_id', 'loading_dock', 'pallets_expected', 'scheduled_time_from', 'scheduled_time_to', 'assigned_to',
                    'approved_by', 'approved_at', 'cancelled_by', 'cancelled_at', 'internal_notes', 'contact_name', 'contact_phone',
                    'vehicle_plate', 'driver_name', 'origin_destination', 'document_reference',
                ]))->every(fn (mixed $value): bool => $value === null),
                'calendario.sin_sincronizar' => $booking !== null && $booking->google_calendar_event_id === null
                    && $booking->google_calendar_synced_at === null && $booking->google_calendar_sync_error === null,
                'alta.evento' => $booking !== null && $event !== null && $event->source === 'mobile' && $event->module === 'bookings'
                    && $event->auditable_type === $booking->getMorphClass() && (int) $event->auditable_id === $booking->id
                    && (int) $event->user_id === $owner->id && (int) $event->client_id === $own->id
                    && ($event->new_values['status'] ?? null) === Booking::STATUS_REQUESTED
                    && ($event->new_values['type'] ?? null) === Booking::TYPE_ENTRY
                    && ($event->new_values['scheduled_date'] ?? null) === $date
                    && ($event->new_values['booking_code'] ?? null) === $booking->referenceCode(),
                'alta.acuse_y_correlacion' => $receipt !== null && $booking !== null && $event !== null
                    && (int) $receipt->booking_id === $booking->id && (int) $receipt->actor_id === $owner->id && (int) $receipt->client_id === $own->id
                    && Str::isUuid($receipt->operation_key) && $receipt->operation_key === $event->correlation_id
                    && $receipt->completed_at !== null && (string) $receipt->completed_at === (string) $event->getRawOriginal('occurred_at'),
                'cola.job_canonico_sin_reservar' => $job !== null && $jobExpected !== null && (int) $job->attempts === 0 && $job->reserved_at === null
                    && ($payload['data']['commandName'] ?? null) === ProcessBookingSubmittedNotificationsJob::class
                    && ($payload['data']['command'] ?? null) === serialize($jobExpected),
                'avisos.sin_entrega' => $booking !== null && ! NotificationDelivery::query()->where('source_type', 'booking')
                    ->where('source_id', $booking->id)->exists() && ! DB::table('notifications')
                    ->where('type', InternalBookingSubmittedNotification::class)->where('data->reference', $booking->referenceCode())->exists(),
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileBookingSubmissionAuditException($failed);
        }

        return [
            'bookingSubmissionState' => $bookings->first()?->status, 'bookingSubmissionEvents' => $events->count(),
            'bookingSubmissionReceipts' => $receipts->count(), 'bookingSubmissionJobsPending' => $jobs->count(),
            'bookingSubmissionDeliveries' => 0, 'bookingSubmissionCalendarSyncs' => 0, 'bookingSubmissionNewStockMovements' => 0,
        ];
    }

    private function snapshot(Client $own, Client $other): array
    {
        $clientIds = [$own->id, $other->id];
        $logs = $this->logins();
        $actors = User::query()->whereIn('email', $logs)->get()->keyBy('email');
        foreach (self::ACCOUNTS as $name => $permissions) {
            $actor = $actors->get($logs[$name]);
            if (! $actor?->active || ! $actor->hasRole(Role::CLIENTE) || $actor->portal_permissions !== $permissions
                || (int) $actor->client_id !== ($name === 'other' ? $other->id : $own->id)) {
                throw new RuntimeException('Cambió la identidad de una cuenta sintética de alta en Agenda.');
            }
        }
        $tables = [
            'clients' => DB::table('clients')->whereIn('id', $clientIds)->orderBy('id')->get(),
            'jobs' => DB::table('jobs')->where('queue', '<>', $this->queueName())->orderBy('id')->get(),
            'notifications' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $actors->modelKeys())->orderBy('id')->get(),
            'delivery' => DB::table('notification_deliveries')->whereIn('recipient_hash', array_map(
                fn (int $id): string => hash('sha256', 'user:'.$id), $actors->modelKeys(),
            ))->orderBy('id')->get(),
            'auditoria_previa' => DB::table('audit_logs')->whereIn('client_id', $clientIds)->whereNotIn('event', [
                'booking_submitted', 'mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked',
            ])->orderBy('id')->get(),
        ];
        foreach (['warehouses', 'operational_task_scopes', 'inventory_movements', 'stock_pallets', 'stock_reservations', 'goods_dispatches', 'goods_receipts'] as $table) {
            $tables[$table] = DB::table($table)->whereIn('client_id', $clientIds)->orderBy('id')->get();
        }

        return array_map(fn (mixed $rows): string => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)), $tables);
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            [$own, $other] = $this->clients();
            $clients = [$own->id, $other->id];
            $users = User::query()->whereIn('email', $this->logins())->whereIn('client_id', $clients);
            $ids = (clone $users)->pluck('id');
            $sessions = MobileSession::query()->whereIn('user_id', $ids)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $accounts = $users->where('active', true)->update(['active' => false]);
            $archived = Client::query()->whereIn('id', $clients)->where('active', true)->update(['active' => false]);

            return ['bookingSubmissionAccountsRetired' => $accounts, 'bookingSubmissionClientsArchived' => $archived,
                'bookingSubmissionSessionsRevoked' => $sessions];
        }, 3);
    }

    private function clients(): array
    {
        $codes = $this->codes();

        return [Client::query()->where('code', $codes['A'])->sole(), Client::query()->where('code', $codes['B'])->sole()];
    }

    private function codes(): array
    {
        $prefix = 'MOB-'.$this->cohort.'-BOOK-SUB';

        return ['A' => $prefix.'-A', 'B' => $prefix.'-B'];
    }

    private function logins(): array
    {
        $prefix = 'booking-submit-'.strtolower($this->cohort).'-';
        $names = array_keys(self::ACCOUNTS);

        return array_combine($names, array_map(fn (string $name): string => $prefix.$name.'@mobile-lab.test', $names));
    }
}
