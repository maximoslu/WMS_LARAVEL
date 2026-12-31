<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\ProcessBookingStatusChangedJob;
use App\Models\Booking;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\NotificationDelivery;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\CustomerBookingStatusChangedNotification;
use App\Services\Bookings\BookingNotificationService;
use App\Services\Bookings\BookingStatusChanges;
use App\Services\Notifications\NotificationDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

final class MobilePortalBookingNoticesFixture
{
    private const ACCOUNTS = ['owner', 'other', 'peer', 'delegate'];

    private const AUTH_EVENTS = ['mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked'];

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de avisos de Agenda inválida.');
        }
    }

    public function queueName(): string
    {
        return 'mobile-portal-booking-notices-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            $codes = [$this->code('A'), $this->code('B')];
            if (Client::query()->whereIn('code', $codes)->exists() || Booking::query()->whereIn('booking_code', $codes)->exists()
                || User::query()->whereIn('email', $this->logins())->exists()) {
                throw new RuntimeException('Se requiere una cohorte nueva de avisos de Agenda.');
            }

            $admin = User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)
                ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->sole();
            $date = CarbonImmutable::today('Europe/Madrid')->toDateString();
            $bookings = [];
            $owners = [];
            $notices = [];
            foreach (['A' => 'aurora', 'B' => 'brisa'] as $side => $sample) {
                $template = User::query()->where('email', $sample.'@mobile-lab.test')->where('active', true)->whereNull('portal_permissions')
                    ->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
                    ->whereHas('client', fn ($query) => $query->where('active', true))->sole();
                $client = Client::query()->create(['code' => $this->code($side), 'name' => 'Agenda sintética '.$side, 'active' => true]);
                $warehouse = Warehouse::query()->create([
                    'client_id' => $client->id, 'code' => $this->code($side), 'name' => 'Nave de prueba '.$side, 'active' => true,
                ]);
                $owner = $this->newAccount($template, $client, $side === 'A' ? 'owner' : 'other');
                $owners[$side] = $owner;
                $booking = MobileAgendaBlindFixture::createSyntheticBooking($owner, $warehouse, $this->code($side), $side, $date, Booking::STATUS_REQUESTED);
                $booking->update([
                    'notes' => 'Observaciones privadas de la cita sintética '.$side,
                    'internal_notes' => 'Nota interna de prueba '.$side,
                    'contact_name' => 'Contacto sintético '.$side,
                ]);
                app(BookingStatusChanges::class)->apply($admin, $booking, ['status' => Booking::STATUS_APPROVED]);
                $bookings[$side] = $booking->refresh();
                app(BookingNotificationService::class)->deliverStatusChangedNotifications($bookings[$side], Booking::STATUS_REQUESTED);
                $notices[$side] = $owner->notifications()->where('type', CustomerBookingStatusChangedNotification::class)->sole();

                if ($side === 'A') {
                    $this->newAccount($template, $client, 'peer');
                    $this->newAccount($template, $client, 'delegate', ['reports']);
                }
            }

            [$booking, $other] = [$bookings['A'], $bookings['B']];
            $baseline = $this->snapshot($booking, $other, $notices['A']->id);
            $this->audit($baseline, false);

            return [
                'noticeId' => (string) $notices['A']->id, 'bookingId' => (string) $booking->id,
                'reference' => $booking->referenceCode(), 'status' => $booking->status, 'statusLabel' => $booking->statusLabel(),
                'ownerLogin' => $owners['A']->email, 'peerOwnerLogin' => $this->login('peer'), 'delegateLogin' => $this->login('delegate'),
                'otherOwnerLogin' => $owners['B']->email, 'otherNoticeId' => (string) $notices['B']->id,
                'otherBookingId' => (string) $other->id, 'otherReference' => $other->referenceCode(),
                'queue' => $this->queueName(), 'baseline' => $baseline,
            ];
        }, 3), [ProcessBookingStatusChangedJob::class]);
    }

    public function audit(array $expected, bool $readExpected): array
    {
        $booking = $this->booking('A');
        $other = $this->booking('B');
        $notice = $this->notice($booking);
        $control = $this->notice($other);
        $current = $this->snapshot($booking, $other, $notice->id);
        $deliveries = DB::table('notification_deliveries')->where('source_type', 'booking')
            ->whereIn('source_id', [(string) $booking->id, (string) $other->id])->orderBy('id')->get();
        $checks = [
            'base.campos' => count($expected) === count($current),
            'agenda.citas_aprobadas' => $booking->status === Booking::STATUS_APPROVED && $other->status === Booking::STATUS_APPROVED
                && $booking->approved_by !== null && $booking->approved_at !== null && $other->approved_at !== null,
            'agenda.sin_calendario' => $booking->google_calendar_event_id === null && $booking->google_calendar_synced_at === null
                && $other->google_calendar_event_id === null && $other->google_calendar_synced_at === null,
            'aviso.personal_y_control' => $this->matches($notice, $booking) && $this->matches($control, $other) && $control->read_at === null,
            'aviso.dos_entregas_database' => $deliveries->count() === 2
                && $deliveries->every(fn ($delivery): bool => $delivery->type === 'booking.status_changed'
                    && $delivery->channel === 'database' && $delivery->status === NotificationDelivery::STATUS_SENT
                    && $delivery->sent_at !== null && (int) $delivery->attempts === 1),
            'aviso.destinatarios' => $deliveries->pluck('recipient_hash', 'source_id')->all() === [
                $booking->id => $this->recipientHash((int) $booking->requested_by),
                $other->id => $this->recipientHash((int) $other->requested_by),
            ],
            'aviso.primer_marcado' => $readExpected
                ? $notice->read_at !== null && $notice->read_at >= $notice->created_at && $notice->read_at->equalTo($notice->updated_at)
                : $notice->read_at === null,
        ];
        foreach ($current as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach (['inventario.movimientos', 'inventario.partidas', 'inventario.reservas', 'cola'] as $key) {
            $checks[$key.'.vacio'] = $current[$key] === hash('sha256', '[]');
        }

        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePortalBookingNoticesAuditException($failed);
        }

        return [
            'bookingNoticesMarked' => (int) $readExpected, 'bookingNoticesSentDuringReading' => 0,
            'bookingNoticesDatabasePrepared' => 2, 'bookingNoticesMovements' => 0, 'bookingNoticesJobs' => 0,
        ];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = [$this->booking('A')->client_id, $this->booking('B')->client_id];
            $users = User::query()->whereIn('email', $this->logins())->whereIn('client_id', $clients);
            MobileSession::query()->whereIn('user_id', (clone $users)->select('id'))
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $accounts = $users->where('active', true)->update(['active' => false]);
            $retiredClients = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false]);
            $warehouses = Warehouse::query()->whereIn('client_id', $clients)->where('active', true)->update(['active' => false]);

            return ['retiredAccounts' => $accounts, 'retiredClients' => $retiredClients, 'retiredWarehouses' => $warehouses];
        }, 3);
    }

    private function snapshot(Booking $booking, Booking $other, string $mainNotice): array
    {
        $bookingIds = [$booking->id, $other->id];
        $clients = [$booking->client_id, $other->client_id];
        $accounts = User::query()->whereIn('email', $this->logins())->pluck('id');
        $notices = DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
            ->whereIn('notifiable_id', $accounts)->orderBy('id')->get()
            ->map(static function (object $row) use ($mainNotice): object {
                if ($row->id === $mainNotice) {
                    unset($row->read_at, $row->updated_at);
                }

                return $row;
            });
        $state = [
            'agenda.citas_intactas' => DB::table('bookings')->whereIn('id', $bookingIds)->orderBy('id')->get(),
            'agenda.clientes' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'agenda.cuentas' => DB::table('users')->whereIn('id', $accounts)->orderBy('id')
                ->get(['id', 'email', 'client_id', 'role_id', 'active', 'portal_permissions', 'updated_at']),
            'agenda.naves' => DB::table('warehouses')->whereIn('client_id', $clients)->orderBy('id')->get(),
            'agenda.auditoria' => DB::table('audit_logs')->whereIn('client_id', $clients)
                ->whereNotIn('event', self::AUTH_EVENTS)->orderBy('id')->get(),
            'avisos' => $notices,
            'entregas' => DB::table('notification_deliveries')->where('source_type', 'booking')
                ->whereIn('source_id', array_map('strval', $bookingIds))->orderBy('id')->get(),
            'cola' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
        ];
        foreach (['inventario.movimientos' => 'inventory_movements', 'inventario.partidas' => 'stock_pallets', 'inventario.reservas' => 'stock_reservations'] as $label => $table) {
            $state[$label] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }

        return array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $state);
    }

    private function newAccount(User $template, Client $client, string $key, ?array $grants = null): User
    {
        return User::query()->forceCreate([
            'name' => 'Cuenta sintética Agenda '.$key, 'email' => $this->login($key), 'role_id' => $template->role_id,
            'client_id' => $client->id, 'active' => true, 'portal_permissions' => $grants,
            'password' => $template->getAuthPassword(),
        ]);
    }

    private function matches(DatabaseNotification $notice, Booking $booking): bool
    {
        return $notice->type === CustomerBookingStatusChangedNotification::class
            && $notice->data['type'] === 'booking_estado_actualizado' && $notice->data['reference'] === $booking->referenceCode()
            && $notice->data['status'] === Booking::STATUS_APPROVED && $notice->data['previous_status'] === Booking::STATUS_REQUESTED
            && $notice->data['url'] === rtrim((string) config('app.url'), '/').route('bookings.show', $booking, false)
            && (int) $notice->notifiable_id === (int) $booking->requested_by;
    }

    private function booking(string $side): Booking
    {
        return Booking::query()->where('booking_code', $this->code($side))->sole();
    }

    private function notice(Booking $booking): DatabaseNotification
    {
        return User::query()->findOrFail($booking->requested_by)->notifications()->where('type', CustomerBookingStatusChangedNotification::class)->sole();
    }

    private function code(string $side): string
    {
        return 'MOB-'.$this->cohort.'-BN-'.$side;
    }

    private function login(string $key): string
    {
        return 'agenda-avisos-'.strtolower($this->cohort).'-'.$key.'@mobile-lab.test';
    }

    private function logins(): array
    {
        return array_map($this->login(...), self::ACCOUNTS);
    }

    private function recipientHash(int $id): string
    {
        return hash('sha256', app(NotificationDeliveryService::class)->userRecipient($id));
    }
}
