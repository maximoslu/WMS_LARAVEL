<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Booking;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\CustomerBookingStatusChangedNotification;
use App\Notifications\PortalUpdate;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

final class MobilePortalBookingNoticesTest extends TestCase
{
    private const API = '/api/mobile/v1';

    private const INBOX = self::API.'/portal/booking-notices';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        config([
            'app.url' => 'https://agenda.mobile-lab.test',
            'mobile.variant' => 'grouped', 'mobile.portal_booking_notices_read' => true,
            'wms.client_portal_self_service_enabled' => false,
        ]);
        URL::forceRootUrl(config('app.url'));
        URL::forceScheme('https');
    }

    public function test_lists_canonical_agenda_notices_and_preserves_the_original_first_read_and_status(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 31)->setTime(12, 0));
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $olderBooking = Booking::factory()->for($client)->create([
            'requested_by' => null, 'status' => Booking::STATUS_PLANNED,
        ]);
        $owner->notify(new CustomerBookingStatusChangedNotification($olderBooking, Booking::STATUS_APPROVED));
        $older = $owner->notifications()->sole();

        $this->travel(2)->minutes();
        $booking = Booking::factory()->for($client)->create([
            'requested_by' => $owner->id, 'status' => Booking::STATUS_APPROVED, 'warehouse_id' => null,
            'notes' => 'Observaciones de control', 'internal_notes' => 'Nota interna completa', 'contact_name' => 'Contacto de control',
        ]);
        $owner->notify(new CustomerBookingStatusChangedNotification($booking, Booking::STATUS_REQUESTED));
        $notice = $owner->notifications()->whereKeyNot($older->id)->sole();
        $this->assertSame(config('app.url').'/bookings/'.$booking->id, $notice->data['url']);
        $booking->update(['status' => Booking::STATUS_COMPLETED]);

        $headers = $this->headers($owner);
        $body = $this->body($notice, $booking, Booking::STATUS_APPROVED);
        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => 'portal.bookings.notices.read', 'clientIds' => [(string) $client->id]]);
        $this->getJson(self::INBOX.'?limit=1', $headers)->assertOk()
            ->assertExactJson(['items' => [$body], 'page' => 1, 'nextPage' => 2]);
        $this->getJson(self::INBOX.'?limit=1&page=2', $headers)->assertOk()
            ->assertExactJson(['items' => [$this->body($older, $olderBooking, Booking::STATUS_PLANNED)], 'page' => 2, 'nextPage' => null]);
        $this->getJson(self::API.'/bookings/'.$body['bookingId'], $headers)->assertOk()
            ->assertJsonPath('reference', $body['reference'])->assertJsonPath('statusLabel', $booking->statusLabel());
        $this->getJson(self::INBOX.'?unread=2', $headers)->assertUnprocessable();
        $this->getJson(self::INBOX.'?clientId='.$client->id, $headers)->assertUnprocessable();
        $this->getJson(self::INBOX.'?limit=51', $headers)->assertUnprocessable();
        $this->getJson(self::INBOX.'?page=1001', $headers)->assertUnprocessable();

        $url = self::INBOX.'/'.$notice->id.'/read';
        foreach (['', '[]', '{', '{"other":"campo ajeno"}'] as $invalid) {
            $this->mark($url, $headers, $invalid)->assertUnprocessable();
        }
        $this->mark($url, $headers, '{}', 'text/plain')->assertUnprocessable();
        $this->mark($url.'?bookingId='.$booking->id, $headers)->assertUnprocessable();
        $this->assertNull($notice->fresh()->read_at);
        $this->assertNull($older->fresh()->read_at);
        $bookingBeforeRead = $booking->fresh()->getAttributes();

        $this->travel(2)->minutes();
        $body['readAt'] = now()->utc()->toIso8601ZuluString();
        $this->mark($url, $headers)->assertOk()->assertExactJson($body);
        $afterFirstRead = $notice->fresh()->getAttributes();
        $this->travel(2)->minutes();
        $this->mark($url, $this->headers($owner), " \r\n{\n\t}\t ")->assertOk()->assertExactJson($body);
        $this->assertSame($afterFirstRead, $notice->fresh()->getAttributes());
        $this->assertSame($bookingBeforeRead, $booking->fresh()->getAttributes());
        $this->getJson(self::INBOX.'?unread=1', $headers)->assertOk()
            ->assertExactJson(['items' => [$this->body($older, $olderBooking, Booking::STATUS_PLANNED)], 'page' => 1, 'nextPage' => null]);
        $this->getJson(self::INBOX.'?unread=0', $headers)->assertOk()->assertJsonCount(2, 'items');
        $this->assertDatabaseCount('notifications', 2);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_hides_other_accounts_and_legacy_links_that_do_not_match_the_visible_canonical_booking(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $otherClient = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $peer = $this->actor($client);
        $stranger = $this->actor($otherClient);
        $booking = Booking::factory()->for($client)->create(['requested_by' => $owner->id, 'status' => Booking::STATUS_APPROVED]);
        $otherBooking = Booking::factory()->for($otherClient)->create(['requested_by' => $stranger->id, 'status' => Booking::STATUS_APPROVED]);
        $relative = route('bookings.show', $booking, false);
        $valid = $this->storedNotice($owner, $booking, ['url' => $relative, 'status_label' => 'Texto histórico no autorizado']);
        $private = $this->storedNotice($peer, $booking);
        $redacted = [
            $this->storedNotice($owner, $otherBooking),
            $this->storedNotice($owner, $booking, ['reference' => $otherBooking->referenceCode()]),
            $this->storedNotice($owner, $booking, ['url' => 'https://example.invalid'.$relative]),
            $this->storedNotice($owner, $booking, ['url' => $relative.'?tab=agenda']),
            $this->storedNotice($owner, $booking, ['url' => '/cliente/traslados/'.$booking->id]),
            $this->storedNotice($owner, $booking, ['status' => 'estado no reconocido']),
            $this->storedNotice($owner, $booking, ['type' => 'portal_update']),
        ];
        $owner->notify(new PortalUpdate('Otro circuito', 'Dato sintético', $relative));
        $headers = $this->headers($owner);
        $this->getJson(self::INBOX, $headers)->assertOk()
            ->assertExactJson(['items' => [$this->body($valid, $booking, Booking::STATUS_APPROVED)], 'page' => 1, 'nextPage' => null]);
        $this->mark(self::INBOX.'/'.$valid->id.'/read', $this->headers($peer))->assertNotFound();
        $this->mark(self::INBOX.'/'.$valid->id.'/read', $this->headers($stranger))->assertNotFound();
        foreach ([$private, ...$redacted] as $hidden) {
            $this->mark(self::INBOX.'/'.$hidden->id.'/read', $headers)->assertNotFound();
            $this->assertNull($hidden->fresh()->read_at);
        }

        $booking->update(['client_id' => $otherClient->id]);
        $this->getJson(self::INBOX, $headers)->assertOk()->assertJsonCount(0, 'items');
        $this->mark(self::INBOX.'/'.$valid->id.'/read', $headers)->assertNotFound();
        $this->assertNull($valid->fresh()->read_at);
    }

    public function test_capability_is_restricted_to_bookings_titulares_and_the_grouped_opt_in(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor($client);
        $delegate = $this->actor($client, ['reports']);
        $admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        OperationalTaskScope::query()->create(['user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);
        $this->getJson(self::API.'/me', $this->headers($admin))->assertOk()->assertJsonFragment(['key' => 'bookings.read']);
        foreach ([$admin, $delegate] as $denied) {
            $headers = $this->headers($denied);
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'portal.bookings.notices.read']);
            $this->getJson(self::INBOX, $headers)->assertForbidden();
            $this->mark(self::INBOX.'/'.Str::uuid().'/read', $headers)->assertForbidden();
        }
        $headers = $this->headers($owner);
        $this->getJson(self::INBOX)->assertUnauthorized();
        config(['mobile.portal_booking_notices_read' => false]);
        $this->getJson(self::INBOX, $headers)->assertNotFound();
        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'portal.bookings.notices.read']);
        config(['mobile.portal_booking_notices_read' => true, 'mobile.variant' => 'baseline']);
        $this->getJson(self::INBOX, $headers)->assertNotFound();
        config(['mobile.variant' => 'grouped']);
        $owner->update(['portal_permissions' => ['reports']]);
        $this->getJson(self::INBOX, $headers)->assertForbidden();
        $this->mark(self::INBOX.'/'.Str::uuid().'/read', $headers)->assertForbidden();
    }

    private function body(DatabaseNotification $notice, Booking $booking, string $status): array
    {
        return [
            'id' => (string) $notice->id, 'bookingId' => (string) $booking->id, 'reference' => $booking->referenceCode(),
            'status' => $status, 'statusLabel' => Booking::statusOptions()[$status],
            'createdAt' => $notice->created_at->utc()->toIso8601ZuluString(), 'readAt' => null,
        ];
    }

    private function storedNotice(User $actor, Booking $booking, array $metadata = []): DatabaseNotification
    {
        $notification = new CustomerBookingStatusChangedNotification($booking, Booking::STATUS_REQUESTED);

        return $actor->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => $notification::class, 'data' => $metadata + $notification->toArray($actor),
        ]);
    }

    private function mark(string $url, array $headers, string $body = '{}', string $contentType = 'application/json'): TestResponse
    {
        return $this->call('POST', $url, [], [], [],
            $this->transformHeadersToServerVars($headers + ['Content-Type' => $contentType, 'Accept' => 'application/json']), $body);
    }

    private function actor(Client $client, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => $client->id, 'active' => true, 'portal_permissions' => $grants,
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
