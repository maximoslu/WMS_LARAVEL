<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileDispatchLoadingLabFixture;
use Tests\TestCase;

final class MobileDispatchDepartureTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1/dispatches/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach ([
            'administracion' => Role::ADMINISTRACION, 'direccion' => Role::SUPERADMIN,
            'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN,
        ] as $login => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $login.'@mobile-lab.test', 'active' => true,
            ]);
        }
    }

    public function test_departure_posts_the_canonical_delta_once_and_recovers_only_the_actors_original_receipt(): void
    {
        [$fixture, $manifest] = $this->fixture('RL31DEC89A01');
        $actor = $this->actor($manifest['adminLogin']);
        $admin = $this->headers($actor);
        $queue = self::API.'departure-queue'.$this->pair($manifest);
        $context = $this->url($manifest, 'departure-context');
        $write = $this->url($manifest, 'depart');
        $other = [
            'dispatchId' => $manifest['otherDispatchId'], 'clientId' => $manifest['otherClientId'], 'warehouseId' => $manifest['otherWarehouseId'],
        ];
        $peerActor = $this->actor($manifest['otherAdminLogin']);
        $peer = $this->headers($peerActor);
        $this->getJson('/api/mobile/v1/me', $admin)->assertOk()->assertJsonFragment(['key' => 'dispatches.depart'])
            ->assertJsonFragment(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
        $this->getJson($queue, $admin)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.reference', $manifest['reference'])->assertJsonPath('items.0.precondition', null);
        $this->getJson($context, $this->headers($this->actor($manifest['controlLogin'])))->assertForbidden();
        $this->getJson($context, $this->headers($this->actor('direccion@mobile-lab.test')))->assertForbidden();
        $this->getJson($this->url($other, 'departure-context'), $admin)->assertNotFound();
        $this->getJson($this->url(array_replace($other, ['dispatchId' => $manifest['dispatchId']]), 'departure-context'), $admin)->assertNotFound();
        $proof = $this->getJson($context, $admin)->assertOk()->assertJsonPath('state', 'preparing')
            ->assertJsonPath('loadedUnits', 10)->assertJsonMissingPath('signedName')->assertJsonMissingPath('vehiclePlate')->json();
        $key = (string) Str::uuid();
        $headers = $admin + ['Idempotency-Key' => $key];
        $receiptPath = $this->url($manifest, 'departure-operations/'.$key);
        $body = ['precondition' => $proof['precondition']];

        $this->postJson($write, $body + ['reason' => 'Campo ajeno al contrato'], $headers)->assertUnprocessable();
        $receipt = $this->postJson($write, $body, $headers)->assertOk()
            ->assertJsonPath('state', 'sent')->assertJsonPath('previousState', 'preparing')->assertJsonPath('loadedUnits', 10)
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)->json();
        $this->postJson($write, $body, $headers)->assertOk()->assertExactJson($receipt);
        $this->postJson($write, ['precondition' => str_repeat('0', 64)], $headers)->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($write, $body, $admin + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict()
            ->assertJsonPath('code', 'dispatch_departure_unavailable');
        $newFamily = $this->headers($actor);
        $this->getJson($receiptPath, $newFamily)->assertOk()->assertExactJson($receipt);
        $this->getJson($receiptPath, $peer)->assertNotFound();
        $this->getJson($context, $peer)->assertOk()->assertJsonPath('state', 'sent')->assertJsonPath('precondition', null);
        $this->getJson($queue, $admin)->assertOk()->assertJsonCount(0, 'items');
        $this->actingAs($actor)->post(route('dispatch-manifests.depart', [$manifest['manifestId'], $manifest['dispatchId']]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->getJson($receiptPath, $newFamily)->assertOk()->assertExactJson($receipt);
        $this->assertSame([
            'dispatchDepartures' => 1, 'dispatchDepartureReceipts' => 1, 'dispatchDepartureUnitDelta' => -10,
            'dispatchDepartureMovements' => 1, 'dispatchDepartureJobsPending' => 2,
            'dispatchDepartureJobsExecuted' => 0, 'dispatchDepartureSiblingIntact' => true,
        ], $fixture->auditDeparture($manifest['baseline'], true));

        $this->assertSame([
            'dispatchLoadingScopesRetired' => 4, 'dispatchLoadingDevicesRevoked' => 2,
            'dispatchDepartureWarehousesRetired' => 2, 'dispatchDepartureClientArchived' => true, 'dispatchDeparturePeerRetired' => true,
        ], $fixture->close());
        $this->assertSame(['dispatchDepartureJobsRetired' => 2], $fixture->retireDepartureJobs());
        $this->getJson($receiptPath, $newFamily)->assertNotFound();
        $this->getJson($context, $peer)->assertUnauthorized();
    }

    public function test_departure_rejects_signed_drift_and_both_external_channel_gates(): void
    {
        [, $manifest] = $this->fixture('RL31DEC89B01');
        $admin = $this->headers($this->actor($manifest['adminLogin']));
        $context = $this->url($manifest, 'departure-context');
        $write = $this->url($manifest, 'depart');
        $key = (string) Str::uuid();
        $headers = $admin + ['Idempotency-Key' => $key];

        foreach ([
            'mobile.dispatch_departure' => [false, true], 'deca.dispatch.enabled' => [true, false],
            'integrations.lab_enabled' => [true, false], 'queue.connections.database.queue' => ['default', 'mobile-dispatch-departure-rl31dec89b01'],
        ] as $config => [$blocked, $enabled]) {
            config([$config => $blocked]);
            $this->getJson($context, $admin)->assertNotFound();
            config([$config => $enabled]);
        }

        $proof = $this->getJson($context, $admin)->assertOk()->json();
        $this->assertNotNull($proof['precondition']);
        $dispatch = GoodsDispatch::query()->findOrFail($manifest['dispatchId']);
        $dispatch->update(['transport_data' => array_replace($dispatch->transport_data, ['tractor_plate' => 'SYNTHETIC-DIVERGENCE'])]);
        $this->getJson($context, $admin)->assertOk()->assertJsonPath('state', 'unavailable')->assertJsonPath('precondition', null);
        $this->postJson($write, ['precondition' => $proof['precondition']], $headers)->assertConflict()
            ->assertJsonPath('code', 'dispatch_departure_unavailable');
        $this->getJson($this->url($manifest, 'departure-operations/'.$key), $admin)->assertNotFound();
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_failed_mobile_audit_rolls_back_inventory_and_web_winner_gets_no_mobile_receipt(): void
    {
        [, $manifest] = $this->fixture('RL31DEC89C01');
        $actor = $this->actor($manifest['adminLogin']);
        $admin = $this->headers($actor);
        $context = $this->url($manifest, 'departure-context');
        $proof = $this->getJson($context, $admin)->assertOk()->json();
        $write = $this->url($manifest, 'depart');
        $key = (string) Str::uuid();
        $headers = $admin + ['Idempotency-Key' => $key];
        $body = ['precondition' => $proof['precondition']];
        $failAudit = true;
        DB::listen(static function (QueryExecuted $query) use (&$failAudit): void {
            if ($failAudit && str_starts_with($query->sql, 'insert into "audit_logs"')
                && in_array('goods_dispatch_status_changed', $query->bindings, true)) {
                throw new RuntimeException('fixture: departure audit failure');
            }
        });
        $this->postJson($write, $body, $headers)->assertInternalServerError();
        $failAudit = false;
        $dispatch = GoodsDispatch::query()->findOrFail($manifest['dispatchId']);
        $this->assertSame('preparing', $dispatch->status);
        $this->assertSame(30, $dispatch->lines()->sole()->allocations()->sole()->stockPallet->quantity_units);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->actingAs($actor)->post(route('dispatch-manifests.depart', [$manifest['manifestId'], $dispatch->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($write, $body, $headers)->assertConflict()->assertJsonPath('code', 'dispatch_departure_unavailable');
        $this->getJson($this->url($manifest, 'departure-operations/'.$key), $admin)->assertNotFound();
        $this->assertSame('web', AuditLog::query()->where('event', 'goods_dispatch_status_changed')->sole()->source);
        $this->assertSame(-10, InventoryMovement::query()->sole()->units_delta);
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        $this->assertDatabaseCount('jobs', 2);
    }

    private function fixture(string $cohort): array
    {
        $fixture = new MobileDispatchLoadingLabFixture($cohort, departure: true);
        config([
            'mobile.variant' => 'grouped', 'mobile.dispatch_departure' => true, 'deca.dispatch.enabled' => false,
            'integrations.lab_enabled' => false, 'mail.default' => 'array',
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);

        return [$fixture, $fixture->seed()];
    }

    private function url(array $manifest, string $action): string
    {
        return self::API.$manifest['dispatchId'].'/'.$action.$this->pair($manifest);
    }

    private function pair(array $manifest): string
    {
        return '?'.http_build_query(['clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId']]);
    }

    private function actor(string $login): User
    {
        return User::query()->where('email', $login)->sole();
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
