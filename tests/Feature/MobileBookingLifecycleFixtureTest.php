<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\MobileBookingLifecycleFixture;
use Tests\TestCase;

final class MobileBookingLifecycleFixtureTest extends TestCase
{
    private const API = '/api/mobile/v1';

    public function test_one_portal_booking_runs_through_planning_approval_and_personal_notice_without_executing_the_submission_job(): void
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
        $prototype = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->create(['email' => 'aurora@mobile-lab.test', 'client_id' => $prototype->id, 'active' => true]);
        User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())
            ->create(['email' => 'administracion@mobile-lab.test', 'client_id' => null, 'active' => true]);
        $fixture = new MobileBookingLifecycleFixture('RL310C0771');
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_booking_submission' => true, 'mobile.booking_planning' => true,
            'mobile.booking_approval' => true, 'mobile.portal_booking_notices_read' => true, 'google-calendar.enabled' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $manifest = $fixture->seed();
        $owner = $this->headers($manifest['ownerLogin']);
        $peer = $this->headers($manifest['peerLogin']);
        $foreign = $this->headers($manifest['foreignLogin']);
        $admin = $this->headers($manifest['adminLogin']);
        $baseline = $manifest['baseline'];
        $date = $manifest['scheduledDate'];
        $bookings = self::API.'/bookings';
        $portal = self::API.'/portal/bookings';
        $notices = self::API.'/portal/booking-notices';

        $submissionKey = (string) Str::uuid();
        $submitted = $this->postJson($portal, [
            'type' => 'entrada', 'scheduledDate' => $date, 'carrierName' => $manifest['carrierName'], 'notes' => $manifest['notes'],
        ], $owner + ['Idempotency-Key' => $submissionKey])->assertCreated()->assertJsonPath('state', 'solicitado')->json();
        $path = $bookings.'/'.$submitted['bookingId'];
        $this->getJson($path, $owner)->assertOk()->assertJsonPath('warehouseName', null);
        $this->getJson($portal.'/operations/'.$submissionKey, $this->headers($manifest['ownerLogin']))->assertOk()->assertExactJson($submitted);
        $this->getJson($portal.'/operations/'.$submissionKey, $peer)->assertNotFound();

        $queue = $bookings.'/planning-queue?clientId=';
        $this->getJson($queue.$manifest['otherClientId'], $admin)->assertNotFound();
        $planning = $this->getJson($queue.$manifest['clientId'], $admin)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.bookingId', $submitted['bookingId'])->json('items.0');
        $this->getJson($bookings.'/planning-warehouses?clientId='.$manifest['clientId'], $admin)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['warehouseId']);
        $this->getJson($bookings.'/'.$manifest['otherBookingId'].'/approval-context', $admin)->assertNotFound();
        $planningKey = (string) Str::uuid();
        $plan = ['reason' => $manifest['reason'], 'precondition' => $planning['precondition']] + MobileBookingLifecycleFixture::SLOT;
        $this->postJson($path.'/plan', $plan + ['warehouseId' => $manifest['unscopedWarehouseId']],
            $admin + ['Idempotency-Key' => $planningKey])->assertNotFound();
        $planned = $this->postJson($path.'/plan', $plan + ['warehouseId' => $manifest['warehouseId']],
            $admin + ['Idempotency-Key' => $planningKey])->assertOk()->assertJsonPath('state', 'solicitado')->json();
        $this->getJson($path.'/planning-operations/'.$planningKey, $admin)->assertOk()->assertExactJson($planned);
        $this->assertDatabaseCount('jobs', 1);
        $approval = $this->getJson($path.'/approval-context', $admin)->assertOk()->assertJsonPath('warehouseId', $manifest['warehouseId'])->json();
        $approvalKey = (string) Str::uuid();
        $approved = $this->postJson($path.'/approve', ['precondition' => $approval['precondition']],
            $admin + ['Idempotency-Key' => $approvalKey])->assertOk()->assertJsonPath('state', 'aprobado')->json();
        $this->getJson($path.'/approval-operations/'.$approvalKey, $this->headers($manifest['adminLogin']))->assertOk()->assertExactJson($approved);
        $this->getJson($path.'/planning-operations/'.$planningKey, $admin)->assertOk()->assertExactJson($planned);
        $this->assertDatabaseCount('jobs', 2);

        $pending = DB::table('jobs')->where('queue', $fixture->queueName())->orderBy('id')->first();
        DB::table('jobs')->where('id', $pending->id)->update(['payload' => '{}']);
        try {
            $fixture->deliver($baseline, $date);
            $this->fail('Se debe rechazar una cola que ya no acredita ambos trabajos.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('cola.payload_canonico', $exception->getMessage());
        }
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('jobs', 2);
        DB::table('jobs')->where('id', $pending->id)->update(['payload' => $pending->payload]);

        $delivery = $fixture->deliver($baseline, $date);
        $this->assertSame($submitted['bookingId'], $delivery['bookingId']);
        $this->assertSame($submitted['reference'], $delivery['reference']);
        $this->assertSame(1, $delivery['bookingLifecycleApprovalJobsProcessed']);
        $this->assertDatabaseCount('jobs', 1);
        $noticePath = $notices.'/'.$delivery['noticeId'].'/read';
        $this->getJson($notices, $owner)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.bookingId', $submitted['bookingId'])->assertJsonPath('items.0.readAt', null);
        $this->getJson($path, $owner)->assertOk()->assertJsonPath('statusLabel', 'Aprobado')
            ->assertJsonPath('timeFrom', $manifest['timeFrom'])->assertJsonPath('palletsExpected', $manifest['palletsExpected']);
        $this->getJson($path, $peer)->assertOk();
        $this->getJson($notices, $peer)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($path, $foreign)->assertNotFound();
        $this->markNotice($noticePath, $peer)->assertNotFound();
        $this->markNotice($noticePath, $foreign)->assertNotFound();
        $this->markNotice($noticePath, $owner)->assertOk()->assertJsonPath('bookingId', $submitted['bookingId']);
        $this->assertSame(1, $fixture->audit($baseline, $date, true)['bookingLifecycleMarkedRead']);
        $this->assertSame(4, $fixture->close()['bookingLifecycleAccountsRetired']);
        $this->getJson($path, $owner)->assertUnauthorized();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('jobs', 1);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    private function headers(string $address): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $address, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }

    private function markNotice(string $path, array $headers): TestResponse
    {
        return $this->call('POST', $path, [], [], [], $this->transformHeadersToServerVars($headers + [
            'Accept' => 'application/json', 'Content-Type' => 'application/json',
        ]), '{}');
    }
}
