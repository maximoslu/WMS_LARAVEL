<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GoodsDispatch;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobilePackingHandoffAuditException;
use Tests\Support\MobilePackingHandoffFixture;
use Tests\TestCase;

final class MobilePackingHandoffFixtureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        foreach (['administracion' => Role::ADMINISTRACION, 'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN] as $name => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['email' => $name.'@mobile-lab.test']);
        }
        config([
            'mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_handoff' => true,
            'wms.picking_laboratory' => true,
        ]);
    }

    public function test_two_prepacked_parcels_yield_one_recoverable_dispatch_and_the_audit_checks_balance(): void
    {
        $fixture = new MobilePackingHandoffFixture('RL31DEC34A9');
        $manifest = $fixture->seed();
        $baseline = $manifest['baseline'];
        $this->assertSame(2, $manifest['parcels']);
        $this->assertSame(13, $manifest['units']);
        $this->assertSame(0, $fixture->audit($baseline, false)['packingHandoffDispatches']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('stock_reservations', 2);
        $this->assertDatabaseCount('goods_dispatches', 0);

        $path = '/api/mobile/v1/tasks/packing/'.$manifest['jobId'];
        $firstSession = $this->headers();
        $ready = $this->getJson($path.'/handoff-context', $firstSession)->assertOk()
            ->assertJsonPath('clientId', $manifest['clientId'])->assertJsonPath('warehouseId', $manifest['warehouseId'])
            ->assertJsonPath('orderReference', $manifest['reference'])->assertJsonPath('parcels', 2)->assertJsonPath('units', 13)
            ->json('precondition');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $ready);
        $key = (string) Str::uuid();
        $receipt = $this->postJson($path.'/handoff', ['precondition' => $ready], $firstSession + ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('jobId', $manifest['jobId'])->assertJsonPath('state', 'handed')->json();
        $this->getJson($path.'/handoff-operations/'.$key, $this->headers())->assertOk()->assertExactJson($receipt);
        $result = $fixture->audit($baseline, true);
        $this->assertSame([
            'packingHandoffParcels' => 2, 'packingHandoffUnits' => 13, 'packingHandoffDispatches' => 1,
            'packingHandoffReceipts' => 1, 'packingHandoffStockMovements' => 0, 'packingHandoffManifests' => 0,
            'operationKey' => $key, 'dispatchId' => $receipt['dispatchId'],
        ], $result);

        $batch = DB::table('stock_pallets')->where('client_id', $manifest['clientId'])->orderBy('id')->first();
        DB::table('stock_pallets')->where('id', $batch->id)->decrement('quantity_units');
        try {
            $fixture->audit($baseline, true);
            $this->fail('El auditor debe rechazar cambios de saldo.');
        } catch (MobilePackingHandoffAuditException $exception) {
            $this->assertSame(['base.stock'], $exception->failedChecks);
        }
        DB::table('stock_pallets')->where('id', $batch->id)->update(['quantity_units' => $batch->quantity_units]);
        $this->assertSame($result, $fixture->audit($baseline, true));

        $dispatch = GoodsDispatch::query()->findOrFail($receipt['dispatchId']);
        $dispatch->update(['status' => GoodsDispatch::STATUS_SENT, 'sent_at' => now()]);
        try {
            $fixture->audit($baseline, true);
            $this->fail('El auditor debe rechazar una salida enviada.');
        } catch (MobilePackingHandoffAuditException $exception) {
            $this->assertSame(['expedicion.en_preparacion', 'expedicion.sin_envio_contabilizado'], $exception->failedChecks);
        }
        $dispatch->update(['status' => GoodsDispatch::STATUS_PREPARING, 'sent_at' => null]);
        $this->assertSame($result, $fixture->audit($baseline, true));

        $this->assertSame(['packingHandoffScopesRetired' => 3, 'packingHandoffClientArchived' => true], $fixture->close());
        $this->getJson($path.'/handoff-operations/'.$key, $firstSession)->assertForbidden();
        $this->assertDatabaseHas('goods_dispatches', [
            'id' => $receipt['dispatchId'], 'status' => GoodsDispatch::STATUS_PREPARING,
            'stock_applied_at' => null, 'warehouse_stock_applied_at' => null, 'sent_at' => null,
        ]);
        $this->assertDatabaseCount('stock_reservations', 2);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_the_audit_requires_the_receipt_once_the_consumer_has_started_and_preserves_the_fixture_on_close(): void
    {
        $fixture = new MobilePackingHandoffFixture('RL31DEC34B1');
        $manifest = $fixture->seed();

        try {
            $fixture->audit($manifest['baseline'], true);
            $this->fail('El auditor debe rechazar la falta de entrega.');
        } catch (MobilePackingHandoffAuditException $exception) {
            $this->assertContains('entrega.recibo_unico', $exception->failedChecks);
            $this->assertContains('expedicion.albaran_unico', $exception->failedChecks);
        }
        $this->assertSame(0, $fixture->audit($manifest['baseline'], false)['packingHandoffDispatches']);
        $this->assertSame(['packingHandoffScopesRetired' => 3, 'packingHandoffClientArchived' => true], $fixture->close());
        $this->assertDatabaseHas('packing_jobs', ['id' => $manifest['jobId'], 'state' => 'packed', 'goods_dispatch_id' => null]);
        $this->assertDatabaseCount('goods_dispatches', 0);
    }

    private function headers(): array
    {
        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->sole();
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $operator->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
