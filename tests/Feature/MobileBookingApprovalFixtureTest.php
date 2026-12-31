<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileAgendaBlindFixture;
use Tests\Support\MobileBookingApprovalAuditException;
use Tests\Support\MobileBookingApprovalFixture;
use Tests\TestCase;

final class MobileBookingApprovalFixtureTest extends TestCase
{
    public function test_approval_preserves_the_booking_and_delivers_one_notification_from_its_own_queue(): void
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Mail::fake();
        Http::preventStrayRequests();
        $fixture = new MobileBookingApprovalFixture('RL31DEC45B1');
        config([
            'mobile.variant' => 'grouped', 'mobile.booking_approval' => true, 'google-calendar.enabled' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        foreach (['aurora' => 'N90101', 'brisa' => 'N90102'] as $name => $code) {
            $client = Client::factory()->create(['code' => 'MOB-'.strtoupper($name), 'active' => true]);
            Warehouse::factory()->for($client)->create(['code' => $code, 'active' => true]);
            $this->actor($name, Role::CLIENTE, $client);
        }
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $warehouse = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $agenda = new MobileAgendaBlindFixture('RL31DEC45B1');
        $manifest = $fixture->seedWithAgenda($agenda)['bookingApproval'];
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(17, $agenda->audit()['units']);
        $proof = $manifest['baseline'];
        $this->assertSame(Booking::STATUS_REQUESTED, $fixture->audit($proof, false)['bookingApprovalState']);
        $adminHeaders = $this->headers($admin);
        $recoveryHeaders = $this->headers($admin);
        $warehouseHeaders = $this->headers($warehouse);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $queue = '/api/mobile/v1/bookings/';
        $path = $queue.$manifest['bookingId'];
        $foreign = $queue.$manifest['otherBookingId'];
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'bookings.approve']);
        $this->getJson($path, $owner)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED]);
        $this->getJson($foreign.'/approval-context', $adminHeaders)->assertNotFound();
        $this->getJson($path.'/approval-context', $warehouseHeaders)->assertForbidden();
        $this->getJson($foreign, $owner)->assertNotFound();
        $context = $this->getJson($path.'/approval-context', $adminHeaders)->assertOk()
            ->assertJsonPath('bookingId', $manifest['bookingId'])->assertJsonPath('reference', $manifest['reference'])
            ->assertJsonPath('clientId', $manifest['clientId'])->assertJsonPath('warehouseId', $manifest['warehouseId'])
            ->assertJsonPath('scheduledDate', $manifest['scheduledDate'])->assertJsonPath('timeFrom', $manifest['timeFrom'])
            ->assertJsonPath('timeTo', $manifest['timeTo'])->assertJsonPath('loadingDock', $manifest['loadingDock'])
            ->assertJsonPath('palletsExpected', $manifest['pallets'])->json();
        $key = (string) Str::uuid();
        $this->postJson($path.'/approve', ['precondition' => str_repeat('0', 64)],
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertDatabaseCount('jobs', 0);
        $receipt = $this->postJson($path.'/approve', ['precondition' => $context['precondition']],
            $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $operation = '/approval-operations/'.$key;
        $this->getJson($path.$operation, $recoveryHeaders)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('bookingId', $manifest['bookingId'])->assertJsonPath('state', Booking::STATUS_APPROVED);
        $this->getJson($path.$operation, $warehouseHeaders)->assertForbidden();
        $this->getJson($foreign.$operation, $recoveryHeaders)->assertNotFound();
        $this->getJson($path, $owner)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_APPROVED])
            ->assertJsonPath('scheduledDate', $manifest['scheduledDate'])->assertJsonPath('timeFrom', $manifest['timeFrom'])
            ->assertJsonPath('timeTo', $manifest['timeTo'])->assertJsonPath('loadingDock', $manifest['loadingDock'])
            ->assertJsonPath('palletsExpected', $manifest['pallets']);
        $this->getJson($foreign, $otherOwner)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED]);
        $this->assertDatabaseHas('jobs', ['queue' => $fixture->queueName(), 'attempts' => 0]);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);

        $this->assertSame(['bookingApprovalJobsProcessed' => 1], $fixture->deliverApproval());
        $this->assertSame([
            'bookingApprovalState' => Booking::STATUS_APPROVED, 'bookingApprovalControlState' => Booking::STATUS_REQUESTED,
            'bookingApprovalEvents' => 1, 'bookingApprovalReceipts' => 1, 'bookingApprovalDatabaseNotifications' => 1,
            'bookingApprovalExternalDeliveries' => 0, 'bookingApprovalCalendarSyncs' => 0, 'bookingApprovalNewStockMovements' => 0,
        ], $fixture->audit($proof, true));

        $booking = DB::table('bookings')->where('id', $manifest['bookingId']);
        $booking->update(['pallets_expected' => $manifest['pallets'] + 1]);
        try {
            $fixture->audit($proof, true);
            $this->fail('El auditor debe rechazar cambios de los palés previstos.');
        } catch (MobileBookingApprovalAuditException $exception) {
            $this->assertContains('titular.cita', $exception->failedChecks);
        }
        $booking->update(['pallets_expected' => $manifest['pallets']]);
        $this->assertSame([
            'bookingApprovalBookingsCancelled' => 2, 'bookingApprovalScopesRetired' => 1,
            'bookingApprovalAccountsRetired' => 2, 'bookingApprovalClientsArchived' => 2,
        ], $fixture->close());
        $this->assertSame(0, $agenda->audit()['inventoryMovementsAfterSeed']);
        $this->assertSame(2, $agenda->close()['scopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('goods_dispatches', 0);
        Mail::assertNothingOutgoing();
    }

    private function actor(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['email' => $name.'@mobile-lab.test', 'client_id' => $client?->id, 'active' => true]);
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
