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
use Tests\Support\MobilePackingVoidAuditException;
use Tests\Support\MobilePackingVoidFixture;
use Tests\TestCase;

final class MobilePackingVoidFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_corrects_one_canonical_parcel_and_keeps_its_label_sibling_and_external_stock_history(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_parcel_void' => true,
            'wms.picking_laboratory' => true,
        ]);
        $this->seed(RoleSeeder::class);
        $this->actor('administracion', Role::ADMINISTRACION);
        $owner = $this->actor('almacen', Role::ALMACEN);
        $control = $this->actor('almacen2', Role::ALMACEN);
        $fixture = new MobilePackingVoidFixture('RL31DEC38B1');
        $manifest = $fixture->seed();
        $proof = $manifest['baseline'];
        $this->assertSame(0, $fixture->audit($proof, false)['packingVoidRemainingUnits']);
        $path = '/api/mobile/v1/tasks/packing/'.$manifest['jobId'];
        $otherPath = '/api/mobile/v1/tasks/packing/'.$manifest['otherJobId'];
        $ownerHeaders = $this->headers($owner);
        $controlHeaders = $this->headers($control);
        $newSession = $this->headers($owner);
        $capabilities = $this->getJson('/api/mobile/v1/me', $ownerHeaders)->assertOk()
            ->assertJsonMissing(['key' => 'packing.confirm'])->assertJsonMissing(['key' => 'packing.parcel.create'])->json('capabilities');
        $scope = collect($capabilities)->firstWhere('key', 'packing.parcel.void')['scopes'];
        $this->assertCount(1, $scope);
        $this->assertSame([$manifest['clientId'], $manifest['warehouseId']], [$scope[0]['clientId'], $scope[0]['warehouseId']]);
        $this->getJson($otherPath.'/parcel-corrections', $ownerHeaders)->assertNotFound();
        $this->getJson($path.'/parcel-corrections', $controlHeaders)->assertNotFound();
        $this->getJson($otherPath.'/parcel-corrections', $controlHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.units', 13);
        $this->getJson($path, $ownerHeaders)->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('remainingUnits', 0);
        $this->getJson($path.'/parcel-corrections', $ownerHeaders)->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.parcelId', $manifest['parcelId'])
            ->assertJsonPath('items.1.parcelId', $manifest['otherParcelId'])
            ->assertJsonPath('items.1.code', $manifest['otherLabelCode']);
        $lookup = $path.'/parcel-corrections?code='.$manifest['labelCode'];
        $precondition = $this->getJson($lookup, $ownerHeaders)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.parcelId', $manifest['parcelId'])
            ->assertJsonPath('items.0.units', 7)->json('items.0.precondition');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $precondition);
        $key = (string) Str::uuid();
        $command = $path.'/parcels/'.$manifest['parcelId'].'/void';
        $body = ['code' => $manifest['labelCode'], 'precondition' => $precondition];
        $this->postJson($command, array_replace($body, ['precondition' => str_repeat('0', 64)]),
            $ownerHeaders + ['Idempotency-Key' => $key])->assertConflict();
        $this->assertSame(0, $fixture->audit($proof, false)['packingVoidReceipts']);

        $result = $this->postJson($command, $body, $ownerHeaders + ['Idempotency-Key' => $key])->assertOk()->json();
        $receiptPath = $path.'/parcel-void-operations/'.$key;
        $this->getJson($receiptPath, $newSession)->assertOk()->assertExactJson($result)
            ->assertJsonPath('parcelId', $manifest['parcelId'])->assertJsonPath('code', $manifest['labelCode'])
            ->assertJsonPath('operationKey', $key)->assertJsonPath('returnedUnits', 7)->assertJsonPath('state', 'voided');
        $this->getJson($receiptPath, $controlHeaders)->assertNotFound();
        $this->postJson($command, $body, $newSession + ['Idempotency-Key' => $key])->assertOk()->assertExactJson($result);
        $this->postJson($command, $body, $newSession + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->getJson($lookup, $newSession)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($path.'/parcel-corrections', $newSession)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.code', $manifest['otherLabelCode'])->assertJsonPath('items.0.units', 6);
        $this->getJson($path, $newSession)->assertOk()->assertJsonPath('status', 'pending')
            ->assertJsonPath('remainingUnits', 7)->assertJsonPath('parcels', 1);

        $this->assertSame([
            'packingVoidJobs' => 2, 'packingVoidHistoricalRows' => 2,
            'packingVoidActiveParcels' => 1, 'packingVoidRemainingUnits' => 7,
            'packingVoidEvents' => 1, 'packingVoidReceipts' => 1,
            'packingVoidStockMovements' => 0, 'packingVoidDispatches' => 0, 'packingVoidManifests' => 0,
        ], $fixture->audit($proof, true));
        $untouched = DB::table('packing_parcels')->where('id', $manifest['otherParcelId']);
        $before = $untouched->value('weight_g');
        $untouched->update(['weight_g' => $before + 1]);
        try {
            $fixture->audit($proof, true);
            $this->fail('El auditor debe rechazar cambios en el bulto intacto.');
        } catch (MobilePackingVoidAuditException $exception) {
            $this->assertSame(['titular.bultos'], $exception->failedChecks);
        }
        $untouched->update(['weight_g' => $before]);

        $this->assertSame(['packingVoidScopesRetired' => 4, 'packingVoidClientsArchived' => 2], $fixture->close());
        $this->getJson($receiptPath, $ownerHeaders)->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertDatabaseCount('stock_reservations', 4);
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
