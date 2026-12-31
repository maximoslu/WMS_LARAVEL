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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\MobileReturnReintegrationStockFixture;
use Tests\Support\MobileSupervisorReturnAuthorizationAuditException;
use Tests\Support\MobileSupervisorReturnAuthorizationFixture;
use Tests\TestCase;

final class MobileSupervisorReturnAuthorizationFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorizes_one_portal_request_without_receiving_or_moving_stock(): void
    {
        Queue::fake();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_authorization' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $warehouse = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileSupervisorReturnAuthorizationFixture('RL31DEC42B1');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame('requested', $fixture->audit($proof, false)['supervisorReturnAuthorizationState']);
        $adminHeaders = $this->headers($admin);
        $newSession = $this->headers($admin);
        $warehouseHeaders = $this->headers($warehouse);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/returns';
        $queue = $root.'/authorization-queue';
        $path = $root.'/'.$manifest['returnId'];
        $control = $root.'/'.$manifest['otherReturnId'];
        $portal = '/api/mobile/v1/portal/returns/'.$manifest['returnId'];
        $scope = ['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']];
        $scopedQueue = $queue.'?'.http_build_query($scope);
        $caps = $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->json('capabilities');
        $scopes = collect($caps)->firstWhere('key', 'returns.authorize')['scopes'];
        $this->assertCount(1, $scopes);
        $this->assertSame($scope, array_intersect_key($scopes[0], $scope));
        $this->getJson($queue, $warehouseHeaders)->assertForbidden();
        $this->getJson($portal, $owner)->assertOk()->assertJsonPath('summary.state', 'requested');
        $this->getJson($portal, $otherOwner)->assertNotFound();
        $this->getJson($queue, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonMissing(['caseId' => $manifest['otherReturnId']]);
        $item = $this->getJson($scopedQueue, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.reference', $manifest['reference'])
            ->assertJsonPath('items.0.dispatchReference', $manifest['dispatchReference'])
            ->assertJsonPath('items.0.expectedUnits', 3)->assertJsonPath('items.0.requiresClientDecision', false)->json('items.0');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $item['precondition']);

        $key = (string) Str::uuid();
        $body = ['precondition' => $item['precondition'], 'reason' => $manifest['reason'], 'requiresClientDecision' => true];
        $this->postJson($control.'/authorize', $body, $adminHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($path.'/authorize', $body, $warehouseHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson($path.'/authorize', array_replace($body, ['precondition' => str_repeat('0', 64)]),
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertSame(0, $fixture->audit($proof, false)['supervisorReturnAuthorizationReceipts']);
        $receipt = $this->postJson($path.'/authorize', $body, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $suffix = '/authorization-operations/'.$key;
        $this->getJson($path.$suffix, $newSession)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])
            ->assertJsonPath('state', 'authorized')->assertJsonPath('requiresClientDecision', true)->assertJsonMissingPath('reason');
        $this->getJson($control.$suffix, $newSession)->assertNotFound();
        $this->getJson($path.$suffix, $warehouseHeaders)->assertForbidden();
        $this->postJson($path.'/authorize', $body, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($receipt);
        $this->postJson($path.'/authorize', array_replace($body, ['reason' => 'Otro motivo sintético']),
            $newSession + ['Idempotency-Key' => $key])->assertConflict();
        $this->getJson($scopedQueue, $newSession)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($portal, $owner)->assertOk()->assertJsonPath('summary.state', 'authorized')
            ->assertJsonPath('arrivedAt', null)->assertJsonPath('lines.0.expectedUnits', 3)->assertJsonPath('lines.0.receivedUnits', null)
            ->assertDontSee($manifest['reason']);

        $this->assertSame([
            'supervisorReturnAuthorizationState' => 'authorized',
            'supervisorReturnAuthorizationUnits' => 3, 'supervisorReturnAuthorizationEvents' => 1,
            'supervisorReturnAuthorizationReceipts' => 1, 'supervisorReturnAuthorizationNewStockMovements' => 0,
            'supervisorReturnAuthorizationGoodsReceipts' => 0, 'supervisorReturnAuthorizationRequiresClientDecision' => true,
        ], $fixture->audit($proof, true));
        $foreign = DB::table('return_cases')->where('public_id', $manifest['otherReturnId']);
        $foreign->update(['requires_client_decision' => true]);
        try {
            $fixture->audit($proof, true);
            $this->fail('El auditor debe rechazar cambios de la devolución de control.');
        } catch (MobileSupervisorReturnAuthorizationAuditException $exception) {
            $this->assertContains('returns', $exception->failedChecks);
            $this->assertContains('other.estado', $exception->failedChecks);
        }
        $foreign->update(['requires_client_decision' => false]);

        $archive = $fixture->close();
        $this->assertSame(2, $archive['supervisorReturnAuthorizationClientsArchived']);
        $this->assertSame(4, $archive['supervisorReturnAuthorizationAccountsRetired']);
        $this->assertSame(3, $archive['supervisorReturnAuthorizationScopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_declines_one_unreceived_request_and_recovers_its_receipt_after_signing_in_again(): void
    {
        Queue::fake();
        Mail::fake();
        Http::preventStrayRequests();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_decline' => true, 'mobile.return_authorization' => false,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $operator = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileSupervisorReturnAuthorizationFixture('RL31DEC56B1234', action: 'decline');
        $manifest = $fixture->seed();
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        $proof = $manifest['baseline'];
        $this->assertSame('requested', $fixture->audit($proof, false)['returnDeclineState']);
        $adminHeaders = $this->headers($admin);
        $operatorHeaders = $this->headers($operator);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/returns';
        $queue = $root.'/decline-queue';
        $path = $root.'/'.$manifest['returnId'];
        $outside = $root.'/'.$manifest['otherReturnId'];
        $portal = '/api/mobile/v1/portal/returns/';
        $scope = ['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']];
        $scopedQueue = $queue.'?'.http_build_query($scope);
        $foreignQueue = $queue.'?'.http_build_query(['clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId']]);
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.decline']);
        $this->getJson($queue, $operatorHeaders)->assertForbidden();
        $this->getJson($foreignQueue, $adminHeaders)->assertNotFound();
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'requested');
        $item = $this->getJson($scopedQueue, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.reference', $manifest['reference'])
            ->assertJsonPath('items.0.dispatchReference', $manifest['dispatchReference'])
            ->assertJsonPath('items.0.expectedUnits', $manifest['units'])->assertJsonPath('items.0.lineCount', $manifest['lineCount'])->json('items.0');
        $key = (string) Str::uuid();
        $body = ['precondition' => $item['precondition'], 'reason' => $manifest['reason']];
        $receiptPath = '/decline-operations/'.$key;
        $this->getJson($path.$receiptPath, $adminHeaders)->assertNotFound();
        $receipt = $this->postJson($path.'/decline', $body, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $adminHeaders)->assertNoContent();
        $resumed = $this->headers($admin);
        $this->getJson($path.$receiptPath, $resumed)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])
            ->assertJsonPath('state', 'declined')->assertJsonMissingPath('reason');
        $this->getJson($outside.$receiptPath, $resumed)->assertNotFound();
        $this->getJson($path.$receiptPath, $operatorHeaders)->assertForbidden();
        $this->getJson($scopedQueue, $resumed)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'declined')
            ->assertJsonPath('summary.stateLabel', 'Denegada')->assertJsonPath('closedAt', $receipt['closedAt'])->assertJsonPath('arrivedAt', null)
            ->assertJsonPath('lines.0.expectedUnits', 3)->assertJsonPath('lines.0.receivedUnits', null)->assertDontSee($manifest['reason']);
        $this->getJson($portal.$manifest['otherReturnId'], $otherOwner)->assertOk()->assertJsonPath('summary.state', 'requested')
            ->assertJsonPath('closedAt', null)->assertJsonPath('arrivedAt', null);
        $this->assertSame([
            'returnDeclineState' => 'declined', 'returnDeclineUnits' => 3, 'returnDeclineEvents' => 1, 'returnDeclineReceipts' => 1,
            'returnDeclineNewStockMovements' => 0, 'returnDeclineGoodsReceipts' => 0, 'returnDeclineRequiresClientDecision' => false, 'returnDeclineClosed' => true,
        ], $fixture->audit($proof, true));
        $retired = $fixture->close();
        $this->assertSame(2, $retired['returnDeclineClientsArchived']);
        $this->assertSame(4, $retired['returnDeclineAccountsRetired']);
        $this->assertSame(3, $retired['returnDeclineScopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_records_only_the_arrival_of_an_authorized_return_and_recovers_its_receipt(): void
    {
        Queue::fake();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_arrival' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $worker = $this->actor('almacen', Role::ALMACEN);
        $controlWorker = $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileSupervisorReturnAuthorizationFixture('RL31DEC44B1', action: 'arrive');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame('authorized', $fixture->audit($proof, false)['returnArrivalState']);
        $workerHeaders = $this->headers($worker);
        $recoveryHeaders = $this->headers($worker);
        $controlHeaders = $this->headers($controlWorker);
        $adminHeaders = $this->headers($admin);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/returns';
        $path = $root.'/'.$manifest['returnId'];
        $outside = $root.'/'.$manifest['otherReturnId'];
        $queue = $root.'/arrival-queue';
        $portal = '/api/mobile/v1/portal/returns/';
        $scope = ['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']];
        $scopedQueue = $queue.'?'.http_build_query($scope);
        $outsideQueue = $queue.'?'.http_build_query(['clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId']]);
        $caps = $this->getJson('/api/mobile/v1/me', $workerHeaders)->assertOk()->json('capabilities');
        $scopes = collect($caps)->firstWhere('key', 'returns.arrive')['scopes'];
        $this->assertCount(1, $scopes);
        $this->assertSame($scope, array_intersect_key($scopes[0], $scope));
        $this->getJson($queue, $adminHeaders)->assertForbidden();
        $this->getJson($outsideQueue, $workerHeaders)->assertNotFound();
        $this->getJson($outsideQueue, $controlHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['otherReturnId']);
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'authorized');
        $this->getJson($portal.$manifest['returnId'], $otherOwner)->assertNotFound();
        $item = $this->getJson($scopedQueue, $workerHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.reference', $manifest['reference'])
            ->assertJsonPath('items.0.dispatchReference', $manifest['dispatchReference'])
            ->assertJsonPath('items.0.expectedUnits', 3)->assertJsonPath('items.0.requiresClientDecision', true)->json('items.0');

        $key = (string) Str::uuid();
        $body = ['precondition' => $item['precondition'], 'reason' => $manifest['reason']];
        $this->postJson($outside.'/arrive', $body, $workerHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($path.'/arrive', $body, $adminHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $this->assertSame(0, $fixture->audit($proof, false)['returnArrivalReceipts']);
        $receipt = $this->postJson($path.'/arrive', $body, $workerHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $operation = '/arrival-operations/'.$key;
        $this->getJson($path.$operation, $recoveryHeaders)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])
            ->assertJsonPath('state', 'inspection')->assertJsonPath('requiresClientDecision', true)->assertJsonMissingPath('reason');
        $this->getJson($outside.$operation, $recoveryHeaders)->assertNotFound();
        $this->getJson($path.$operation, $adminHeaders)->assertForbidden();
        $this->getJson($scopedQueue, $recoveryHeaders)->assertOk()->assertJsonCount(0, 'items');
        $portalReceipt = $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.expectedUnits', 3)->assertJsonPath('lines.0.receivedUnits', null)->assertDontSee($manifest['reason']);
        $this->assertNotNull($portalReceipt->json('arrivedAt'));
        $this->getJson($portal.$manifest['otherReturnId'], $otherOwner)->assertOk()->assertJsonPath('summary.state', 'authorized')
            ->assertJsonPath('arrivedAt', null);

        $this->assertSame([
            'returnArrivalState' => 'inspection', 'returnArrivalUnits' => 3, 'returnArrivalEvents' => 1,
            'returnArrivalReceipts' => 1, 'returnArrivalNewStockMovements' => 0, 'returnArrivalGoodsReceipts' => 0,
            'returnArrivalRequiresClientDecision' => true,
        ], $fixture->audit($proof, true));

        $archive = $fixture->close();
        $this->assertSame(2, $archive['returnArrivalClientsArchived']);
        $this->assertSame(4, $archive['returnArrivalAccountsRetired']);
        $this->assertSame(4, $archive['returnArrivalScopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_records_only_two_of_three_returned_units_on_the_exact_line(): void
    {
        Queue::fake();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_receiving' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $worker = $this->actor('almacen', Role::ALMACEN);
        $otherWorker = $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileSupervisorReturnAuthorizationFixture('RL31DEC46B1', action: 'receive');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame('inspection', $fixture->audit($proof, false)['returnReceivingState']);
        $workerHeaders = $this->headers($worker);
        $recoveryHeaders = $this->headers($worker);
        $adminHeaders = $this->headers($admin);
        $otherHeaders = $this->headers($otherWorker);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/returns';
        $portal = '/api/mobile/v1/portal/returns/';
        $path = $root.'/'.$manifest['returnId'].'/lines/'.$manifest['lineId'];
        $foreign = $root.'/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'];
        $queue = $root.'/receiving-queue?'.http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $foreignQueue = $root.'/receiving-queue?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]);
        $this->getJson($queue, $adminHeaders)->assertForbidden();
        $this->getJson($foreignQueue, $workerHeaders)->assertNotFound();
        $this->getJson($foreignQueue, $otherHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['otherReturnId'])->assertJsonPath('items.0.lineId', $manifest['otherLineId']);
        $item = $this->getJson($queue, $workerHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.lineId', $manifest['lineId'])
            ->assertJsonPath('items.0.reference', $manifest['reference'])->assertJsonPath('items.0.dispatchReference', $manifest['dispatchReference'])
            ->assertJsonPath('items.0.expectedUnits', 3)->json('items.0');
        $body = ['precondition' => $item['precondition'], 'receivedUnits' => $manifest['receivedUnits'], 'reason' => $manifest['reason']];
        $key = (string) Str::uuid();
        $this->postJson($foreign.'/receive', $body, $workerHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($path.'/receive', $body, $adminHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $receipt = $this->postJson($path.'/receive', $body, $workerHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $operation = '/receiving-operations/'.$key;
        $this->getJson($path.$operation, $recoveryHeaders)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])->assertJsonPath('lineId', $manifest['lineId'])
            ->assertJsonPath('expectedUnits', 3)->assertJsonPath('receivedUnits', 2)->assertJsonPath('state', 'pending')->assertJsonMissingPath('reason');
        $this->getJson($foreign.$operation, $recoveryHeaders)->assertNotFound();
        $this->getJson($path.$operation, $adminHeaders)->assertForbidden();
        $this->getJson($queue, $recoveryHeaders)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.expectedUnits', 3)->assertJsonPath('lines.0.receivedUnits', 2)->assertDontSee($manifest['reason']);
        $this->getJson($portal.$manifest['otherReturnId'], $otherOwner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.expectedUnits', 3)->assertJsonPath('lines.0.receivedUnits', null);

        $this->assertSame([
            'returnReceivingState' => 'inspection', 'returnReceivingUnits' => 3, 'returnReceivingEvents' => 1,
            'returnReceivingReceipts' => 1, 'returnReceivingNewStockMovements' => 0, 'returnReceivingGoodsReceipts' => 0,
            'returnReceivingRequiresClientDecision' => true, 'returnReceivingReceivedUnits' => 2,
        ], $fixture->audit($proof, true));

        $archive = $fixture->close();
        $this->assertSame(2, $archive['returnReceivingClientsArchived']);
        $this->assertSame(4, $archive['returnReceivingAccountsRetired']);
        $this->assertSame(4, $archive['returnReceivingScopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_portal_owner_records_only_a_visible_decision_for_the_inspected_return(): void
    {
        Queue::fake();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_return_decision' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $this->actor('administracion', Role::ADMINISTRACION);
        $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileSupervisorReturnAuthorizationFixture('RL31DEC47B1', action: 'client_decision');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame('inspection', $fixture->audit($proof, false)['portalReturnDecisionState']);
        $owner = User::query()->where('email', $manifest['ownerLogin'])->sole();
        $headers = $this->headers($owner);
        $delegate = $this->headers(User::query()->where('email', $manifest['delegateLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/portal/returns/';
        $path = $root.$manifest['returnId'];
        $otherPath = $root.$manifest['otherReturnId'];
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'portal.returns.decide']);
        $this->getJson($path.'/decision-context', $delegate)->assertForbidden();
        $this->getJson($path.'/decision-context', $otherOwner)->assertNotFound();
        $this->getJson($otherPath.'/decision-context', $headers)->assertNotFound();
        $this->getJson($otherPath.'/decision-context', $otherOwner)->assertOk()->assertJsonPath('caseId', $manifest['otherReturnId']);
        $this->getJson($path, $headers)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.expectedUnits', 3)->assertJsonPath('lines.0.receivedUnits', 2)->assertJsonCount(1, 'communications');
        $context = $this->getJson($path.'/decision-context', $headers)->assertOk()->assertJsonPath('caseId', $manifest['returnId'])
            ->assertJsonPath('reference', $manifest['reference'])->assertJsonPath('expeditionReference', $manifest['dispatchReference'])->json();
        $body = ['precondition' => $context['precondition'], 'outcome' => $manifest['outcome'], 'reason' => $manifest['reason']];
        $key = (string) Str::uuid();
        $this->postJson($path.'/decision', $body, $delegate + ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson($path.'/decision', $body, $otherOwner + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $receipt = $this->postJson($path.'/decision', $body, $headers + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $headers)->assertNoContent();
        $resumed = $this->headers($owner);
        $operation = '/decision-operations/'.$key;
        $this->getJson($path.$operation, $resumed)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])
            ->assertJsonPath('outcome', 'approved')->assertJsonMissingPath('reason');
        $this->getJson($path.$operation, $delegate)->assertForbidden();
        $this->getJson($path.$operation, $otherOwner)->assertNotFound();
        $this->getJson($path, $resumed)->assertOk()->assertJsonPath('summary.state', 'inspection')->assertJsonCount(2, 'communications')
            ->assertJsonPath('lines.0.expectedUnits', 3)->assertJsonPath('lines.0.receivedUnits', 2)
            ->assertJsonFragment(['decision' => 'approved', 'message' => $manifest['reason']]);
        $this->getJson($otherPath, $otherOwner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.receivedUnits', 2)->assertJsonCount(1, 'communications');

        $this->assertSame([
            'portalReturnDecisionState' => 'inspection', 'portalReturnDecisionUnits' => 3, 'portalReturnDecisionEvents' => 1,
            'portalReturnDecisionReceipts' => 1, 'portalReturnDecisionNewStockMovements' => 0, 'portalReturnDecisionGoodsReceipts' => 0,
            'portalReturnDecisionRequiresClientDecision' => true, 'portalReturnDecisionOutcome' => 'approved',
        ], $fixture->audit($proof, true));

        $archive = $fixture->close();
        $this->assertSame(2, $archive['portalReturnDecisionClientsArchived']);
        $this->assertSame(4, $archive['portalReturnDecisionAccountsRetired']);
        $this->assertSame(4, $archive['portalReturnDecisionScopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_inspection_confirms_only_the_scoped_line_without_receiving_stock(): void
    {
        Queue::fake();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_inspection' => true, 'mobile.portal_return_decision' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $worker = $this->actor('almacen', Role::ALMACEN);
        $otherWorker = $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileSupervisorReturnAuthorizationFixture('RL31DEC48B1', action: 'inspect');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame('pending', $fixture->audit($proof, false)['returnInspectionLineState']);
        $workerHeaders = $this->headers($worker);
        $adminHeaders = $this->headers($admin);
        $otherHeaders = $this->headers($otherWorker);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/returns';
        $portal = '/api/mobile/v1/portal/returns/';
        $path = $root.'/'.$manifest['returnId'].'/lines/'.$manifest['lineId'];
        $foreign = $root.'/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'];
        $queue = $root.'/inspection-queue?'.http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $foreignQueue = $root.'/inspection-queue?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]);
        $this->getJson($queue, $adminHeaders)->assertForbidden();
        $this->getJson($foreignQueue, $workerHeaders)->assertNotFound();
        $this->getJson($foreignQueue, $otherHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['otherReturnId'])->assertJsonPath('items.0.lineId', $manifest['otherLineId']);
        $this->getJson($portal.$manifest['returnId'].'/decision-context', $owner)->assertOk()->assertJsonPath('precondition', null);
        $item = $this->getJson($queue, $workerHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.lineId', $manifest['lineId'])
            ->assertJsonPath('items.0.reference', $manifest['reference'])->assertJsonPath('items.0.dispatchReference', $manifest['dispatchReference'])
            ->assertJsonPath('items.0.lot', $manifest['lot'])->assertJsonPath('items.0.expectedUnits', 3)->assertJsonPath('items.0.receivedUnits', 2)->json('items.0');
        $body = [
            'precondition' => $item['precondition'], 'reason' => $manifest['reason'], 'lot' => $manifest['lot'],
            'unitsPerPallet' => $manifest['unitsPerPallet'], 'palletCount' => $manifest['palletCount'], 'peakQuantities' => $manifest['peakQuantities'],
        ];
        $key = (string) Str::uuid();
        $this->postJson($foreign.'/inspect', $body, $workerHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($path.'/inspect', $body, $adminHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson($path.'/inspect', array_replace($body, ['peakQuantities' => '1']),
            $workerHeaders + ['Idempotency-Key' => $key])->assertUnprocessable();
        $this->assertSame(0, $fixture->audit($proof, false)['returnInspectionReceipts']);
        $receipt = $this->postJson($path.'/inspect', $body, $workerHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $workerHeaders)->assertNoContent();
        $recoveryHeaders = $this->headers($worker);
        $operation = '/inspection-operations/'.$key;
        $this->getJson($path.$operation, $recoveryHeaders)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])->assertJsonPath('lineId', $manifest['lineId'])
            ->assertJsonPath('expectedUnits', 3)->assertJsonPath('receivedUnits', 2)->assertJsonPath('state', 'inspected')
            ->assertJsonPath('classification', 'conforming')->assertJsonMissingPath('reason');
        $this->getJson($foreign.$operation, $recoveryHeaders)->assertNotFound();
        $this->getJson($path.$operation, $adminHeaders)->assertForbidden();
        $this->getJson($queue, $recoveryHeaders)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.receivedUnits', 2)->assertJsonPath('lines.0.stateLabel', 'Inspeccionada')->assertDontSee($manifest['reason']);
        $response = $this->getJson($portal.$manifest['returnId'].'/decision-context', $owner)->assertOk();
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $response->json('precondition'));
        $this->getJson($portal.$manifest['otherReturnId'].'/decision-context', $otherOwner)->assertOk()->assertJsonPath('precondition', null);
        $this->getJson($portal.$manifest['otherReturnId'], $otherOwner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.receivedUnits', 2)->assertJsonPath('lines.0.stateLabel', 'Pendiente de inspección');
        $this->assertSame([
            'returnInspectionState' => 'inspection', 'returnInspectionUnits' => 3, 'returnInspectionEvents' => 1,
            'returnInspectionReceipts' => 1, 'returnInspectionNewStockMovements' => 0, 'returnInspectionGoodsReceipts' => 0,
            'returnInspectionRequiresClientDecision' => true, 'returnInspectionReceivedUnits' => 2,
            'returnInspectionLineState' => 'inspected', 'returnInspectionClassification' => 'conforming',
        ], $fixture->audit($proof, true));

        $archive = $fixture->close();
        $this->assertSame(2, $archive['returnInspectionClientsArchived']);
        $this->assertSame(4, $archive['returnInspectionAccountsRetired']);
        $this->assertSame(4, $archive['returnInspectionScopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_reintegrates_only_the_agreed_return_to_its_accredited_destination(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        $cohort = 'RL31DEC0049B1A';
        $stock = new MobileReturnReintegrationStockFixture($cohort);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_reintegration' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $stock->queueName(),
            'cache.default' => 'array',
        ]);
        Mail::fake();
        Http::preventStrayRequests();
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $worker = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileSupervisorReturnAuthorizationFixture($cohort, action: 'decide');
        $manifest = Queue::fakeFor($fixture->seed(...));
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        Cache::purge('array');
        $this->app->forgetInstance('cache.store');
        $proof = $manifest['baseline'];
        $this->assertSame('inspected', $fixture->audit($proof, false)['returnReintegrationLineState']);
        $adminHeaders = $this->headers($admin);
        $workerHeaders = $this->headers($worker);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/returns';
        $portal = '/api/mobile/v1/portal/returns/';
        $path = $root.'/'.$manifest['returnId'].'/lines/'.$manifest['lineId'];
        $outside = $root.'/'.$manifest['otherReturnId'].'/lines/'.$manifest['otherLineId'];
        $scope = http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $queue = $root.'/reintegration-queue?'.$scope;
        $foreignQueue = $root.'/reintegration-queue?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]);
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.reintegrate']);
        $this->getJson($queue, $workerHeaders)->assertForbidden();
        $this->getJson($foreignQueue, $adminHeaders)->assertNotFound();
        $destinationList = $root.'/reintegration-locations?'.$scope.'&query=';
        $this->getJson($destinationList.$manifest['blockedDestinationCode'], $adminHeaders)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($destinationList.$manifest['destinationCode'], $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['destinationId'])->assertJsonPath('items.0.code', $manifest['destinationCode']);
        $item = $this->getJson($queue, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.lineId', $manifest['lineId'])
            ->assertJsonPath('items.0.reference', $manifest['reference'])->assertJsonPath('items.0.dispatchReference', $manifest['dispatchReference'])
            ->assertJsonPath('items.0.lot', $manifest['lot'])->assertJsonPath('items.0.receivedUnits', 2)->json('items.0');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.expectedUnits', 3)->assertJsonPath('lines.0.receivedUnits', 2)
            ->assertJsonPath('lines.0.stateLabel', 'Inspeccionada')->assertJsonPath('communications.1.decision', 'approved');
        $body = ['precondition' => $item['precondition'], 'reason' => $manifest['reason'], 'locationId' => $manifest['destinationId']];
        $key = (string) Str::uuid();
        $this->postJson($outside.'/reintegrate', $body, $adminHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($path.'/reintegrate', $body, $workerHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $receipt = $this->postJson($path.'/reintegrate', $body, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $adminHeaders)->assertNoContent();
        $recovery = $this->headers($admin);
        $operation = '/reintegration-operations/'.$key;
        $this->getJson($path.$operation, $recovery)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])->assertJsonPath('lineId', $manifest['lineId'])
            ->assertJsonPath('locationId', $manifest['destinationId'])->assertJsonPath('receivedUnits', 2)->assertJsonPath('state', 'accepted');
        $this->getJson($outside.$operation, $recovery)->assertNotFound();
        $this->getJson($path.$operation, $workerHeaders)->assertForbidden();
        $this->getJson($queue, $recovery)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.receivedUnits', 2)->assertJsonPath('lines.0.stateLabel', 'Reincorporada');
        $this->getJson($portal.$manifest['otherReturnId'], $otherOwner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('lines.0.receivedUnits', 2)->assertJsonPath('lines.0.stateLabel', 'Inspeccionada');
        $this->assertSame([
            'returnReintegrationState' => 'inspection', 'returnReintegrationUnits' => 3, 'returnReintegrationEvents' => 1,
            'returnReintegrationReceipts' => 1, 'returnReintegrationNewStockMovements' => 1, 'returnReintegrationGoodsReceipts' => 1,
            'returnReintegrationRequiresClientDecision' => true, 'returnReintegrationReceivedUnits' => 2,
            'returnReintegrationLineState' => 'accepted', 'returnReintegrationUnitsDelta' => 2,
        ], $fixture->audit($proof, true));

        $placed = DB::table('inventory_movements')->where('id', $receipt['movementId'])->sole();
        $this->assertSame('entrada-'.$placed->source_id, $receipt['receiptId']);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertSame(3, $fixture->close()['returnReintegrationScopesRetired']);
        Mail::assertNothingOutgoing();
    }

    private function actor(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['email' => $name.'@mobile-lab.test', 'client_id' => $client?->id]);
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
