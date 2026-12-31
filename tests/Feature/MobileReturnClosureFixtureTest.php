<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\MobileReturnClosureFixture;
use Tests\TestCase;

final class MobileReturnClosureFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_closes_only_the_resolved_return_and_recovers_the_same_receipt(): void
    {
        Queue::fake();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.return_closure' => true,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => false,
        ]);
        $admin = $this->actor('administracion', Role::ADMINISTRACION);
        $warehouse = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $this->actor('aurora', Role::CLIENTE, Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]));

        $fixture = new MobileReturnClosureFixture('RL31DEC50B1234');
        $manifest = $fixture->seed();
        $this->assertSame(30, strlen($manifest['dispatchReference']));
        $proof = $manifest['baseline'];
        $this->assertSame('inspection', $fixture->audit($proof, false)['returnClosureState']);
        $adminHeaders = $this->headers($admin);
        $warehouseHeaders = $this->headers($warehouse);
        $owner = $this->headers(User::query()->where('email', $manifest['ownerLogin'])->sole());
        $otherOwner = $this->headers(User::query()->where('email', $manifest['otherOwnerLogin'])->sole());
        $root = '/api/mobile/v1/returns';
        $portal = '/api/mobile/v1/portal/returns/';
        $path = $root.'/'.$manifest['returnId'];
        $outside = $root.'/'.$manifest['otherReturnId'];
        $pending = $root.'/'.$manifest['pendingReturnId'];
        $queue = $root.'/closure-queue?'.http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $outsideQueue = $root.'/closure-queue?'.http_build_query([
            'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ]);
        $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()->assertJsonFragment(['key' => 'returns.close']);
        $this->getJson($queue, $warehouseHeaders)->assertForbidden();
        $this->getJson($outsideQueue, $adminHeaders)->assertNotFound();
        $item = $this->getJson($queue, $adminHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caseId', $manifest['returnId'])->assertJsonPath('items.0.reference', $manifest['reference'])
            ->assertJsonPath('items.0.dispatchReference', $manifest['dispatchReference'])->assertJsonPath('items.0.lineCount', 2)
            ->assertJsonPath('items.0.acceptedLines', 0)->assertJsonPath('items.0.heldLines', 0)
            ->assertJsonPath('items.0.rejectedLines', 1)->assertJsonPath('items.0.missingLines', 1)
            ->assertJsonMissing(['caseId' => $manifest['pendingReturnId']])->json('items.0');
        $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('closedAt', null)->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.receivedUnits', 2)->assertJsonPath('lines.1.receivedUnits', 0);
        $body = ['precondition' => $item['precondition'], 'reason' => $manifest['reason']];
        $key = (string) Str::uuid();
        $this->postJson($outside.'/close', $body, $adminHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($path.'/close', $body, $warehouseHeaders + ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $this->postJson($pending.'/close', $body, $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertSame(0, $fixture->audit($proof, false)['returnClosureReceipts']);
        $receipt = $this->postJson($path.'/close', $body, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $this->deleteJson('/api/mobile/v1/auth/sessions/current', [], $adminHeaders)->assertNoContent();
        $recovery = $this->headers($admin);
        $operation = '/closure-operations/'.$key;
        $this->getJson($path.$operation, $recovery)->assertOk()->assertExactJson($receipt)->assertJsonPath('operationKey', $key)
            ->assertJsonPath('correlationId', $key)->assertJsonPath('caseId', $manifest['returnId'])->assertJsonPath('state', 'closed')
            ->assertJsonMissingPath('reason');
        $this->getJson($outside.$operation, $recovery)->assertNotFound();
        $this->getJson($path.$operation, $warehouseHeaders)->assertForbidden();
        $this->getJson($queue, $recovery)->assertOk()->assertJsonCount(0, 'items');
        $closed = $this->getJson($portal.$manifest['returnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'closed')
            ->assertJsonPath('summary.stateLabel', ReturnCase::STATES['closed'])->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.stateLabel', 'Rechazada')->assertJsonPath('lines.1.stateLabel', 'Faltante')
            ->assertDontSee($manifest['reason']);
        $this->assertNotNull($closed->json('closedAt'));
        $this->getJson($portal.$manifest['pendingReturnId'], $owner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('closedAt', null)->assertJsonPath('lines.0.stateLabel', 'Pendiente de inspección');
        $this->getJson($portal.$manifest['otherReturnId'], $otherOwner)->assertOk()->assertJsonPath('summary.state', 'inspection')
            ->assertJsonPath('closedAt', null)->assertJsonCount(2, 'lines');
        $this->assertSame([
            'returnClosureState' => 'closed', 'returnClosureEvents' => 1, 'returnClosureReceipts' => 1,
            'returnClosureRejectedLines' => 1, 'returnClosureMissingLines' => 1, 'returnClosurePendingControlPreserved' => true,
            'returnClosureForeignCasePreserved' => true, 'returnClosureGoodsReceipts' => 0, 'returnClosureNewStockMovements' => 0,
        ], $fixture->audit($proof, true));

        $retired = $fixture->close();
        $this->assertSame(2, $retired['returnClosureClientsArchived']);
        $this->assertSame(4, $retired['returnClosureAccountsRetired']);
        $this->assertSame(3, $retired['returnClosureScopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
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
