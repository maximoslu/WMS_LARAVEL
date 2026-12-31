<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Jobs\ProcessBookingStatusChangedJob;
use App\Models\Booking;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobileBookingAgendaTest extends TestCase
{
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
    }

    public function test_owner_can_filter_and_open_only_own_bookings_and_delegates_have_no_agenda(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $delegate = $this->actor(Role::CLIENTE, $client);
        $delegate->forceFill(['portal_permissions' => ['reports']])->save();
        $previous = Booking::factory()->for($client)->create(['scheduled_date' => '2026-12-29']);
        $visible = Booking::factory()->for($client)->create([
            'scheduled_date' => '2026-12-30', 'status' => Booking::STATUS_PLANNED,
            'internal_notes' => 'Solo equipo interno', 'loading_dock' => 'Muelle de prueba', 'pallets_expected' => 14,
        ]);
        $outside = Booking::factory()->for($other)->create(['scheduled_date' => '2026-12-30']);
        $headers = $this->headers($owner);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'bookings.read']);
        $this->getJson('/api/mobile/v1/bookings?from=2026-12-30&to=2026-12-30&status=planificado', $headers)
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $visible->id);
        $this->getJson('/api/mobile/v1/bookings?from=2026-12-30&to=2026-12-29', $headers)->assertUnprocessable();
        $this->getJson('/api/mobile/v1/bookings?query='.$previous->referenceCode(), $headers)
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $previous->id);
        $this->getJson('/api/mobile/v1/bookings/'.$visible->id, $headers)->assertOk()
            ->assertJsonPath('palletsExpected', 14)->assertJsonPath('loadingDock', 'Muelle de prueba')
            ->assertJsonMissingPath('internalNotes')->assertJsonMissingPath('contactPhone');
        $this->getJson('/api/mobile/v1/bookings/'.$outside->id, $headers)->assertNotFound();
        $this->getJson('/api/mobile/v1/bookings', $this->headers($delegate))->assertForbidden();
    }

    public function test_scoped_administration_requires_the_booking_pair_on_every_request(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $outside = Warehouse::factory()->for($client)->create(['active' => true]);
        $admin = $this->actor(Role::ADMINISTRACION);
        $scope = OperationalTaskScope::query()->create([
            'user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $visible = Booking::factory()->for($client)->for($warehouse)->create();
        $hidden = Booking::factory()->for($client)->for($outside, 'warehouse')->create();
        Booking::factory()->for($client)->create();
        $headers = $this->headers($admin);
        $this->getJson('/api/mobile/v1/bookings', $headers)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $visible->id);
        $this->getJson('/api/mobile/v1/bookings/'.$hidden->id, $headers)->assertNotFound();
        $scope->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/bookings/'.$visible->id, $headers)->assertForbidden();
    }

    public function test_admin_approves_a_scoped_booking_once_with_canonical_notification_and_readback(): void
    {
        config(['mobile.variant' => 'grouped', 'mobile.booking_approval' => true]);
        Bus::fake();
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $outside = Warehouse::factory()->for($client)->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $admin = $this->actor(Role::ADMINISTRACION);
        $operator = $this->actor(Role::ALMACEN);
        $peer = $this->actor(Role::ADMINISTRACION);
        foreach ([$admin, $peer, $operator] as $actor) {
            OperationalTaskScope::query()->create([
                'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
        }
        $booking = Booking::factory()->for($client)->for($warehouse)->create([
            'requested_by' => $owner->id, 'status' => Booking::STATUS_REQUESTED, 'pallets_expected' => 6,
        ]);
        $foreign = Booking::factory()->for($client)->for($outside, 'warehouse')->create([
            'requested_by' => $owner->id, 'status' => Booking::STATUS_REQUESTED,
        ]);
        $id = $booking->id;
        $path = '/api/mobile/v1/bookings/'.$id;
        $headers = $this->headers($admin);
        $ownerHeaders = $this->headers($owner);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'bookings.approve']);
        $context = $this->getJson($path.'/approval-context', $headers)->assertOk()
            ->assertJsonPath('reference', $booking->referenceCode())->assertJsonPath('bookingId', (string) $id)
            ->assertJsonPath('palletsExpected', 6)->assertJsonMissingPath('internalNotes');
        $this->getJson($path.'/approval-context', $this->headers($operator))->assertForbidden();
        $this->getJson($path.'/approval-context', $ownerHeaders)->assertForbidden();
        $this->getJson('/api/mobile/v1/bookings/'.$foreign->id.'/approval-context', $headers)->assertNotFound();
        $foreignRequester = $this->actor(Role::CLIENTE, Client::factory()->create(['active' => true]));
        foreach ([$foreignRequester, $operator] as $requester) {
            $otherOrigin = Booking::factory()->for($client)->for($warehouse)->create([
                'requested_by' => $requester->id, 'status' => Booking::STATUS_REQUESTED,
            ]);
            $otherPath = '/api/mobile/v1/bookings/'.$otherOrigin->id;
            $this->getJson($otherPath.'/approval-context', $headers)->assertNotFound();
            $this->postJson($otherPath.'/approve', ['precondition' => $context->json('precondition')],
                $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
            $this->assertSame(Booking::STATUS_REQUESTED, $otherOrigin->refresh()->status);
        }

        $key = (string) Str::uuid();
        $read = $path.'/approval-operations/'.$key;
        $body = ['precondition' => $context->json('precondition')];
        $this->getJson($read, $headers)->assertNotFound();
        $this->postJson($path.'/approve', ['precondition' => str_repeat('0', 64)],
            $headers + ['Idempotency-Key' => $key])->assertConflict();
        $this->postJson($path.'/approve', $body, $headers + ['Idempotency-Key' => $key])->assertOk()
            ->assertJsonPath('state', Booking::STATUS_APPROVED)->assertJsonPath('operationKey', $key);
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $headers)->assertNoContent();

        $resumed = $this->headers($admin);
        $proof = $this->getJson($read, $resumed)->assertOk()->json();
        $this->getJson($read, $this->headers($peer))->assertNotFound();
        $this->postJson($path.'/approve', $body, $this->headers($peer) + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($path.'/approve', ['precondition' => str_repeat('0', 64)], $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/approve', $body, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($path.'/approve', $body, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->getJson($path.'/approval-context', $resumed)->assertOk()->assertJsonPath('precondition', null);
        $this->getJson($path, $ownerHeaders)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_APPROVED]);
        $this->assertSame($admin->id, $booking->refresh()->approved_by);
        $this->assertNotNull($booking->approved_at);
        $this->assertNull($booking->google_calendar_event_id);
        $this->assertSame(Booking::STATUS_REQUESTED, $foreign->refresh()->status);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'booking_approved', 'source' => 'mobile', 'auditable_id' => $id,
            'user_id' => $admin->id, 'correlation_id' => $key,
        ]);
        Bus::assertDispatchedTimes(ProcessBookingStatusChangedJob::class, 1);
        $owner->forceFill(['client_id' => Client::factory()->create(['active' => true])->id])->save();
        $this->getJson($path.'/approval-context', $resumed)->assertNotFound();
        $this->getJson($read, $resumed)->assertOk()->assertExactJson($proof);
        $admin->update(['active' => false]);
        $this->getJson($read, $resumed)->assertUnauthorized();
        $admin->update(['active' => true]);
        $resumed = $this->headers($admin);
        OperationalTaskScope::query()->where('user_id', $admin->id)->update(['enabled' => false]);
        $this->getJson($read, $resumed)->assertForbidden();
    }

    public function test_web_and_mobile_each_honor_the_current_state_and_mobile_rechecks_the_slot(): void
    {
        config(['mobile.variant' => 'grouped', 'mobile.booking_approval' => true]);
        Bus::fake();
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $requester = $this->actor(Role::CLIENTE, $client);
        $admin = $this->actor(Role::ADMINISTRACION);
        OperationalTaskScope::query()->create([
            'user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        [$webFirst, $mobileFirst] = Booking::factory()->for($client)->for($warehouse)->count(2)->create([
            'requested_by' => $requester->id, 'status' => Booking::STATUS_REQUESTED,
            'scheduled_date' => '2026-12-30', 'scheduled_time_from' => '08:00:00', 'scheduled_time_to' => '09:00:00',
            'pallets_expected' => 6, 'loading_dock' => 'Muelle inicial',
        ]);
        $headers = $this->headers($admin);
        $webPath = '/api/mobile/v1/bookings/'.$webFirst->id;
        $mobilePath = '/api/mobile/v1/bookings/'.$mobileFirst->id;
        $webApproval = ['precondition' => $this->getJson($webPath.'/approval-context', $headers)->assertOk()->json('precondition')];
        $webKey = (string) Str::uuid();

        $this->actingAs($admin)->patch(route('bookings.update-status', $webFirst), ['status' => Booking::STATUS_REJECTED])
            ->assertRedirect(route('bookings.show', $webFirst));
        $this->postJson($webPath.'/approve', $webApproval, $headers + ['Idempotency-Key' => $webKey])->assertConflict();
        $this->getJson($webPath.'/approval-operations/'.$webKey, $headers)->assertNotFound();
        $this->assertSame(Booking::STATUS_REJECTED, $webFirst->refresh()->status);

        $mobileApproval = ['precondition' => $this->getJson($mobilePath.'/approval-context', $headers)->assertOk()->json('precondition')];
        $mobileKey = (string) Str::uuid();
        $mobileFirst->update(['loading_dock' => 'Muelle actualizado']);
        $this->postJson($mobilePath.'/approve', $mobileApproval, $headers + ['Idempotency-Key' => $mobileKey])->assertConflict();
        $this->assertSame(Booking::STATUS_REQUESTED, $mobileFirst->refresh()->status);
        $mobileApproval['precondition'] = $this->getJson($mobilePath.'/approval-context', $headers)->assertOk()->json('precondition');

        $proof = $this->postJson($mobilePath.'/approve', $mobileApproval, $headers + ['Idempotency-Key' => $mobileKey])
            ->assertOk()->json();
        $this->actingAs($admin)->patch(route('bookings.update-status', $mobileFirst), ['status' => Booking::STATUS_REJECTED])
            ->assertForbidden();
        $this->assertSame(Booking::STATUS_APPROVED, $mobileFirst->refresh()->status);
        $this->assertSame('Muelle actualizado', $mobileFirst->loading_dock);
        $this->assertSame('2026-12-30', $mobileFirst->scheduled_date->toDateString());
        $this->assertSame('08:00:00', $mobileFirst->scheduled_time_from);
        $this->assertSame('09:00:00', $mobileFirst->scheduled_time_to);
        $this->assertSame(6, $mobileFirst->pallets_expected);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'booking_approved')->where('source', 'mobile')->count());
        Bus::assertDispatchedTimes(ProcessBookingStatusChangedJob::class, 2);

        $this->actingAs($requester)->delete(route('bookings.destroy', $mobileFirst))->assertRedirect(route('bookings.index'));
        $this->assertSame(Booking::STATUS_CANCELLED, $mobileFirst->refresh()->status);
        $this->getJson($mobilePath.'/approval-operations/'.$mobileKey, $headers)->assertOk()->assertExactJson($proof);
    }

    public function test_rejects_a_client_booking_once_and_preserves_its_slot_and_private_reason(): void
    {
        config(['mobile.variant' => 'grouped', 'mobile.booking_approval' => true]);
        Bus::fake();
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $requester = $this->actor(Role::CLIENTE, $client);
        $admin = $this->actor(Role::ADMINISTRACION);
        $worker = $this->actor(Role::ALMACEN);
        foreach ([$admin, $worker] as $actor) {
            OperationalTaskScope::query()->create([
                'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
        }
        $booking = Booking::factory()->for($client)->for($warehouse)->create([
            'requested_by' => $requester->id, 'status' => Booking::STATUS_REQUESTED, 'pallets_expected' => 6,
            'scheduled_date' => '2026-12-30', 'scheduled_time_from' => '08:00:00', 'scheduled_time_to' => '09:00:00',
            'loading_dock' => 'Muelle sintético', 'internal_notes' => 'Notas previas intactas',
        ]);
        $outside = Booking::factory()->for($client)->for($otherWarehouse, 'warehouse')->create([
            'requested_by' => $requester->id, 'status' => Booking::STATUS_REQUESTED,
        ]);
        $path = '/api/mobile/v1/bookings/'.$booking->id;
        $otherPath = '/api/mobile/v1/bookings/'.$outside->id;
        $headers = $this->headers($admin);
        $this->getJson($path.'/rejection-context', $headers)->assertNotFound();
        config(['mobile.booking_rejection' => true]);

        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'bookings.reject']);
        $this->getJson($path.'/rejection-context', $this->headers($worker))->assertForbidden();
        $this->getJson($path.'/rejection-context', $this->headers($requester))->assertForbidden();
        $this->getJson($otherPath.'/rejection-context', $headers)->assertNotFound();
        $context = $this->getJson($path.'/rejection-context', $headers)->assertOk()
            ->assertJsonPath('loadingDock', 'Muelle sintético')->assertJsonPath('palletsExpected', 6)->assertJsonMissingPath('internalNotes');
        $precondition = $context->json('precondition');
        $this->assertIsString($precondition);
        $key = (string) Str::uuid();
        $reason = 'No hay espacio en la franja solicitada';
        $body = ['precondition' => $precondition, 'reason' => $reason];
        $writeHeaders = $headers + ['Idempotency-Key' => $key];
        $this->postJson($path.'/reject', ['precondition' => $precondition], $writeHeaders)->assertUnprocessable();
        $this->postJson($path.'/reject', ['reason' => '   '] + $body, $writeHeaders)->assertUnprocessable();
        $this->postJson($path.'/reject', ['precondition' => str_repeat('0', 64)] + $body, $writeHeaders)->assertConflict();
        $this->postJson($otherPath.'/reject', $body, $writeHeaders)->assertNotFound();
        $this->getJson($path.'/rejection-operations/'.$key, $headers)->assertNotFound();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $proof = $this->postJson($path.'/reject', $body, $writeHeaders)->assertOk()
            ->assertJsonPath('state', Booking::STATUS_REJECTED)->assertJsonPath('operationKey', $key)->assertJsonMissingPath('reason')->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $headers)->assertNoContent();

        $recovery = $this->headers($admin);
        $this->getJson($path.'/rejection-operations/'.$key, $recovery)->assertOk()->assertExactJson($proof);
        $this->getJson($path.'/approval-operations/'.$key, $recovery)->assertNotFound();
        $this->postJson($path.'/reject', $body, $recovery + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($path.'/reject', ['reason' => 'Motivo diferente'] + $body, $recovery + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/approve', ['precondition' => $precondition], $recovery + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict();
        $this->getJson($path.'/rejection-context', $recovery)->assertOk()->assertJsonPath('precondition', null);
        $this->getJson($path, $this->headers($requester))->assertOk()
            ->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REJECTED])->assertJsonMissing(['reason' => $reason]);
        $this->assertDatabaseCount('mobile_operation_receipts', 1);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'booking_rejected', 'source' => 'mobile', 'auditable_id' => $booking->id,
            'user_id' => $admin->id, 'correlation_id' => $key, 'metadata->reason' => $reason,
        ]);
        $booking->refresh();
        $this->assertSame('08:00:00', $booking->scheduled_time_from);
        $this->assertSame('09:00:00', $booking->scheduled_time_to);
        $this->assertSame('Notas previas intactas', $booking->internal_notes);
        $this->assertNull($booking->approved_at);
        $this->assertNull($booking->cancelled_at);
        $this->assertNull($booking->google_calendar_event_id);
        $this->assertSame(Booking::STATUS_REQUESTED, $outside->refresh()->status);
        Bus::assertDispatchedTimes(ProcessBookingStatusChangedJob::class, 1);
    }

    public function test_portal_holder_cancels_an_approved_booking_without_a_warehouse_and_recovers_the_proof(): void
    {
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_booking_cancellation' => true,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => 'mobile-booking-cancellation-test',
        ]);
        Mail::fake();
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $requester = $this->actor(Role::CLIENTE, $client);
        $holder = $this->actor(Role::CLIENTE, $client);
        $delegate = $this->actor(Role::CLIENTE, $client);
        $delegate->update(['portal_permissions' => ['reports']]);
        $admin = $this->actor(Role::ADMINISTRACION);
        $outsider = $this->actor(Role::CLIENTE, $other);
        $booking = Booking::factory()->for($client)->create([
            'requested_by' => $requester->id, 'status' => Booking::STATUS_APPROVED, 'warehouse_id' => null,
            'approved_by' => $admin->id, 'approved_at' => now(), 'scheduled_date' => '2026-12-30',
            'scheduled_time_from' => '10:00:00', 'scheduled_time_to' => '10:30:00',
            'notes' => 'Información de entrega del titular', 'internal_notes' => 'Nota interna',
            'loading_dock' => 'Muelle reservado', 'pallets_expected' => 6,
        ]);
        $path = '/api/mobile/v1/portal/bookings/'.$booking->id;
        $session = $this->headers($holder);
        $peer = $this->headers($requester);
        $delegated = $this->headers($delegate);
        $foreign = $this->headers($outsider);
        $capability = collect($this->getJson('/api/mobile/v1/me', $session)->assertOk()->json('capabilities'))
            ->firstWhere('key', 'portal.bookings.cancel');
        $this->assertSame(['key' => 'portal.bookings.cancel', 'clientIds' => [(string) $client->id]], $capability);
        $context = $this->getJson($path.'/cancellation-context', $session)->assertOk()
            ->assertJsonPath('warehouseId', null)->assertJsonPath('state', Booking::STATUS_APPROVED)
            ->assertJsonPath('scheduledDate', '2026-12-30')->assertJsonPath('timeFrom', '10:00')->assertJsonPath('timeTo', '10:30')
            ->assertJsonPath('loadingDock', 'Muelle reservado')->assertJsonPath('palletsExpected', 6)
            ->assertJsonMissingPath('notes')->assertJsonMissingPath('internalNotes');
        $this->getJson($path.'/cancellation-context', $delegated)->assertForbidden();
        $this->getJson($path.'/cancellation-context', $foreign)->assertNotFound();
        $this->getJson($path.'/cancellation-context', $this->headers($admin))->assertForbidden();

        $fields = ['booking_code', 'scheduled_date', 'scheduled_time_from', 'scheduled_time_to', 'warehouse_id',
            'loading_dock', 'pallets_expected', 'notes', 'internal_notes', 'approved_by', 'approved_at', 'google_calendar_event_id'];
        $before = $booking->only($fields);
        $key = (string) Str::uuid();
        $input = ['precondition' => $context->json('precondition')];
        $command = $session + ['Idempotency-Key' => $key];
        $receiptPath = $path.'/cancellation-operations/'.$key;
        $this->getJson($receiptPath, $session)->assertNotFound();
        $this->postJson($path.'/cancel', $input, $foreign + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($path.'/cancel', $input, $delegated + ['Idempotency-Key' => $key])->assertForbidden();
        $this->postJson($path.'/cancel', $input + ['reason' => 'Entrada extra'], $command)->assertUnprocessable();
        $this->postJson($path.'/cancel', $input, $session + ['Idempotency-Key' => 'no-valida'])->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_idempotency_key');
        $this->assertDatabaseCount('jobs', 0);
        $proof = $this->postJson($path.'/cancel', $input, $command)->assertOk()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)
            ->assertJsonPath('state', Booking::STATUS_CANCELLED)->assertJsonPath('warehouseId', null)->json();
        $this->assertEquals($before, $booking->refresh()->only($fields));
        $this->assertSame($holder->id, $booking->cancelled_by);
        $this->assertNotNull($booking->cancelled_at);
        $this->assertSame($requester->id, $booking->requested_by);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'booking_cancelled', 'source' => 'mobile', 'auditable_id' => $booking->id,
            'client_id' => $client->id, 'user_id' => $holder->id, 'correlation_id' => $key,
        ]);
        $this->assertDatabaseHas('mobile_portal_booking_cancellation_receipts', [
            'operation_key' => $key, 'client_id' => $client->id, 'actor_id' => $holder->id,
            'booking_id' => $booking->id, 'warehouse_id' => null,
        ]);

        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $session)->assertNoContent();
        $this->getJson($receiptPath, $session)->assertUnauthorized();
        $resumed = $this->headers($holder);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $this->getJson($receiptPath, $peer)->assertNotFound();
        $this->getJson($receiptPath, $foreign)->assertNotFound();
        $this->getJson($receiptPath, $delegated)->assertForbidden();
        $this->postJson($path.'/cancel', $input, $peer + ['Idempotency-Key' => $key])->assertNotFound();
        $this->postJson($path.'/cancel', $input, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($path.'/cancel', ['precondition' => str_repeat('0', 64)], $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/cancel', $input, $resumed + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($path.'/cancellation-context', $resumed)->assertOk()->assertJsonPath('precondition', null);
        $this->assertDatabaseCount('mobile_portal_booking_cancellation_receipts', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'booking_cancelled')->where('source', 'mobile')->count());

        $job = DB::table('jobs')->where('queue', 'mobile-booking-cancellation-test')->sole();
        $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(ProcessBookingStatusChangedJob::class, $payload['data']['commandName']);
        $this->assertSame(0, Artisan::call('queue:work', [
            'connection' => 'database', '--queue' => 'mobile-booking-cancellation-test', '--once' => true, '--tries' => 1, '--sleep' => 0,
        ]));
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $notice = DB::table('notifications')->sole();
        $this->assertSame($requester->id, (int) $notice->notifiable_id);
        $notification = json_decode($notice->data, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(Booking::STATUS_CANCELLED, $notification['status']);
        $this->assertSame(Booking::STATUS_APPROVED, $notification['previous_status']);
        $this->assertDatabaseHas('notification_deliveries', ['type' => 'booking.status_changed', 'channel' => 'database']);
        Mail::assertNothingSent();

        $booking->update(['warehouse_id' => $warehouse->id]);
        $this->getJson($receiptPath, $resumed)->assertOk()->assertExactJson($proof);
        $holder->update(['portal_permissions' => ['reports']]);
        $this->getJson($receiptPath, $resumed)->assertForbidden();
        $holder->update(['portal_permissions' => null, 'client_id' => $other->id]);
        $this->getJson($receiptPath, $resumed)->assertNotFound();
    }

    public function test_portal_cancellation_rechecks_the_slot_and_honors_the_first_web_or_mobile_commit(): void
    {
        config(['mobile.variant' => 'grouped', 'mobile.portal_booking_cancellation' => true]);
        Bus::fake();
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $holder = $this->actor(Role::CLIENTE, $client);
        $fixtures = Booking::factory()->for($client)->for($warehouse)->count(2)->create([
            'requested_by' => $holder->id, 'status' => Booking::STATUS_REQUESTED, 'loading_dock' => 'Muelle anterior',
        ]);
        [$web, $mobile] = $fixtures;
        $session = $this->headers($holder);
        $api = '/api/mobile/v1/portal/bookings/';
        $webPath = $api.$web->id;
        $webKey = (string) Str::uuid();
        $webInput = ['precondition' => $this->getJson($webPath.'/cancellation-context', $session)->assertOk()->json('precondition')];
        $this->actingAs($holder)->delete(route('bookings.destroy', $web))->assertRedirect(route('bookings.index'));
        $this->postJson($webPath.'/cancel', $webInput, $session + ['Idempotency-Key' => $webKey])->assertConflict();
        $this->getJson($webPath.'/cancellation-operations/'.$webKey, $session)->assertNotFound();

        $mobilePath = $api.$mobile->id;
        $key = (string) Str::uuid();
        $command = $session + ['Idempotency-Key' => $key];
        $input = ['precondition' => $this->getJson($mobilePath.'/cancellation-context', $session)->assertOk()->json('precondition')];
        $mobile->update(['loading_dock' => 'Muelle actualizado']);
        $this->postJson($mobilePath.'/cancel', $input, $command)->assertConflict();
        $input['precondition'] = $this->getJson($mobilePath.'/cancellation-context', $session)->assertOk()->json('precondition');
        $proof = $this->postJson($mobilePath.'/cancel', $input, $command)->assertOk()->assertJsonPath('warehouseId', (string) $warehouse->id)->json();
        $this->actingAs($holder)->delete(route('bookings.destroy', $mobile))->assertForbidden();
        $this->getJson($mobilePath.'/cancellation-operations/'.$key, $session)->assertOk()->assertExactJson($proof);
        $this->assertSame('Muelle actualizado', $mobile->refresh()->loading_dock);
        $this->assertSame(Booking::STATUS_CANCELLED, $web->refresh()->status);
        $this->assertSame(Booking::STATUS_CANCELLED, $mobile->status);
        $this->assertDatabaseCount('mobile_portal_booking_cancellation_receipts', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'booking_cancelled')->where('source', 'mobile')->count());
        Bus::assertDispatchedTimes(ProcessBookingStatusChangedJob::class, 2);

        $planned = Booking::factory()->for($client)->create(['requested_by' => $holder->id, 'status' => Booking::STATUS_PLANNED]);
        $this->getJson($api.$planned->id.'/cancellation-context', $session)->assertOk()->assertJsonPath('precondition', null);
        config(['mobile.portal_booking_cancellation' => false]);
        $this->getJson($mobilePath.'/cancellation-operations/'.$key, $session)->assertNotFound();
    }

    public function test_audit_failure_rolls_back_cancellation_job_and_receipt(): void
    {
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_booking_cancellation' => true,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => 'mobile-booking-cancellation-test',
        ]);
        $client = Client::factory()->create(['active' => true]);
        $holder = $this->actor(Role::CLIENTE, $client);
        $booking = Booking::factory()->for($client)->create([
            'requested_by' => $holder->id, 'status' => Booking::STATUS_REQUESTED, 'warehouse_id' => null,
        ]);
        $session = $this->headers($holder);
        $path = '/api/mobile/v1/portal/bookings/'.$booking->id;
        $key = (string) Str::uuid();
        $headers = $session + ['Idempotency-Key' => $key];
        $input = ['precondition' => $this->getJson($path.'/cancellation-context', $session)->assertOk()->json('precondition')];
        $fail = true;
        DB::listen(static function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "audit_logs"') && in_array('booking_cancelled', $query->bindings, true)) {
                throw new RuntimeException('fixture: falló la auditoría de cancelación');
            }
        });

        $this->postJson($path.'/cancel', $input, $headers)->assertInternalServerError();
        $this->assertSame(Booking::STATUS_REQUESTED, $booking->refresh()->status);
        $this->assertNull($booking->cancelled_at);
        $this->assertDatabaseMissing('audit_logs', ['correlation_id' => $key]);
        $this->assertDatabaseMissing('mobile_portal_booking_cancellation_receipts', ['operation_key' => $key]);
        $this->assertDatabaseCount('jobs', 0);
        $this->getJson($path.'/cancellation-operations/'.$key, $session)->assertNotFound();
        $fail = false;

        $this->postJson($path.'/cancel', $input, $headers)->assertOk()->assertJsonPath('state', Booking::STATUS_CANCELLED);
        $this->assertDatabaseCount('mobile_portal_booking_cancellation_receipts', 1);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_portal_owner_submits_a_booking_once_and_recovers_the_original_request(): void
    {
        config(['mobile.variant' => 'grouped', 'mobile.portal_booking_submission' => true]);
        Bus::fake();
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $delegate = $this->actor(Role::CLIENTE, $client);
        $delegate->update(['portal_permissions' => ['reports']]);
        $peer = $this->actor(Role::CLIENTE, $client);
        $other = $this->actor(Role::CLIENTE, Client::factory()->create(['active' => true]));
        $admin = $this->actor(Role::ADMINISTRACION);
        $headers = $this->headers($owner);
        $path = '/api/mobile/v1/portal/bookings';
        $key = (string) Str::uuid();
        $body = [
            'type' => Booking::TYPE_ENTRY, 'scheduledDate' => '2027-01-05',
            'carrierName' => 'Transporte ficticio', 'notes' => 'Solicitud sintética de entrada',
        ];
        $writeHeaders = $headers + ['Idempotency-Key' => $key];
        $read = $path.'/operations/'.$key;
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => 'portal.bookings.submit', 'clientIds' => [(string) $client->id]]);
        $this->postJson($path, $body, $headers)->assertUnprocessable();
        $this->postJson($path, ['scheduledDate' => '05/01/2027'] + $body, $writeHeaders)->assertUnprocessable();
        $this->postJson($path, ['carrierName' => '  '] + $body, $writeHeaders)->assertUnprocessable();
        $this->postJson($path, $body + ['warehouseId' => '11'], $writeHeaders)->assertUnprocessable();
        $this->postJson($path, $body, $this->headers($delegate) + ['Idempotency-Key' => $key])->assertForbidden();
        $this->postJson($path, $body, $this->headers($admin) + ['Idempotency-Key' => $key])->assertForbidden();
        $this->getJson($read, $headers)->assertNotFound();
        $this->assertDatabaseCount('mobile_portal_booking_submission_receipts', 0);
        $this->assertDatabaseCount('bookings', 0);

        $proof = $this->postJson($path, $body, $writeHeaders)->assertCreated()
            ->assertJsonPath('clientId', (string) $client->id)->assertJsonPath('state', Booking::STATUS_REQUESTED)
            ->assertJsonPath('scheduledDate', '2027-01-05')->assertJsonPath('type', Booking::TYPE_ENTRY)
            ->assertJsonMissingPath('carrierName')->assertJsonMissingPath('notes')->json();
        $booking = Booking::query()->sole();
        $this->assertSame((string) $booking->id, $proof['bookingId']);
        $this->assertSame($booking->referenceCode(), $proof['reference']);
        $this->assertSame($owner->id, $booking->requested_by);
        $this->assertSame($body['carrierName'], $booking->carrier_name);
        $this->assertSame($body['notes'], $booking->notes);
        $this->assertNull($booking->warehouse_id);
        $this->assertNull($booking->approved_at);
        $this->assertNull($booking->google_calendar_event_id);
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $headers)->assertNoContent();

        $recovery = $this->headers($owner);
        $this->getJson($read, $recovery)->assertOk()->assertExactJson($proof);
        $this->getJson($read, $this->headers($peer))->assertNotFound();
        $this->getJson($read, $this->headers($other))->assertNotFound();
        $this->postJson($path, $body, $recovery + ['Idempotency-Key' => $key])->assertCreated()->assertExactJson($proof);
        $this->postJson($path, ['notes' => 'Otros datos'] + $body, $recovery + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('mobile_portal_booking_submission_receipts', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
        Bus::assertDispatchedTimes(\App\Jobs\ProcessBookingSubmittedNotificationsJob::class, 1);
    }


    public function test_admin_assigns_an_unplaced_client_booking_and_can_then_approve_it(): void
    {
        config(['mobile.variant' => 'grouped', 'mobile.booking_planning' => true, 'mobile.booking_approval' => true]);
        Bus::fake();
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $otherWarehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $otherClient = Client::factory()->create(['active' => true]);
        $requester = $this->actor(Role::CLIENTE, $client);
        $otherRequester = $this->actor(Role::CLIENTE, $otherClient);
        $admin = $this->actor(Role::ADMINISTRACION);
        $worker = $this->actor(Role::ALMACEN);
        foreach ([$admin, $worker] as $actor) {
            OperationalTaskScope::query()->create([
                'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
        }
        $booking = Booking::factory()->for($client)->create([
            'requested_by' => $requester->id, 'warehouse_id' => null, 'status' => Booking::STATUS_REQUESTED,
            'scheduled_date' => '2027-01-05', 'scheduled_time_from' => null, 'scheduled_time_to' => null,
            'notes' => 'Nota previa del titular',
        ]);
        $outOfScope = Booking::factory()->for($otherClient)->create([
            'requested_by' => $otherRequester->id, 'warehouse_id' => null, 'status' => Booking::STATUS_REQUESTED,
        ]);
        $headers = $this->headers($admin);
        $base = '/api/mobile/v1/bookings';
        $path = $base.'/'.$booking->id;
        $queue = $base.'/planning-queue?clientId='.$client->id;
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'bookings.plan']);
        $this->getJson($queue, $this->headers($worker))->assertForbidden();
        $this->getJson($base.'/planning-queue?clientId='.$otherClient->id, $headers)->assertNotFound();
        $this->getJson($base.'/planning-warehouses?clientId='.$client->id, $headers)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $warehouse->id);
        $precondition = $this->getJson($queue, $headers)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.bookingId', (string) $booking->id)->assertJsonPath('items.0.warehouseId', null)
            ->json('items.0.precondition');
        $this->getJson($path.'/approval-context', $headers)->assertNotFound();
        $key = (string) Str::uuid();
        $body = [
            'warehouseId' => (string) $warehouse->id, 'precondition' => $precondition, 'reason' => 'Franja convenida',
            'timeFrom' => '08:00', 'timeTo' => '09:00', 'loadingDock' => 'Muelle sintético', 'palletsExpected' => 6,
        ];
        $writeHeaders = $headers + ['Idempotency-Key' => $key];
        $this->postJson($path.'/plan', ['timeTo' => '07:00'] + $body, $writeHeaders)->assertUnprocessable();
        $this->postJson($path.'/plan', ['warehouseId' => (string) $otherWarehouse->id] + $body, $writeHeaders)->assertNotFound();
        $this->postJson($base.'/'.$outOfScope->id.'/plan', $body, $writeHeaders)->assertNotFound();
        $this->postJson($path.'/plan', ['precondition' => str_repeat('0', 64)] + $body, $writeHeaders)->assertConflict();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $proof = $this->postJson($path.'/plan', $body, $writeHeaders)->assertOk()
            ->assertJsonPath('warehouseId', (string) $warehouse->id)->assertJsonPath('timeFrom', '08:00')
            ->assertJsonPath('state', Booking::STATUS_REQUESTED)->assertJsonPath('palletsExpected', 6)->json();
        $this->assertSame('Nota previa del titular', $booking->refresh()->notes);
        $this->assertSame('2027-01-05', $booking->scheduled_date->toDateString());
        $this->assertNull($booking->approved_at);
        $this->assertNull($booking->google_calendar_event_id);
        $this->assertNull($outOfScope->refresh()->warehouse_id);
        Bus::assertNotDispatched(ProcessBookingStatusChangedJob::class);

        $resumed = $this->headers($admin);
        $this->getJson($path.'/planning-operations/'.$key, $resumed)->assertOk()->assertExactJson($proof);
        $this->postJson($path.'/plan', $body, $resumed + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($proof);
        $this->postJson($path.'/plan', ['reason' => 'Otro motivo'] + $body, $resumed + ['Idempotency-Key' => $key])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($queue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $next = $this->getJson($path.'/approval-context', $resumed)->assertOk()->assertJsonPath('loadingDock', 'Muelle sintético')
            ->json('precondition');
        $this->postJson($path.'/approve', ['precondition' => $next], $resumed + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('state', Booking::STATUS_APPROVED);
        $this->getJson($path.'/planning-operations/'.$key, $resumed)->assertOk()->assertExactJson($proof);
        Bus::assertDispatchedTimes(ProcessBookingStatusChangedJob::class, 1);
    }


    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client?->id]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
