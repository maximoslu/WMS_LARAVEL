<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobilePackingReopenAuditException;
use Tests\Support\MobilePackingReopenFixture;
use Tests\TestCase;

final class MobilePackingReopenFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_reopens_a_canonical_packed_job_once_and_retains_both_parcels(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_reopen' => true,
            'wms.picking_laboratory' => true,
        ]);
        $this->seed(RoleSeeder::class);
        $supervisor = $this->actor('administracion', Role::ADMINISTRACION);
        $warehouse = $this->actor('almacen', Role::ALMACEN);
        $this->actor('almacen2', Role::ALMACEN);
        $fixture = new MobilePackingReopenFixture('RL31DEC39B1');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame('packed', $fixture->audit($proof, false)['packingReopenState']);
        $path = '/api/mobile/v1/tasks/packing/'.$manifest['jobId'];
        $otherPath = '/api/mobile/v1/tasks/packing/'.$manifest['otherJobId'];
        $adminHeaders = $this->headers($supervisor);
        $newSession = $this->headers($supervisor);
        $warehouseHeaders = $this->headers($warehouse);

        $capabilities = $this->getJson('/api/mobile/v1/me', $adminHeaders)->assertOk()
            ->assertJsonMissing(['key' => 'packing.handoff'])->assertJsonMissing(['key' => 'packing.confirm'])->json('capabilities');
        $capability = collect($capabilities)->firstWhere('key', 'packing.reopen');
        $this->assertSame([$manifest['clientId']], $capability['clientIds']);
        $this->assertSame([$manifest['warehouseId']], $capability['warehouseIds']);
        $this->getJson('/api/mobile/v1/me', $warehouseHeaders)->assertOk()->assertJsonMissing(['key' => 'packing.reopen']);
        $this->getJson($path.'/reopen-context', $warehouseHeaders)->assertForbidden();
        $this->getJson($otherPath.'/reopen-context', $adminHeaders)->assertNotFound();
        $this->getJson($otherPath, $warehouseHeaders)->assertOk()->assertJsonPath('status', 'packed');
        $this->getJson($path, $adminHeaders)->assertOk()->assertJsonPath('status', 'packed')
            ->assertJsonPath('parcels', 2)->assertJsonPath('remainingUnits', 0);
        $precondition = $this->getJson($path.'/reopen-context', $adminHeaders)->assertOk()
            ->assertJsonPath('state', 'packed')->assertJsonPath('orderReference', $manifest['reference'])
            ->assertJsonPath('clientId', $manifest['clientId'])->assertJsonPath('warehouseId', $manifest['warehouseId'])
            ->json('precondition');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $precondition);

        $key = (string) Str::uuid();
        $body = ['precondition' => $precondition, 'reason' => $manifest['reason']];
        $this->postJson($path.'/reopen', array_replace($body, ['precondition' => str_repeat('0', 64)]),
            $adminHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertSame(0, $fixture->audit($proof, false)['packingReopenReceipts']);

        $result = $this->postJson($path.'/reopen', $body, $adminHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $receiptPath = $path.'/reopen-operations/'.$key;
        $this->getJson($receiptPath, $newSession)->assertOk()->assertExactJson($result)
            ->assertJsonPath('jobId', $manifest['jobId'])->assertJsonPath('state', 'reopened')->assertJsonPath('operationKey', $key);
        $this->getJson($receiptPath, $warehouseHeaders)->assertForbidden();
        $this->getJson($otherPath.'/reopen-operations/'.$key, $newSession)->assertNotFound();
        $this->postJson($path.'/reopen', $body, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($result);
        $this->postJson($path.'/reopen', array_replace($body, ['reason' => 'Cambiar la razón de prueba']),
            $newSession + ['Idempotency-Key' => $key])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson($path.'/reopen', $body, $newSession + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($path.'/reopen-context', $newSession)->assertOk()->assertJsonPath('state', 'pending')->assertJsonPath('precondition', null);
        $this->getJson($path, $newSession)->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('parcels', 2)
            ->assertJsonPath('remainingUnits', 0);

        $this->assertSame([
            'packingReopenJobs' => 2, 'packingReopenParcels' => 2, 'packingReopenState' => 'pending',
            'packingReopenRemainingUnits' => 0, 'packingReopenEvents' => 1, 'packingReopenReceipts' => 1,
            'packingReopenStockMovements' => 0, 'packingReopenDispatches' => 0, 'packingReopenManifests' => 0,
        ], $fixture->audit($proof, true));
        $control = DB::table('packing_jobs')->where('id', $manifest['otherJobId']);
        $control->update(['state' => 'pending']);
        try {
            $fixture->audit($proof, true);
            $this->fail('El auditor debe rechazar cambios en el trabajo de la pareja de control.');
        } catch (MobilePackingReopenAuditException $exception) {
            $this->assertSame(['control.trabajo', 'control.sigue_embalado'], $exception->failedChecks);
        }
        $control->update(['state' => 'packed']);

        $this->assertSame(['packingReopenScopesRetired' => 5, 'packingReopenClientsArchived' => 2], $fixture->close());
        $this->getJson($receiptPath, $adminHeaders)->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertDatabaseCount('stock_reservations', 4);
        $this->assertDatabaseCount('packing_parcels', 4);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('dispatch_manifests', 0);
    }

    private function actor(string $name, string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['email' => $name.'@mobile-lab.test']);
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
