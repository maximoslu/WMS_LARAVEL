<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Jobs\ProcessBookingStatusChangedJob;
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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileBookingApprovalFixture
{
    private const REJECTION_REASON = 'Solicitud sintetica rechazada tras revision documental';

    private readonly string $auditEvent;

    private readonly string $operation;

    private readonly string $targetState;

    private readonly string $metricPrefix;

    private readonly string $prefix;

    private readonly bool $rejection;

    private readonly bool $cancellation;

    public function __construct(private readonly string $cohort, private readonly string $decision = 'approval')
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de Agenda inválida.');
        }
        $this->rejection = $decision === 'rejection';
        $this->cancellation = $decision === 'cancellation';
        [$suffix, $this->auditEvent, $this->operation, $this->targetState] = match ($decision) {
            'approval' => ['APP', 'booking_approved', 'bookings.approve', Booking::STATUS_APPROVED],
            'rejection' => ['REJ', 'booking_rejected', 'bookings.reject', Booking::STATUS_REJECTED],
            'cancellation' => ['CAN', 'booking_cancelled', 'portal.bookings.cancel', Booking::STATUS_CANCELLED],
            default => throw new RuntimeException('Decisión de prueba de Agenda inválida.'),
        };
        $this->prefix = 'MOB-'.$cohort.'-BOOK-'.$suffix;
        $this->metricPrefix = 'booking'.ucfirst($decision);
    }

    public function queueName(): string
    {
        return 'mobile-booking-'.$this->decision.'-'.strtolower($this->cohort);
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
        return Queue::fakeFor(
            fn (): array => DB::transaction(fn (): array => $agenda->seed() + ['bookingApproval' => $this->seed()], 3),
            [EvaluateStockAlertsJob::class],
        );
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $date = CarbonImmutable::today('Europe/Madrid')->toDateString();
            $admin = $this->supervisor();
            $bookings = [];
            $owners = [];
            foreach (['A' => 'aurora', 'B' => 'brisa'] as $side => $sample) {
                $code = $this->prefix.'-'.$side;
                $login = substr($this->queueName(), strlen('mobile-')).'-'.strtolower($side).'@mobile-lab.test';
                $this->requireChecks([
                    'inicio.cohorte_nueva' => ! Client::query()->where('code', $code)->exists()
                        && ! User::query()->where('email', $login)->exists()
                        && ! Booking::query()->where('booking_code', $code)->exists(),
                ]);
                $prototype = User::query()->where('email', $sample.'@mobile-lab.test')->where('active', true)
                    ->whereNull('portal_permissions')->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
                    ->whereHas('client', fn ($query) => $query->where('code', 'MOB-'.strtoupper($sample))->where('active', true))->sole();
                $client = Client::query()->create(['code' => $code, 'name' => 'Cliente sintético de Agenda '.$side, 'active' => true]);
                $warehouse = $this->cancellation && $side === 'A' ? null : Warehouse::query()->create([
                    'client_id' => $client->id, 'code' => $code, 'name' => 'Nave sintética de Agenda '.$side, 'active' => true,
                ]);
                $owners[$side] = User::query()->create([
                    'name' => 'Titular sintético de Agenda '.$side, 'email' => $login, 'active' => true,
                    'client_id' => $client->id, 'role_id' => $prototype->role_id, 'password' => $prototype->getAuthPassword(),
                ]);
                $bookings[$side] = MobileAgendaBlindFixture::createSyntheticBooking(
                    $owners[$side], $warehouse, $code, $side, $date, Booking::STATUS_REQUESTED,
                );
                if ($this->rejection || $this->cancellation) {
                    $bookings[$side]->update(['notes' => 'Nota sintética del titular '.$side, 'internal_notes' => 'Nota interna sintética '.$side]);
                }
                if ($side === 'A' && $warehouse !== null) {
                    OperationalTaskScope::query()->create([
                        'user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                    ]);
                }
                if ($side === 'A' && $this->cancellation) {
                    foreach (['delegate' => ['reports'], 'peer' => null] as $actor => $permissions) {
                        User::query()->create([
                            'name' => $actor === 'delegate' ? 'Delegada sintética de Agenda' : 'Segundo titular sintético de Agenda',
                            'email' => $this->controlLogin($actor), 'active' => true, 'client_id' => $client->id,
                            'role_id' => $prototype->role_id, 'password' => $prototype->getAuthPassword(),
                            'portal_permissions' => $permissions,
                        ]);
                    }
                }
            }
            $booking = $bookings['A']->refresh();
            $other = $bookings['B']->refresh();
            $baseline = $this->snapshot($booking, $other);
            $this->audit($baseline, false);

            return [
                'bookingId' => (string) $booking->id, 'reference' => $booking->referenceCode(),
                'clientId' => (string) $booking->client_id, 'warehouseId' => $booking->warehouse_id === null ? null : (string) $booking->warehouse_id,
                'otherBookingId' => (string) $other->id, 'otherReference' => $other->referenceCode(),
                'ownerLogin' => $owners['A']->email, 'otherOwnerLogin' => $owners['B']->email,
                'scheduledDate' => $date, 'timeFrom' => substr($booking->scheduled_time_from, 0, 5),
                'timeTo' => substr($booking->scheduled_time_to, 0, 5), 'loadingDock' => $booking->loading_dock,
                'pallets' => $booking->pallets_expected, 'queue' => $this->queueName(), 'baseline' => $baseline,
            ] + match ($this->decision) {
                'rejection' => ['reason' => self::REJECTION_REASON],
                'cancellation' => ['delegateLogin' => $this->controlLogin('delegate'), 'peerOwnerLogin' => $this->controlLogin('peer')],
                default => [],
            };
        }, 3);
    }

    public function deliverDecision(): array
    {
        $booking = $this->booking('A');
        $jobs = DB::table('jobs')->where('queue', $this->queueName())->get();
        $job = $jobs->first();
        $payload = $job === null ? [] : json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
        $version = Booking::STATUS_REQUESTED.'>'.$this->targetState.':'.$booking->updated_at->format('Y-m-d H:i:s.u');
        $expected = (new ProcessBookingStatusChangedJob($booking->id, Booking::STATUS_REQUESTED, $this->targetState, $version))->afterCommit();
        $this->requireChecks([
            'cola.aislada' => $this->usesDedicatedQueue(),
            'cola.decision_confirmada' => $booking->status === $this->targetState,
            'cola.trabajo_unico' => $jobs->count() === 1,
            'cola.trabajo_canonico' => $job !== null && (int) $job->attempts === 0 && $job->reserved_at === null
                && ($payload['data']['commandName'] ?? null) === ProcessBookingStatusChangedJob::class
                && ($payload['data']['command'] ?? null) === serialize($expected),
        ]);
        $status = Artisan::call('queue:work', ['connection' => 'database', '--queue' => $this->queueName(), '--once' => true, '--tries' => 1, '--sleep' => 0]);
        $this->requireChecks(['cola.worker' => $status === 0]);

        return [$this->metricPrefix.'JobsProcessed' => 1];
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $booking = $this->booking('A');
        $other = $this->booking('B');
        $bookings = [$booking->id, $other->id];
        $clients = [$booking->client_id, $other->client_id];
        $ownerIds = $this->actors($booking, $other);
        $admin = $this->supervisor();
        $expectedActor = $this->cancellation ? (int) $booking->requested_by : $admin->id;
        $events = AuditLog::query()->where('event', $this->auditEvent)->where('auditable_type', $booking->getMorphClass())
            ->whereIn('auditable_id', $bookings)->get();
        $receipts = DB::table($this->cancellation ? 'mobile_portal_booking_cancellation_receipts' : 'mobile_operation_receipts')
            ->whereIn('client_id', $clients)->get();
        $deliveries = NotificationDelivery::query()->where('source_type', 'booking')->whereIn('source_id', $bookings)->get();
        $notices = DB::table('notifications')->where(function ($query) use ($ownerIds, $booking, $other): void {
            $query->whereIn('notifiable_id', $ownerIds)->orWhereIn('data->reference', [$booking->referenceCode(), $other->referenceCode()]);
        })->get();
        $actual = $this->snapshot($booking, $other);
        $count = (int) $consumerStarted;
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'control.sigue_solicitada' => $other->status === Booking::STATUS_REQUESTED && $other->approved_at === null && $other->approved_by === null,
            'calendario.sin_sincronizar' => collect([$booking, $other])->every(fn (Booking $item): bool => $item->google_calendar_event_id === null
                && $item->google_calendar_synced_at === null && $item->google_calendar_sync_error === null),
            'decision.un_evento' => $events->count() === $count,
            'decision.un_acuse' => $receipts->count() === $count,
            'aviso.una_entrega' => $deliveries->count() === $count,
            'aviso.una_notificacion' => $notices->count() === $count,
            'cola.sin_trabajos' => ! DB::table('jobs')->where('queue', $this->queueName())->exists(),
            'cola.sin_fallos' => ! DB::table('failed_jobs')->where('queue', $this->queueName())->exists(),
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        if ($consumerStarted) {
            $event = $events->first();
            $receipt = $receipts->first();
            $delivery = $deliveries->first();
            $notice = $notices->first();
            $data = $notice === null ? [] : json_decode($notice->data, true, flags: JSON_THROW_ON_ERROR);
            $checks += [
                'decision.estado' => $booking->status === $this->targetState && match ($this->decision) {
                    'approval' => (int) $booking->approved_by === $admin->id && $booking->approved_at !== null,
                    'rejection' => $booking->approved_by === null && $booking->approved_at === null,
                    'cancellation' => $booking->warehouse_id === null && (int) $booking->cancelled_by === $expectedActor && $booking->cancelled_at !== null,
                },
                'decision.evento' => $event !== null && $event->source === 'mobile' && $event->module === 'bookings'
                    && (int) $event->auditable_id === $booking->id && (int) $event->user_id === $expectedActor
                    && (int) $event->client_id === (int) $booking->client_id && $this->matchesWarehouse($booking, $event->metadata['warehouse_id'] ?? null)
                    && $event->old_values === ['status' => Booking::STATUS_REQUESTED] && $event->new_values === ['status' => $this->targetState],
                'decision.acuse' => $receipt !== null && ($this->cancellation
                    ? (int) $receipt->booking_id === $booking->id
                    : $receipt->operation === $this->operation && (int) $receipt->subject_id === $booking->id)
                    && (int) $receipt->actor_id === $expectedActor && (int) $receipt->client_id === (int) $booking->client_id
                    && $this->matchesWarehouse($booking, $receipt->warehouse_id) && Str::isUuid($receipt->operation_key)
                    && $receipt->operation_key === $event?->correlation_id
                    && ($this->cancellation || $receipt->correlation_id === $event?->correlation_id)
                    && $receipt->completed_at !== null && (string) $receipt->completed_at === (string) $event?->getRawOriginal('occurred_at'),
                'aviso.solo_database' => $delivery !== null && $delivery->type === 'booking.status_changed' && $delivery->channel === 'database'
                    && (int) $delivery->source_id === $booking->id && $delivery->status === NotificationDelivery::STATUS_SENT
                    && $delivery->provider_message_id === null && $delivery->attempts === 1
                    && $delivery->recipient_hash === hash('sha256', 'user:'.$booking->requested_by),
                'aviso.titular' => $notice !== null && $notice->type === CustomerBookingStatusChangedNotification::class
                    && $notice->notifiable_type === (new User)->getMorphClass() && (int) $notice->notifiable_id === (int) $booking->requested_by
                    && ($data['reference'] ?? null) === $booking->referenceCode() && ($data['status_label'] ?? null) === $booking->statusLabel()
                    && ($data['status'] ?? null) === $this->targetState && ($data['previous_status'] ?? null) === Booking::STATUS_REQUESTED,
            ];
            if ($this->rejection) {
                $checks['rechazo.motivo_solo_auditoria'] = ($event?->metadata['reason'] ?? null) === self::REJECTION_REASON
                    && ! str_contains((string) $notice?->data, self::REJECTION_REASON)
                    && $booking->notes === 'Nota sintética del titular A' && $booking->internal_notes === 'Nota interna sintética A';
            }
        } else {
            $checks['inicio.titular_solicitada'] = $booking->status === Booking::STATUS_REQUESTED
                && $booking->approved_at === null && $booking->approved_by === null;
            if ($this->cancellation) {
                $checks['inicio.sin_nave_ni_cancelacion'] = $booking->warehouse_id === null && $booking->cancelled_at === null && $booking->cancelled_by === null;
            }
        }
        $this->requireChecks($checks);

        return [
            $this->metricPrefix.'State' => $booking->status, $this->metricPrefix.'ControlState' => $other->status,
            $this->metricPrefix.'Events' => $events->count(), $this->metricPrefix.'Receipts' => $receipts->count(),
            $this->metricPrefix.'DatabaseNotifications' => $notices->count(), $this->metricPrefix.'ExternalDeliveries' => 0,
            $this->metricPrefix.'CalendarSyncs' => 0, $this->metricPrefix.'NewStockMovements' => 0,
        ];
    }

    private function snapshot(Booking $booking, Booking $other): array
    {
        $clients = [$booking->client_id, $other->client_id];
        $owners = $this->actors($booking, $other);
        $appointment = $booking->getRawOriginal();
        unset($appointment['status'], $appointment['updated_at']);
        if ($this->decision === 'approval') {
            unset($appointment['approved_by'], $appointment['approved_at']);
        }
        if ($this->cancellation) {
            unset($appointment['cancelled_by'], $appointment['cancelled_at']);
        }
        $rows = [
            'titular.cita' => $appointment, 'control.cita' => $other->getRawOriginal(),
            'clientes' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'naves' => DB::table('warehouses')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'titulares' => DB::table('users')->whereIn('id', $owners)->orderBy('id')->get(['id', 'client_id', 'role_id', 'active', 'portal_permissions']),
            'auditoria_previa' => DB::table('audit_logs')->where('auditable_type', $booking->getMorphClass())
                ->whereIn('auditable_id', [$booking->id, $other->id])->where('event', '<>', $this->auditEvent)->orderBy('id')->get(),
        ];
        foreach (['operational_task_scopes', 'inventory_movements', 'stock_pallets', 'stock_reservations', 'goods_dispatches', 'goods_receipts'] as $table) {
            $rows[$table] = DB::table($table)->whereIn('client_id', $clients)->orderBy($table.'.id')->get();
        }

        return array_map(fn (mixed $value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)), $rows);
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $booking = $this->booking('A');
            $other = $this->booking('B');
            $clients = [$booking->client_id, $other->client_id];
            $owners = $this->actors($booking, $other);
            $bookings = Booking::query()->whereIn('id', [$booking->id, $other->id]);
            (clone $bookings)->where('status', '<>', Booking::STATUS_CANCELLED)->update([
                'status' => Booking::STATUS_CANCELLED, 'cancelled_by' => $this->supervisor()->id, 'cancelled_at' => now(),
            ]);
            $scopes = OperationalTaskScope::query()->whereIn('client_id', $clients)->where('enabled', true)->update(['enabled' => false]);
            $accounts = User::query()->whereIn('id', $owners)->whereIn('client_id', $clients)->where('active', true)->update(['active' => false]);
            MobileSession::query()->whereIn('user_id', $owners)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $archived = Client::query()->whereIn('id', $clients)->where('active', true)->update(['active' => false]);

            return [$this->metricPrefix.'BookingsCancelled' => $bookings->where('status', Booking::STATUS_CANCELLED)->count(), $this->metricPrefix.'ScopesRetired' => $scopes,
                $this->metricPrefix.'AccountsRetired' => $accounts, $this->metricPrefix.'ClientsArchived' => $archived];
        }, 3);
    }

    private function booking(string $side): Booking
    {
        $code = $this->prefix.'-'.$side;

        $booking = Booking::query()->where('booking_code', $code)->whereHas('client', fn ($query) => $query->where('code', $code))
            ->whereHas('requestedBy', fn ($query) => $query->whereColumn('users.client_id', 'bookings.client_id'));
        if ($this->cancellation && $side === 'A') {
            return $booking->whereNull('warehouse_id')->sole();
        }

        return $booking->whereHas('warehouse', fn ($query) => $query->where('code', $code)
            ->whereColumn('warehouses.client_id', 'bookings.client_id'))->sole();
    }

    private function matchesWarehouse(Booking $booking, int|string|null $warehouse): bool
    {
        return $booking->warehouse_id === null ? $warehouse === null : (int) $warehouse === (int) $booking->warehouse_id;
    }

    private function actors(Booking $booking, Booking $other): array
    {
        $owners = [$booking->requested_by, $other->requested_by];
        if ($this->cancellation) {
            foreach (['delegate', 'peer'] as $actor) {
                $owners[] = User::query()->where('email', $this->controlLogin($actor))->where('client_id', $booking->client_id)->sole()->id;
            }
        }

        return $owners;
    }

    private function controlLogin(string $actor): string
    {
        return substr($this->queueName(), strlen('mobile-')).'-'.$actor.'@mobile-lab.test';
    }

    private function supervisor(): User
    {
        return User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)
            ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->sole();
    }

    /** @param array<string, bool> $checks */
    private function requireChecks(array $checks): void
    {
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileBookingApprovalAuditException($failed, $this->decision);
        }
    }
}
