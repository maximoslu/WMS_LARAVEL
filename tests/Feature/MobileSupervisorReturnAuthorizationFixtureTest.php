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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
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
            $this->assertContains('control.sigue_solicitada', $exception->failedChecks);
        }
        $foreign->update(['requires_client_decision' => false]);

        $archive = $fixture->close();
        $this->assertSame(2, $archive['supervisorReturnAuthorizationClientsArchived']);
        $this->assertSame(4, $archive['supervisorReturnAuthorizationAccountsRetired']);
        $this->assertSame(3, $archive['supervisorReturnAuthorizationScopesRetired']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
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
