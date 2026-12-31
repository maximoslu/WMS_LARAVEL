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
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\MobileAgendaBlindFixture;
use Tests\Support\MobileBookingApprovalAuditException;
use Tests\Support\MobileBookingApprovalFixture;
use Tests\Support\MobileBookingPlanningFixture;
use Tests\Support\MobileBookingSubmissionFixture;
use Tests\Support\MobilePortalBookingNoticesFixture;
use Tests\TestCase;

final class MobileBookingApprovalFixtureTest extends TestCase
{
    public static function bookingDecisions(): array
    {
        return ['approval' => [false], 'rejection' => [true]];
    }

    #[DataProvider('bookingDecisions')]
    public function test_decision_preserves_the_booking_and_delivers_one_notification_from_its_own_queue(bool $rejection): void
    {
        $cohort = $rejection ? 'RL31DEC52B1' : 'RL31DEC45B1';
        $state = $rejection ? Booking::STATUS_REJECTED : Booking::STATUS_APPROVED;
        $action = $rejection ? 'reject' : 'approve';
        $route = $rejection ? 'rejection' : 'approval';
        $metric = $rejection ? 'bookingRejection' : 'bookingApproval';
        [$admin, $warehouse] = $this->prepareAgenda();
        $fixture = new MobileBookingApprovalFixture($cohort, $rejection ? 'rejection' : 'approval');
        config([
            'mobile.variant' => 'grouped', 'mobile.booking_'.$route => true, 'google-calendar.enabled' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $agenda = new MobileAgendaBlindFixture($cohort);
        $manifest = $fixture->seedWithAgenda($agenda)['bookingApproval'];
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(17, $agenda->audit()['units']);
        $proof = $manifest['baseline'];
        $this->assertSame(Booking::STATUS_REQUESTED, $fixture->audit($proof, false)[$metric.'State']);
        $adminHeaders = $this->headers($admin);
        $recoveryHeaders = $this->headers($admin);
        $warehouseHeaders = $this->headers($warehouse);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $queue = '/api/mobile/v1/bookings/';
        $path = $queue.$manifest['bookingId'];
        $foreign = $queue.$manifest['otherBookingId'];
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'bookings.'.$action]);
        $this->getJson($path, $owner)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED]);
        $this->getJson($foreign.'/'.$route.'-context', $adminHeaders)->assertNotFound();
        $this->getJson($path.'/'.$route.'-context', $warehouseHeaders)->assertForbidden();
        $this->getJson($foreign, $owner)->assertNotFound();
        $context = $this->getJson($path.'/'.$route.'-context', $adminHeaders)->assertOk()
            ->assertJsonPath('bookingId', $manifest['bookingId'])->assertJsonPath('reference', $manifest['reference'])
            ->assertJsonPath('clientId', $manifest['clientId'])->assertJsonPath('warehouseId', $manifest['warehouseId'])
            ->assertJsonPath('scheduledDate', $manifest['scheduledDate'])->assertJsonPath('timeFrom', $manifest['timeFrom'])
            ->assertJsonPath('timeTo', $manifest['timeTo'])->assertJsonPath('loadingDock', $manifest['loadingDock'])
            ->assertJsonPath('palletsExpected', $manifest['pallets'])->json();
        $key = (string) Str::uuid();
        $body = $rejection ? ['reason' => $manifest['reason']] : [];
        $this->postJson($path.'/'.$action, $body + ['precondition' => str_repeat('0', 64)],
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertDatabaseCount('jobs', 0);
        $receipt = $this->postJson($path.'/'.$action, $body + ['precondition' => $context['precondition']],
            $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $operation = '/'.$route.'-operations/'.$key;
        $this->getJson($path.$operation, $recoveryHeaders)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('bookingId', $manifest['bookingId'])->assertJsonPath('state', $state)
            ->assertJsonMissingPath('reason');
        $this->getJson($path.$operation, $warehouseHeaders)->assertForbidden();
        $this->getJson($foreign.$operation, $recoveryHeaders)->assertNotFound();
        $portal = $this->getJson($path, $owner)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[$state])
            ->assertJsonPath('scheduledDate', $manifest['scheduledDate'])->assertJsonPath('timeFrom', $manifest['timeFrom'])
            ->assertJsonPath('timeTo', $manifest['timeTo'])->assertJsonPath('loadingDock', $manifest['loadingDock'])
            ->assertJsonPath('palletsExpected', $manifest['pallets']);
        if ($rejection) {
            $portal->assertDontSee($manifest['reason']);
        }
        $this->getJson($foreign, $otherOwner)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED]);
        $this->assertDatabaseHas('jobs', ['queue' => $fixture->queueName(), 'attempts' => 0]);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);

        $this->assertSame([$metric.'JobsProcessed' => 1], $fixture->deliverDecision());
        $this->assertSame([
            $metric.'State' => $state, $metric.'ControlState' => Booking::STATUS_REQUESTED,
            $metric.'Events' => 1, $metric.'Receipts' => 1, $metric.'DatabaseNotifications' => 1,
            $metric.'ExternalDeliveries' => 0, $metric.'CalendarSyncs' => 0, $metric.'NewStockMovements' => 0,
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
            $metric.'BookingsCancelled' => 2, $metric.'ScopesRetired' => 1,
            $metric.'AccountsRetired' => 2, $metric.'ClientsArchived' => 2,
        ], $fixture->close());
        $this->assertSame(0, $agenda->audit()['inventoryMovementsAfterSeed']);
        $this->assertSame(2, $agenda->close()['scopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('goods_dispatches', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_owner_cancels_the_warehouse_free_request_and_only_recovers_own_proof(): void
    {
        [$admin] = $this->prepareAgenda();
        $cohort = 'RL31DEC53B1';
        $fixture = new MobileBookingApprovalFixture($cohort, 'cancellation');
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_booking_cancellation' => true, 'google-calendar.enabled' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $agenda = new MobileAgendaBlindFixture($cohort);
        $manifest = $fixture->seedWithAgenda($agenda)['bookingApproval'];
        $this->assertDatabaseCount('jobs', 0);
        $this->assertNull($manifest['warehouseId']);
        $proof = $manifest['baseline'];
        $this->assertSame(Booking::STATUS_REQUESTED, $fixture->audit($proof, false)['bookingCancellationState']);
        $owner = User::query()->where('email', $manifest['ownerLogin'])->sole();
        $ownerHeaders = $this->headers($owner);
        $other = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $peer = $this->headers(User::query()->where('email', $manifest['peerOwnerLogin'])->sole());
        $delegate = $this->headers(User::query()->where('email', $manifest['delegateLogin'])->sole());
        $bookings = '/api/mobile/v1/bookings/';
        $path = '/api/mobile/v1/portal/bookings/'.$manifest['bookingId'];
        $foreign = '/api/mobile/v1/portal/bookings/'.$manifest['otherBookingId'];
        $this->getJson('/api/mobile/v1/me', $ownerHeaders)->assertOk()->assertJsonFragment(['key' => 'portal.bookings.cancel']);
        $this->getJson('/api/mobile/v1/me', $delegate)->assertOk()->assertJsonMissing(['key' => 'portal.bookings.cancel']);
        $this->getJson($bookings.$manifest['bookingId'], $peer)->assertOk()->assertJsonPath('warehouseName', null);
        $this->getJson($bookings.$manifest['bookingId'], $delegate)->assertForbidden();
        $this->getJson($path.'/cancellation-context', $this->headers($admin))->assertForbidden();
        $this->getJson($path.'/cancellation-context', $delegate)->assertForbidden();
        $this->getJson($foreign.'/cancellation-context', $ownerHeaders)->assertNotFound();
        $context = $this->getJson($path.'/cancellation-context', $ownerHeaders)->assertOk()
            ->assertJsonPath('state', Booking::STATUS_REQUESTED)->assertJsonPath('warehouseId', null)
            ->assertJsonPath('bookingId', $manifest['bookingId'])->assertJsonPath('reference', $manifest['reference'])
            ->assertJsonPath('clientId', $manifest['clientId'])->assertJsonPath('scheduledDate', $manifest['scheduledDate'])
            ->assertJsonPath('timeFrom', $manifest['timeFrom'])->assertJsonPath('timeTo', $manifest['timeTo'])
            ->assertJsonPath('palletsExpected', $manifest['pallets'])->assertJsonPath('loadingDock', $manifest['loadingDock'])->json();
        $key = (string) Str::uuid();
        $receiptPath = $path.'/cancellation-operations/'.$key;
        $this->getJson($receiptPath, $ownerHeaders)->assertNotFound();
        $this->postJson($path.'/cancel', ['precondition' => str_repeat('0', 64)], $ownerHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertDatabaseCount('jobs', 0);
        $receipt = $this->postJson($path.'/cancel', ['precondition' => $context['precondition']],
            $ownerHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $ownerHeaders)->assertNoContent();
        $recovered = $this->headers($owner);
        $this->getJson($receiptPath, $recovered)->assertOk()->assertExactJson($receipt)
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)
            ->assertJsonPath('warehouseId', null)->assertJsonPath('state', Booking::STATUS_CANCELLED);
        $this->getJson($receiptPath, $peer)->assertNotFound();
        $this->getJson($receiptPath, $other)->assertNotFound();
        $this->getJson($receiptPath, $delegate)->assertForbidden();
        $this->getJson($path.'/cancellation-context', $recovered)->assertOk()->assertJsonPath('precondition', null);
        $this->getJson($bookings.$manifest['bookingId'], $recovered)->assertOk()->assertJsonPath('warehouseName', null)
            ->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_CANCELLED]);
        $this->getJson($bookings.$manifest['otherBookingId'], $other)->assertOk()
            ->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED]);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('mobile_portal_booking_cancellation_receipts', 1);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertSame(['bookingCancellationJobsProcessed' => 1], $fixture->deliverDecision());
        $audit = $fixture->audit($proof, true);
        $this->assertSame(1, $audit['bookingCancellationReceipts']);
        $this->assertSame(1, $audit['bookingCancellationDatabaseNotifications']);
        $this->assertSame(0, $audit['bookingCancellationExternalDeliveries']);
        $this->assertSame(0, $audit['bookingCancellationNewStockMovements']);
        $this->assertSame([
            'bookingCancellationBookingsCancelled' => 2, 'bookingCancellationScopesRetired' => 0,
            'bookingCancellationAccountsRetired' => 4, 'bookingCancellationClientsArchived' => 2,
        ], $fixture->close());
        $this->assertDatabaseHas('bookings', ['id' => $manifest['bookingId'], 'cancelled_by' => $owner->id]);
        $this->assertSame(0, $agenda->audit()['inventoryMovementsAfterSeed']);
        $this->assertSame(2, $agenda->close()['scopesRetired']);
        Mail::assertNothingOutgoing();
    }

    public function test_submits_one_request_as_the_owner_and_leaves_one_canonical_job_pending(): void
    {
        $this->prepareAgenda();
        $cohort = 'RL31DEC57B1';
        $fixture = new MobileBookingSubmissionFixture($cohort);
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_booking_submission' => true, 'google-calendar.enabled' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $agenda = new MobileAgendaBlindFixture($cohort);
        $manifest = $fixture->seedWithAgenda($agenda)['bookingSubmission'];
        $baseline = $manifest['baseline'];
        $date = $manifest['scheduledDate'];
        $this->assertSame(0, $fixture->audit($baseline, $date, false)['bookingSubmissionJobsPending']);
        $owner = User::query()->where('email', $manifest['ownerLogin'])->sole();
        $original = $this->headers($owner);
        $other = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $delegate = $this->headers(User::query()->where('email', $manifest['delegateLogin'])->sole());
        $peer = $this->headers(User::query()->where('email', $manifest['peerOwnerLogin'])->sole());
        $path = '/api/mobile/v1/portal/bookings';
        $agendaPath = '/api/mobile/v1/bookings';
        $this->getJson('/api/mobile/v1/me', $original)->assertOk()->assertJsonFragment(['key' => 'portal.bookings.submit']);
        $this->getJson($agendaPath, $original)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($agendaPath, $other)->assertOk()->assertJsonCount(0, 'items');
        $key = (string) Str::uuid();
        $operation = $path.'/operations/'.$key;
        $body = ['type' => $manifest['type'], 'scheduledDate' => $date, 'carrierName' => $manifest['carrierName'], 'notes' => $manifest['notes']];
        $this->getJson($operation, $original)->assertNotFound();
        $this->postJson($path, $body, $delegate + ['Idempotency-Key' => $key])->assertForbidden();
        $this->assertDatabaseCount('jobs', 0);
        $receipt = $this->postJson($path, $body, $original + ['Idempotency-Key' => $key])->assertCreated()
            ->assertJsonPath('clientId', $manifest['clientId'])->assertJsonPath('type', Booking::TYPE_ENTRY)
            ->assertJsonPath('state', Booking::STATUS_REQUESTED)->assertJsonPath('scheduledDate', $date)->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $original)->assertNoContent();
        $recovered = $this->headers($owner);
        $this->getJson($operation, $recovered)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key);
        $this->getJson($operation, $peer)->assertNotFound();
        $this->getJson($operation, $other)->assertNotFound();
        $this->getJson($operation, $delegate)->assertForbidden();
        $booking = $agendaPath.'/'.$receipt['bookingId'];
        $this->getJson($booking, $recovered)->assertOk()->assertJsonPath('reference', $receipt['reference'])
            ->assertJsonPath('scheduledDate', $date)->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED])
            ->assertJsonPath('warehouseName', null)->assertJsonPath('timeFrom', null)->assertJsonPath('timeTo', null)
            ->assertJsonPath('palletsExpected', null)->assertJsonPath('loadingDock', null);
        $this->getJson($booking, $peer)->assertOk();
        $this->getJson($booking, $other)->assertNotFound();
        $this->getJson($agendaPath, $other)->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame([
            'bookingSubmissionState' => Booking::STATUS_REQUESTED, 'bookingSubmissionEvents' => 1, 'bookingSubmissionReceipts' => 1,
            'bookingSubmissionJobsPending' => 1, 'bookingSubmissionDeliveries' => 0, 'bookingSubmissionCalendarSyncs' => 0,
            'bookingSubmissionNewStockMovements' => 0,
        ], $fixture->audit($baseline, $date, true));
        $this->assertSame(4, $fixture->close()['bookingSubmissionAccountsRetired']);
        $this->assertDatabaseHas('jobs', ['queue' => $fixture->queueName(), 'attempts' => 0, 'reserved_at' => null]);
        $this->assertDatabaseHas('bookings', ['id' => $receipt['bookingId'], 'status' => Booking::STATUS_REQUESTED]);
        $this->assertSame(0, $agenda->audit()['inventoryMovementsAfterSeed']);
        $this->assertSame(2, $agenda->close()['scopesRetired']);
        Mail::assertNothingOutgoing();
    }

    public function test_planning_assigns_only_the_scoped_slot_and_preserves_a_requested_booking(): void
    {
        [$admin, $operator] = $this->prepareAgenda();
        $cohort = 'RL31DEC59B1';
        $fixture = new MobileBookingPlanningFixture($cohort);
        config([
            'mobile.variant' => 'grouped', 'mobile.booking_planning' => true, 'google-calendar.enabled' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $agenda = new MobileAgendaBlindFixture($cohort);
        $manifest = $fixture->seedWithAgenda($agenda)['bookingPlanning'];
        $baseline = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($baseline, false)['bookingPlanningReceipts']);
        $original = $this->headers($admin);
        $worker = $this->headers($operator);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $other = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $base = '/api/mobile/v1/bookings';
        $path = $base.'/'.$manifest['bookingId'];
        $foreign = $base.'/'.$manifest['otherBookingId'];
        $query = '?clientId='.$manifest['clientId'];
        $queue = $base.'/planning-queue'.$query;
        $locations = $base.'/planning-warehouses'.$query;
        $this->getJson('/api/mobile/v1/me', $original)->assertOk()->assertJsonFragment(['key' => 'bookings.plan']);
        $this->getJson($queue, $worker)->assertForbidden();
        $this->getJson($base.'/planning-queue?clientId='.$manifest['otherClientId'], $original)->assertNotFound();
        $this->getJson($locations, $original)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['warehouseId'])->assertJsonPath('items.0.name', $manifest['warehouseName'])
            ->assertJsonPath('items.0.code', $manifest['warehouseCode']);
        $this->getJson($path, $owner)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED])
            ->assertJsonPath('warehouseName', null)->assertJsonPath('timeFrom', null)->assertJsonPath('palletsExpected', null);
        $item = $this->getJson($queue, $original)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.bookingId', $manifest['bookingId'])->assertJsonPath('items.0.reference', $manifest['reference'])
            ->assertJsonPath('items.0.warehouseId', null)->assertJsonPath('items.0.scheduledDate', $manifest['scheduledDate'])
            ->assertJsonPath('items.0.timeFrom', null)->assertJsonPath('items.0.loadingDock', null)->json('items.0');
        $key = (string) Str::uuid();
        $operation = '/planning-operations/'.$key;
        $body = ['precondition' => $item['precondition']] + array_intersect_key($manifest, array_flip([
            'warehouseId', 'timeFrom', 'timeTo', 'loadingDock', 'palletsExpected', 'reason',
        ]));
        $this->getJson($path.$operation, $original)->assertNotFound();
        $this->postJson($path.'/plan', array_replace($body, ['warehouseId' => $manifest['unscopedWarehouseId']]),
            $original + ['Idempotency-Key' => $key])->assertNotFound();
        $this->assertSame(0, $fixture->audit($baseline, false)['bookingPlanningReceipts']);
        $receipt = $this->postJson($path.'/plan', $body, $original + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $original)->assertNoContent();
        $recovered = $this->headers($admin);
        $this->getJson($path.$operation, $recovered)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('state', Booking::STATUS_REQUESTED)
            ->assertJsonPath('warehouseId', $manifest['warehouseId'])->assertJsonMissingPath('reason');
        $this->getJson($path.$operation, $owner)->assertForbidden();
        $this->getJson($path.$operation, $worker)->assertForbidden();
        $this->getJson($foreign.$operation, $recovered)->assertNotFound();
        $this->getJson($queue, $recovered)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($path, $owner)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED])
            ->assertJsonPath('warehouseName', $manifest['warehouseName'])->assertJsonPath('scheduledDate', $manifest['scheduledDate'])
            ->assertJsonPath('timeFrom', $manifest['timeFrom'])->assertJsonPath('timeTo', $manifest['timeTo'])
            ->assertJsonPath('loadingDock', $manifest['loadingDock'])->assertJsonPath('palletsExpected', $manifest['palletsExpected'])
            ->assertDontSee($manifest['reason']);
        $this->getJson($foreign, $other)->assertOk()->assertJsonPath('statusLabel', Booking::statusOptions()[Booking::STATUS_REQUESTED])
            ->assertJsonPath('warehouseName', null)->assertJsonPath('timeFrom', null)->assertJsonPath('palletsExpected', null);
        $this->assertSame([
            'bookingPlanningState' => Booking::STATUS_REQUESTED, 'bookingPlanningControlState' => Booking::STATUS_REQUESTED,
            'bookingPlanningEvents' => 1, 'bookingPlanningReceipts' => 1, 'bookingPlanningDeliveries' => 0,
            'bookingPlanningCalendarSyncs' => 0, 'bookingPlanningNewStockMovements' => 0,
        ], $fixture->audit($baseline, true));
        $this->assertSame(1, $fixture->close()['bookingPlanningScopesRetired']);
        $this->assertDatabaseHas('bookings', [
            'id' => $manifest['bookingId'], 'notes' => $manifest['notes'], 'status' => Booking::STATUS_REQUESTED,
        ]);
        $this->assertSame(0, $agenda->audit()['inventoryMovementsAfterSeed']);
        $this->assertSame(2, $agenda->close()['scopesRetired']);
        Mail::assertNothingOutgoing();
    }

    public function test_booking_notices_cohort_marks_only_one_canonical_notice_and_archives_the_synthetic_accounts(): void
    {
        $this->prepareAgenda();
        $fixture = new MobilePortalBookingNoticesFixture('RL31DEC80A001');
        config([
            'app.url' => 'https://agenda.mobile-lab.test',
            'mobile.variant' => 'grouped', 'mobile.portal_booking_notices_read' => true, 'google-calendar.enabled' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        URL::forceRootUrl(config('app.url'));
        URL::forceScheme('https');

        $manifest = $fixture->seed();
        $baseline = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($baseline, false)['bookingNoticesMarked']);
        $headers = [];
        foreach (['ownerLogin', 'peerOwnerLogin', 'otherOwnerLogin', 'delegateLogin'] as $login) {
            $headers[$login] = $this->headers(User::query()->where('email', $manifest[$login])->sole());
        }
        $folder = '/api/mobile/v1/portal/booking-notices';
        $route = $folder.'/'.$manifest['noticeId'].'/read';
        $mark = fn (array $header) => $this->call('POST', $route, [], [], [],
            $this->transformHeadersToServerVars($header + ['Content-Type' => 'application/json', 'Accept' => 'application/json']), '{}');

        $this->getJson($folder.'?unread=1', $headers['ownerLogin'])->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['noticeId'])->assertJsonPath('items.0.reference', $manifest['reference'])
            ->assertJsonPath('items.0.status', Booking::STATUS_APPROVED)->assertJsonMissingPath('items.0.url');
        $this->getJson('/api/mobile/v1/bookings/'.$manifest['bookingId'], $headers['peerOwnerLogin'])
            ->assertOk()->assertJsonPath('statusLabel', $manifest['statusLabel']);
        $this->getJson($folder, $headers['otherOwnerLogin'])->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $manifest['otherNoticeId']);
        $this->getJson($folder, $headers['delegateLogin'])->assertForbidden();
        $mark($headers['peerOwnerLogin'])->assertNotFound();
        $mark($headers['otherOwnerLogin'])->assertNotFound();
        $mark($headers['delegateLogin'])->assertForbidden();

        $this->travel(2)->seconds();
        $receipt = $mark($headers['ownerLogin'])->assertOk()->assertJsonPath('bookingId', $manifest['bookingId'])->json();
        $this->travel(2)->seconds();
        $mark($headers['ownerLogin'])->assertOk()->assertExactJson($receipt);
        $this->getJson($folder.'?unread=1', $headers['ownerLogin'])->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame([
            'bookingNoticesMarked' => 1, 'bookingNoticesSentDuringReading' => 0,
            'bookingNoticesDatabasePrepared' => 2, 'bookingNoticesMovements' => 0, 'bookingNoticesJobs' => 0,
        ], $fixture->audit($baseline, true));

        $this->assertSame(['retiredAccounts' => 4, 'retiredClients' => 2, 'retiredWarehouses' => 2], $fixture->close());
        $this->assertDatabaseHas('bookings', ['id' => $manifest['bookingId'], 'status' => Booking::STATUS_APPROVED]);
        $this->assertDatabaseHas('bookings', ['id' => $manifest['otherBookingId'], 'status' => Booking::STATUS_APPROVED]);
        $this->assertDatabaseCount('notifications', 2);
        $this->getJson($folder, $headers['ownerLogin'])->assertUnauthorized();
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    private function prepareAgenda(): array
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
        foreach (['aurora' => 'N90101', 'brisa' => 'N90102'] as $name => $code) {
            $client = Client::factory()->create(['code' => 'MOB-'.strtoupper($name), 'active' => true]);
            Warehouse::factory()->for($client)->create(['code' => $code, 'active' => true]);
            $this->actor($name, Role::CLIENTE, $client);
        }
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $warehouse = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);

        return [$admin, $warehouse];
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
