<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\MobileShipmentDetailLabFixture;
use Tests\TestCase;

final class MobileShipmentDetailLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    private MobileShipmentDetailLabFixture $fixture;

    private User $aurora;

    private User $brisa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        $aurora = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $brisa = Client::factory()->create(['code' => 'MOB-BRISA', 'active' => true]);
        $this->aurora = $this->actor('aurora', Role::CLIENTE, $aurora);
        $this->brisa = $this->actor('brisa', Role::CLIENTE, $brisa);
        $this->actor('administracion', Role::ADMINISTRACION);
        $this->fixture = new MobileShipmentDetailLabFixture('RL30DEC32F7');
    }

    public function test_shipment_fixture_keeps_reads_scoped_and_retires_both_owner_lists(): void
    {
        $manifest = $this->fixture->seed();
        $path = '/api/mobile/v1/shipments';
        $own = $path.'/'.$manifest['shipmentId'];
        $other = $path.'/'.$manifest['shipmentOtherId'];
        $this->authenticate($this->aurora);
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $manifest['shipmentId'])->assertJsonPath('items.0.reference', $manifest['shipmentReference']);
        $this->getJson($own.'?limit=1')->assertOk()->assertJsonPath('items.0.sku', $manifest['shipmentSku'])
            ->assertJsonPath('items.0.loadedUnits', 16)->assertJsonPath('nextPage', 2);
        $this->getJson($own.'?limit=1&page=2')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.loadedUnits', null)->assertJsonPath('nextPage', null);
        $this->getJson($other)->assertNotFound();

        $this->authenticate($this->brisa);
        $this->getJson($own)->assertNotFound();
        $this->getJson($other)->assertOk()->assertJsonPath('shipment.reference', $manifest['shipmentOtherReference']);

        $this->assertSame([
            'shipmentRows' => 2, 'shipmentLoadedUnits' => 16, 'shipmentStockWrites' => 0, 'shipmentEvidenceWrites' => 0,
        ], $this->fixture->audit($manifest['shipmentAuditSha256']));
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('dispatch_manifest_shipments', 0);
        $this->assertDatabaseCount('deca_documents', 0);
        $this->assertSame(2, $this->fixture->close()['shipmentRowsRetired']);
        $this->assertSame(0, $this->fixture->close()['shipmentRowsRetired']);

        $this->getJson($path)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($other)->assertNotFound();
        $this->authenticate($this->aurora);
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($own)->assertNotFound();
        $this->assertDatabaseCount('goods_dispatches', 2);
        $this->assertDatabaseHas('goods_dispatch_lines', [
            'sku' => $manifest['shipmentSku'], 'loaded_pallets' => 1, 'loaded_partial_units' => 4,
        ]);
    }

    public function test_audit_detects_changed_load_and_close_preserves_the_line(): void
    {
        $manifest = $this->fixture->seed();
        DB::table('goods_dispatch_lines')->where('sku', $manifest['shipmentSku'])->update(['loaded_partial_units' => 5]);

        try {
            $this->fixture->audit($manifest['shipmentAuditSha256']);
            $this->fail('La auditoría debía detectar la alteración de carga.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Cambió la expedición sintética', $exception->getMessage());
        }

        $this->assertSame(2, $this->fixture->close()['shipmentRowsRetired']);
        $this->assertDatabaseHas('goods_dispatch_lines', ['sku' => $manifest['shipmentSku'], 'loaded_partial_units' => 5]);
    }

    public function test_close_rejects_a_shipment_with_delivery_evidence(): void
    {
        $manifest = $this->fixture->seed();
        GoodsDispatch::query()->where('dispatch_number', $manifest['shipmentReference'])->update(['delivery_note_sent_at' => now()]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('requiere conciliación');
        $this->fixture->close();
    }

    private function actor(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'active' => true, 'client_id' => $client?->id, 'email' => $name.'@mobile-lab.test',
        ]);
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => 'fixture-expedicion-'.$actor->id, 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }
}
