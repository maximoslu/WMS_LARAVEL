<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Jobs\ProcessBookingStatusChangedJob;
use App\Models\Booking;
use App\Models\Client;
use App\Models\NotificationDelivery;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\CustomerBookingStatusChangedNotification;
use App\Services\Mobile\MobileSessionService;
use App\Services\Notifications\NotificationDeliveryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileBookingOperationFixture;
use Tests\TestCase;

final class MobileBookingOperationsTest extends TestCase
{
    private const API = '/api/mobile/v1';

    private const QUEUE = 'mobile-booking-operation-synthetic-test';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.variant' => 'grouped', 'mobile.booking_operation' => true, 'google-calendar.enabled' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => self::QUEUE,
        ]);
        Http::fake();
        Mail::fake();
    }

    public function test_the_operator_starts_and_completes_one_internal_booking_and_only_its_requester_gets_database_notices(): void
    {
        [$client, $warehouse, $operator, $admin] = $this->pair();
        [$otherClient, $otherWarehouse, $otherOperator] = $this->pair();
        $samePairOperator = $this->actor(Role::ALMACEN, $client, $warehouse);
        $owner = $this->actor(Role::CLIENTE, $client);
        $disabledRequester = $this->actor(Role::ADMINISTRACION);
        $disabledRequester->update(['active' => false]);
        $booking = $this->booking($client, $warehouse, $admin);
        $outside = $this->booking($otherClient, $otherWarehouse, $admin);
        $clientRequest = $this->booking($client, $warehouse, $owner);
        $missingRequester = $this->booking($client, $warehouse, null);
        $disabled = $this->booking($client, $warehouse, $disabledRequester);
        $path = self::API.'/bookings/'.$booking->id;
        $contextPath = $path.'/operational-context';
        $writePath = $path.'/operational-transitions';
        $pairQueue = self::API.'/bookings/operational-queue?'.http_build_query(['clientId' => $client->id, 'warehouseId' => $warehouse->id]);
        $headers = $this->headers($operator);
        $newSession = $this->headers($operator);
        $adminHeaders = $this->headers($admin);
        $ownerHeaders = $this->headers($owner);
        $peerHeaders = $this->headers($samePairOperator);
        $outsiderHeaders = $this->headers($otherOperator);
        $stateBefore = $booking->fresh()->getRawOriginal();

        $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'bookings.read']);
        $capability = collect($this->getJson(self::API.'/me', $headers)->assertOk()->json('capabilities'))->firstWhere('key', 'bookings.operate');
        $this->assertSame([['clientId' => (string) $client->id, 'clientName' => $client->name, 'warehouseId' => (string) $warehouse->id,
            'warehouseName' => $warehouse->name]], $capability['scopes']);
        $this->getJson($pairQueue, $headers)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.bookingId', (string) $booking->id)
            ->assertJsonPath('items.0.nextAction', 'start')->assertJsonPath('nextPage', null);
        $this->getJson($pairQueue, $ownerHeaders)->assertForbidden();
        $this->getJson($pairQueue, $adminHeaders)->assertForbidden();
        $this->getJson($pairQueue, $outsiderHeaders)->assertNotFound();
        $this->getJson($pairQueue.'&page=1001', $headers)->assertUnprocessable();
        foreach ([$outside, $clientRequest, $missingRequester, $disabled] as $unavailable) {
            $this->getJson(self::API.'/bookings/'.$unavailable->id.'/operational-context', $headers)->assertNotFound();
        }
        $review = $this->getJson($contextPath, $headers)->assertOk()->assertJsonPath('nextAction', 'start')
            ->assertJsonPath('state', Booking::STATUS_PLANNED)->assertJsonMissingPath('notes')->assertJsonMissingPath('requestedBy')->json();
        $startKey = (string) Str::uuid();
        $start = ['action' => 'start', 'precondition' => $review['precondition']];
        $this->getJson($writePath.'/'.$startKey, $headers)->assertNotFound();
        $this->postJson($writePath, ['action' => 'complete'] + $start, $headers + ['Idempotency-Key' => $startKey])->assertConflict();
        $this->postJson($writePath, ['internal_notes' => 'Alteración'] + $start, $headers + ['Idempotency-Key' => $startKey])->assertUnprocessable();
        $this->postJson($writePath, $start, $adminHeaders + ['Idempotency-Key' => $startKey])->assertForbidden();
        $this->postJson($writePath, $start, $outsiderHeaders + ['Idempotency-Key' => $startKey])->assertNotFound();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);

        $started = $this->postJson($writePath, $start, $headers + ['Idempotency-Key' => $startKey])->assertOk()->assertJsonPath('action', 'start')
            ->assertJsonPath('previousState', Booking::STATUS_PLANNED)->assertJsonPath('state', Booking::STATUS_IN_PROGRESS)
            ->assertJsonPath('operationKey', $startKey)->assertJsonPath('correlationId', $startKey)->json();
        $this->postJson($writePath, $start, $headers + ['Idempotency-Key' => $startKey])->assertOk()->assertExactJson($started);
        $this->postJson($writePath, $start, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($writePath, ['action' => 'complete'] + $start, $headers + ['Idempotency-Key' => $startKey])->assertConflict()
            ->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($writePath.'/'.$startKey, $peerHeaders)->assertNotFound();
        $this->getJson($writePath.'/'.$startKey, $newSession)->assertOk()->assertExactJson($started);
        $this->deliverCanonicalJob($booking, $admin, Booking::STATUS_PLANNED, Booking::STATUS_IN_PROGRESS);

        $review = $this->getJson($contextPath, $headers)->assertOk()->assertJsonPath('nextAction', 'complete')
            ->assertJsonPath('state', Booking::STATUS_IN_PROGRESS)->json();
        $this->assertNotSame($start['precondition'], $review['precondition']);
        $closeKey = (string) Str::uuid();
        $complete = ['action' => 'complete', 'precondition' => $review['precondition']];
        $closed = $this->postJson($writePath, $complete, $headers + ['Idempotency-Key' => $closeKey])->assertOk()->assertJsonPath('action', 'complete')
            ->assertJsonPath('previousState', Booking::STATUS_IN_PROGRESS)->assertJsonPath('state', Booking::STATUS_COMPLETED)->json();
        $this->getJson($contextPath, $newSession)->assertOk()->assertJsonPath('state', Booking::STATUS_COMPLETED)
            ->assertJsonPath('nextAction', null)->assertJsonPath('precondition', null);
        $this->getJson($pairQueue, $headers)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($writePath.'/'.$closeKey, $newSession)->assertOk()->assertExactJson($closed);
        $this->getJson($writePath.'/'.$startKey, $newSession)->assertOk()->assertExactJson($started);
        $this->getJson($writePath.'/'.$closeKey, $ownerHeaders)->assertForbidden();
        $this->deliverCanonicalJob($booking, $admin, Booking::STATUS_IN_PROGRESS, Booking::STATUS_COMPLETED);

        $this->assertSame($stateBefore, array_replace($booking->fresh()->getRawOriginal(), [
            'status' => $stateBefore['status'], 'updated_at' => $stateBefore['updated_at'],
        ]));
        $this->assertSame(Booking::STATUS_PLANNED, $outside->fresh()->status);
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'booking_operational_status_changed')->where('source', 'mobile')->count());
        $this->assertDatabaseCount('mobile_operation_receipts', 2);
        $this->assertDatabaseCount('notification_deliveries', 2);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        OperationalTaskScope::query()->where('user_id', $operator->id)->update(['enabled' => false]);
        $this->getJson($writePath.'/'.$closeKey, $newSession)->assertNotFound();
        $this->getJson(self::API.'/me', $newSession)->assertOk()->assertJsonMissing(['key' => 'bookings.operate']);
        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    public function test_a_stale_mobile_context_cannot_overwrite_a_web_transition(): void
    {
        [$client, $warehouse, $operator, $admin] = $this->pair();
        $booking = $this->booking($client, $warehouse, $admin);
        $path = self::API.'/bookings/'.$booking->id;
        $headers = $this->headers($operator);
        $precondition = $this->getJson($path.'/operational-context', $headers)->assertOk()->json('precondition');
        $key = (string) Str::uuid();
        $booking->update(['loading_dock' => 'Muelle modificado por Web']);
        $this->postJson($path.'/operational-transitions', ['action' => 'start', 'precondition' => $precondition],
            $headers + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertDatabaseCount('jobs', 0);
        $precondition = $this->getJson($path.'/operational-context', $headers)->assertOk()->json('precondition');
        $this->actingAs($admin)->patch(route('bookings.update-status', $booking), ['status' => Booking::STATUS_COMPLETED])->assertRedirect();
        $this->postJson($path.'/operational-transitions', ['action' => 'start', 'precondition' => $precondition],
            $headers + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertSame(Booking::STATUS_COMPLETED, $booking->fresh()->status);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'booking_operational_status_changed']);
        $this->assertDatabaseCount('jobs', 1);
        $this->deliverCanonicalJob($booking, $admin, Booking::STATUS_PLANNED, Booking::STATUS_COMPLETED);
        config(['mobile.booking_operation' => false]);
        $this->getJson($path.'/operational-context', $headers)->assertNotFound();
    }

    public function test_audit_failure_rolls_back_booking_and_queue_and_the_same_key_can_retry(): void
    {
        [$client, $warehouse, $operator, $admin] = $this->pair();
        $booking = $this->booking($client, $warehouse, $admin);
        $path = self::API.'/bookings/'.$booking->id;
        $headers = $this->headers($operator);
        $body = ['action' => 'start', 'precondition' => $this->getJson($path.'/operational-context', $headers)->assertOk()->json('precondition')];
        $key = (string) Str::uuid();
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail, $key): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"') && in_array($key, $query->bindings, true)) {
                throw new RuntimeException('Auditoría sintética de cita bloqueada.');
            }
        });
        $this->postJson($path.'/operational-transitions', $body, $headers + ['Idempotency-Key' => $key])->assertInternalServerError();
        $fail = false;
        $this->assertSame(Booking::STATUS_PLANNED, $booking->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->getJson($path.'/operational-transitions/'.$key, $headers)->assertNotFound();
        $this->postJson($path.'/operational-transitions', $body, $headers + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('state', Booking::STATUS_IN_PROGRESS);
        $this->assertDatabaseCount('jobs', 1);

        $completion = ['action' => 'complete', 'precondition' => $this->getJson($path.'/operational-context', $headers)->assertOk()->json('precondition')];
        $this->postJson($path.'/operational-transitions', $completion, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->assertDatabaseCount('jobs', 2);
        $obsolete = Queue::connection('database')->pop(self::QUEUE);
        $this->assertNotNull($obsolete);
        $this->assertSame(ProcessBookingStatusChangedJob::class, $obsolete->resolveName());
        $obsolete->fire();
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->deliverCanonicalJob($booking, $admin, Booking::STATUS_IN_PROGRESS, Booking::STATUS_COMPLETED);
    }

    public function test_the_booking_cohort_consumes_only_its_canonical_jobs_and_archives_the_scope(): void
    {
        $templateClient = Client::factory()->create(['active' => true]);
        $this->actor(Role::ALMACEN)->update(['email' => 'almacen@mobile-lab.test']);
        $this->actor(Role::ADMINISTRACION)->update(['email' => 'administracion@mobile-lab.test']);
        $this->actor(Role::CLIENTE, $templateClient)->update(['email' => 'aurora@mobile-lab.test']);
        $fixture = new MobileBookingOperationFixture('RL31DEC79A001');
        config(['queue.connections.database.queue' => $fixture->queueName()]);
        $manifest = $fixture->seed();
        $this->assertSame(Booking::STATUS_PLANNED, $fixture->audit($manifest['baseline'], false)['bookingOperationState']);
        $this->assertDatabaseCount('jobs', 0);
        $operator = User::query()->where('email', $manifest['operatorLogin'])->sole();
        $headers = $this->headers($operator);
        $path = self::API.'/bookings/'.$manifest['bookingId'];
        $contextPath = $path.'/operational-context';
        $transitionPath = $path.'/operational-transitions';

        foreach (['start' => Booking::STATUS_IN_PROGRESS, 'complete' => Booking::STATUS_COMPLETED] as $action => $state) {
            $context = $this->getJson($contextPath, $headers)->assertOk()->assertJsonPath('nextAction', $action)
                ->assertJsonPath('scheduledDate', $manifest['scheduledDate'])->assertJsonPath('timeFrom', $manifest['timeFrom'])
                ->assertJsonPath('loadingDock', $manifest['loadingDock'])->json();
            $this->postJson($transitionPath, ['action' => $action, 'precondition' => $context['precondition']],
                $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJsonPath('state', $state);
        }
        $this->assertDatabaseCount('jobs', 2);
        $this->assertSame(['bookingOperationJobsProcessed' => 2, 'bookingOperationObsoleteJobs' => 1], $fixture->deliver());
        $this->assertSame([
            'bookingOperationState' => Booking::STATUS_COMPLETED, 'bookingOperationEvents' => 2, 'bookingOperationReceipts' => 2,
            'bookingOperationDatabaseNotifications' => 1, 'bookingOperationExternalDeliveries' => 0,
            'bookingOperationCalendarSyncs' => 0, 'bookingOperationStockMovements' => 0,
        ], $fixture->audit($manifest['baseline'], true));
        $this->assertSame([
            'bookingOperationScopesRetired' => 2, 'bookingOperationAccountsRetired' => 3,
            'bookingOperationWarehousesRetired' => 2, 'bookingOperationClientsArchived' => 2,
        ], $fixture->close());
        $this->getJson($contextPath, $headers)->assertUnauthorized();
        $this->assertDatabaseHas('bookings', ['id' => $manifest['bookingId'], 'status' => Booking::STATUS_COMPLETED]);
        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    private function deliverCanonicalJob(Booking $booking, User $recipient, string $previous, string $state): void
    {
        $jobs = DB::table('jobs')->where('queue', self::QUEUE)->get();
        $this->assertCount(1, $jobs);
        $pending = $jobs->sole();
        $this->assertSame(0, (int) $pending->attempts);
        $this->assertNull($pending->reserved_at);
        $payload = json_decode($pending->payload, true, flags: JSON_THROW_ON_ERROR);
        $version = $previous.'>'.$state.':'.$booking->fresh()->updated_at->format('Y-m-d H:i:s.u');
        $expected = (new ProcessBookingStatusChangedJob($booking->id, $previous, $state, $version))->afterCommit();
        $this->assertSame(ProcessBookingStatusChangedJob::class, $payload['data']['commandName']);
        $this->assertSame(serialize($expected), $payload['data']['command']);
        $job = Queue::connection('database')->pop(self::QUEUE);
        $this->assertNotNull($job);
        $job->fire();
        $this->assertTrue($job->isDeleted());

        $deliveries = app(NotificationDeliveryService::class);
        $identity = $deliveries->identity('booking.status_changed', 'booking', $booking->id, $version, 'database', $deliveries->userRecipient($recipient->id));
        $this->assertDatabaseHas('notification_deliveries', $identity + ['channel' => 'database', 'status' => NotificationDelivery::STATUS_SENT]);
        $notices = $recipient->notifications()->where('type', CustomerBookingStatusChangedNotification::class)
            ->where('data->reference', $booking->referenceCode())->where('data->status', $state)->get();
        $this->assertCount(1, $notices);
        $this->assertSame($previous, $notices->sole()->data['previous_status']);
        $this->assertArrayNotHasKey('internal_notes', $notices->sole()->data);
    }

    private function pair(): array
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);

        return [$client, $warehouse, $this->actor(Role::ALMACEN, $client, $warehouse), $this->actor(Role::ADMINISTRACION, $client, $warehouse)];
    }

    private function actor(string $role, ?Client $client = null, ?Warehouse $warehouse = null): User
    {
        $actor = User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'client_id' => $role === Role::CLIENTE ? $client?->id : null,
        ]);
        if ($client !== null && $warehouse !== null) {
            OperationalTaskScope::query()->create(['user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true]);
        }

        return $actor;
    }

    private function booking(Client $client, Warehouse $warehouse, ?User $requester): Booking
    {
        return Booking::factory()->for($client)->for($warehouse)->create([
            'requested_by' => $requester?->id, 'status' => Booking::STATUS_PLANNED, 'pallets_expected' => 6,
            'loading_dock' => 'Muelle sintético A', 'internal_notes' => 'Conservar nota interna sintética.',
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
