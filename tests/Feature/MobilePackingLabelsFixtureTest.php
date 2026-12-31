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
use Tests\Support\MobilePackingLabelsAuditException;
use Tests\Support\MobilePackingLabelsFixture;
use Tests\TestCase;

final class MobilePackingLabelsFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_packed_fixture_serves_only_active_labels_from_each_exact_scope_without_writes(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config([
            'mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_labels_read' => true,
            'mobile.packing_parcel' => false, 'mobile.packing_confirm' => false, 'wms.picking_laboratory' => true,
        ]);
        $this->seed(RoleSeeder::class);
        $this->actor('administracion', Role::ADMINISTRACION);
        $owner = $this->actor('almacen', Role::ALMACEN);
        $control = $this->actor('almacen2', Role::ALMACEN);

        $fixture = new MobilePackingLabelsFixture('RL31DEC35A1');
        $manifest = $fixture->seed();
        $path = '/api/mobile/v1/tasks/packing/'.$manifest['jobId'].'/parcel-labels';
        $otherPath = '/api/mobile/v1/tasks/packing/'.$manifest['otherJobId'].'/parcel-labels';
        $ownerHeaders = $this->headers($owner);
        $controlHeaders = $this->headers($control);

        $account = $this->getJson('/api/mobile/v1/me', $ownerHeaders)->assertOk()
            ->assertJsonMissing(['key' => 'packing.parcel.create'])->assertJsonMissing(['key' => 'packing.confirm'])->json();
        $capability = collect($account['capabilities'])->firstWhere('key', 'packing.labels.read');
        $this->assertSame([$manifest['clientId']], $capability['clientIds']);
        $this->assertSame([$manifest['warehouseId']], $capability['warehouseIds']);

        $context = [
            'jobId' => $manifest['jobId'], 'orderReference' => $manifest['reference'],
            'clientId' => $manifest['clientId'], 'warehouseId' => $manifest['warehouseId'],
        ];
        $this->getJson($path.'?page=1&limit=1', $ownerHeaders)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson($context + ['items' => [$manifest['labels'][0]], 'page' => 1, 'nextPage' => 2])
            ->assertDontSee($manifest['voidedCode'])->assertJsonPath('items.0.units', 7)->assertJsonPath('items.0.weightGrams', 1200);
        $this->getJson($path.'?page=2&limit=1', $ownerHeaders)->assertOk()
            ->assertExactJson($context + ['items' => [$manifest['labels'][1]], 'page' => 2, 'nextPage' => null])
            ->assertDontSee($manifest['voidedCode'])->assertJsonPath('items.0.units', 6)->assertJsonPath('items.0.heightMm', 22);
        $this->getJson($path.'?page=3&limit=1', $ownerHeaders)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($otherPath, $ownerHeaders)->assertNotFound();
        $this->getJson($path, $controlHeaders)->assertNotFound();
        $this->getJson($otherPath, $controlHeaders)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('orderReference', $manifest['otherReference'])->assertJsonPath('items.0.units', 13);
        $this->postJson('/api/mobile/v1/tasks/packing/'.$manifest['jobId'].'/parcels', [], $ownerHeaders)->assertNotFound();

        $this->assertSame(
            ['packingLabelsJobs' => 2, 'packingLabelsActive' => 2, 'packingLabelsVoided' => 1, 'packingLabelsWrites' => 0],
            $fixture->audit($manifest['baseline']),
        );
        $parcel = DB::table('packing_parcels')->where('code', $manifest['voidedCode']);
        $voided = $parcel->first();
        $parcel->update(['voided_at' => null]);
        try {
            $fixture->audit($manifest['baseline']);
            $this->fail('El auditor debe rechazar cambios en la anulación y en el saldo.');
        } catch (MobilePackingLabelsAuditException $exception) {
            $this->assertContains('titular.bultos', $exception->failedChecks);
            $this->assertContains('titular.bultos_anulados', $exception->failedChecks);
            $this->assertContains('titular.saldo', $exception->failedChecks);
        }
        $parcel->update(['voided_at' => $voided->voided_at]);
        $this->assertSame(['packingLabelsScopesRetired' => 4, 'packingLabelsClientsArchived' => 2], $fixture->close());
        $this->getJson($path, $ownerHeaders)->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertDatabaseCount('stock_reservations', 4);
        $this->assertDatabaseCount('goods_dispatches', 0);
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
