<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\GuidedPickingRun;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobilePackingFromPickingFixture;
use Tests\Support\MobilePackingMixedAuditException;
use Tests\TestCase;

final class MobilePackingFromPickingTest extends TestCase
{
    use RefreshDatabase;

    private const SIZE = [
        'packaging' => 'box', 'weightGrams' => 1200, 'lengthMm' => 300, 'widthMm' => 200, 'heightMm' => 150,
    ];

    public function test_canonical_picking_handoff_is_packed_with_one_mixed_parcel_and_one_single_line_parcel(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_parcel' => true,
            'mobile.packing_parcel_mixed' => true, 'mobile.packing_confirm' => true, 'wms.picking_laboratory' => true,
        ]);
        $this->actor('administracion', Role::ADMINISTRACION);
        $operator = $this->actor('almacen', Role::ALMACEN);
        $other = $this->actor('almacen2', Role::ALMACEN);
        $fixture = new MobilePackingFromPickingFixture('RL31DEC34A1');
        $manifest = $fixture->seed();
        $baseline = $manifest['packingMixedBaseline'];
        $this->assertSame(0, $fixture->audit($baseline, false)['packingMixedParcels']);
        $this->assertNotNull(GuidedPickingRun::query()->findOrFail($manifest['pickingId'])->handed_off_at);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('stock_reservations', 2);
        $this->assertDatabaseCount('packing_jobs', 1);

        $mixed = array_map(static fn (array $line): array => [
            'lineId' => $line['lineId'], 'quantityUnits' => $line['quantityUnits'],
        ], $manifest['parcels'][0]['contents']);
        $single = array_diff_key($manifest['parcels'][1]['contents'][0], ['sku' => true]);
        $path = '/api/mobile/v1/tasks/packing/'.$manifest['jobId'];
        $firstSession = $this->headers($operator);
        $newSession = $this->headers($operator);
        $otherSession = $this->headers($other);
        $scopes = collect($this->getJson('/api/mobile/v1/me', $firstSession)->assertOk()->json('capabilities'))
            ->firstWhere('key', 'packing.parcel.mixed')['scopes'];
        $this->assertSame($manifest['clientId'], $scopes[0]['clientId']);
        $this->assertSame($manifest['warehouseId'], $scopes[0]['warehouseId']);
        $this->getJson($path.'/parcel-context?limit=1', $firstSession)->assertOk()
            ->assertJsonPath('clientId', $manifest['clientId'])->assertJsonPath('warehouseId', $manifest['warehouseId'])
            ->assertJsonPath('orderReference', $manifest['reference'])->assertJsonPath('nextPage', 2)
            ->assertJsonPath('lines.0.id', $mixed[0]['lineId'])->assertJsonPath('lines.0.remainingUnits', 9);
        $this->getJson($path.'/parcel-context?limit=1&page=2', $firstSession)->assertOk()
            ->assertJsonPath('lines.0.id', $mixed[1]['lineId'])->assertJsonPath('lines.0.remainingUnits', 4);
        $this->assertPending($path, $firstSession, 0, 13);

        $mixedKey = (string) Str::uuid();
        $mixedReceipt = $this->postJson($path.'/parcels', self::SIZE + ['contents' => $mixed],
            $firstSession + ['Idempotency-Key' => $mixedKey])->assertOk()
            ->assertJsonPath('operationKey', $mixedKey)->assertJsonFragment($mixed[0])->assertJsonFragment($mixed[1])->json();
        $this->getJson($path.'/parcel-operations/'.$mixedKey, $newSession)->assertOk()->assertExactJson($mixedReceipt);
        $this->getJson($path.'/parcel-operations/'.$mixedKey, $otherSession)->assertNotFound();
        $this->postJson($path.'/parcels', self::SIZE + ['contents' => array_reverse($mixed)],
            $newSession + ['Idempotency-Key' => $mixedKey])->assertOk()->assertExactJson($mixedReceipt);
        $this->postJson($path.'/parcels', self::SIZE + $single, $newSession + ['Idempotency-Key' => $mixedKey])
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->getJson($path.'/parcel-context', $newSession)->assertOk()->assertJsonCount(1, 'lines')
            ->assertJsonPath('lines.0.id', $single['lineId'])->assertJsonPath('lines.0.remainingUnits', 6);
        $this->assertPending($path, $newSession, 1, 6);
        $this->postJson($path.'/parcels', self::SIZE + array_replace($single, ['quantityUnits' => 7]),
            $newSession + ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertDatabaseCount('packing_parcels', 1);

        $singleKey = (string) Str::uuid();
        $singleReceipt = $this->postJson($path.'/parcels', self::SIZE + $single,
            $newSession + ['Idempotency-Key' => $singleKey])->assertOk()
            ->assertJsonPath('lineId', $single['lineId'])->assertJsonPath('quantityUnits', 6)->json();
        $this->getJson($path.'/parcel-operations/'.$singleKey, $firstSession)->assertOk()->assertExactJson($singleReceipt);
        $this->assertNotSame($mixedReceipt['labelCode'], $singleReceipt['labelCode']);
        $ready = $this->getJson($path.'/confirmation-context', $newSession)->assertOk()
            ->assertJsonPath('parcels', 2)->assertJsonPath('state', 'pending')->assertJsonPath('remainingUnits', 0)
            ->json('precondition');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $ready);
        $closeKey = (string) Str::uuid();
        $close = $this->postJson($path.'/confirm', ['precondition' => $ready],
            $newSession + ['Idempotency-Key' => $closeKey])->assertOk()->assertJsonPath('state', 'packed')->json();
        $this->getJson($path.'/confirmation-operations/'.$closeKey, $firstSession)->assertOk()->assertExactJson($close);
        $this->getJson($path.'/confirmation-operations/'.$closeKey, $otherSession)->assertNotFound();

        $parcels = DB::table('packing_parcels')->where('id', $mixedReceipt['parcelId']);
        $original = $parcels->first();
        $reordered = array_reverse(json_decode($original->contents, true, flags: JSON_THROW_ON_ERROR), true);
        $parcels->update(['contents' => json_encode($reordered, JSON_THROW_ON_ERROR)]);
        $this->assertSame([
            'packingMixedRunPrepared' => true, 'packingMixedParcels' => 2, 'packingMixedUnits' => 13,
            'packingMixedClosures' => 1, 'packingMixedStockMovements' => 0, 'packingMixedDispatches' => 0,
        ], $fixture->audit($baseline, true));

        $reordered[$mixed[0]['lineId']]--;
        $parcels->update(['contents' => json_encode($reordered, JSON_THROW_ON_ERROR), 'weight_g' => 1199]);
        try {
            $fixture->audit($baseline, true);
            $this->fail('El auditor debe rechazar diferencias físicas y de saldo.');
        } catch (MobilePackingMixedAuditException $exception) {
            $this->assertSame(['packing.saldo_cero', 'bulto.1.contenido', 'bulto.1.peso'], $exception->failedChecks);
        }
        $parcels->update(['contents' => $original->contents, 'weight_g' => $original->weight_g]);
        $this->assertSame(2, $fixture->audit($baseline, true)['packingMixedParcels']);
        $this->assertSame(['packingMixedScopesRetired' => 3, 'packingMixedClientArchived' => true], $fixture->close());
        $this->getJson($path.'/parcel-operations/'.$mixedKey, $firstSession)->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('stock_reservations', 2);
        $this->assertDatabaseCount('goods_dispatches', 0);
    }

    private function assertPending(string $path, array $headers, int $parcels, int $units): void
    {
        $this->getJson($path.'/confirmation-context', $headers)->assertOk()->assertJsonPath('state', 'pending')
            ->assertJsonPath('parcels', $parcels)->assertJsonPath('precondition', null)->assertJsonPath('remainingUnits', $units);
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
