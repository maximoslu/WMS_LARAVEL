<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\MobilePackingLabFixture;
use Tests\TestCase;

final class MobilePackingLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    private MobilePackingLabFixture $fixture;

    private User $operator;

    private User $other;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        $this->client = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $this->actor('aurora', Role::CLIENTE, $this->client);
        $this->actor('administracion', Role::ADMINISTRACION);
        $this->operator = $this->actor('almacen', Role::ALMACEN);
        $this->other = $this->actor('almacen2', Role::ALMACEN);
        $this->fixture = new MobilePackingLabFixture('RL30DEC32F5');
    }

    public function test_fixture_provides_exact_read_scopes_with_one_parcel_and_keeps_the_blind_count_scope(): void
    {
        $manifest = $this->fixture->seed();
        $blindWarehouse = Warehouse::factory()->for($this->client)->create(['code' => 'MOB-RL30DEC32F5-INV', 'active' => true]);
        $blindScope = OperationalTaskScope::query()->create([
            'client_id' => $this->client->id, 'warehouse_id' => $blindWarehouse->id,
            'user_id' => $this->operator->id, 'enabled' => true,
        ]);
        $path = '/api/mobile/v1/tasks/packing';
        $firstId = $manifest['packingId'];
        $otherId = $manifest['packingOtherId'];
        $this->authenticate($this->operator);
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => false]);
        $this->getJson($path)->assertNotFound();

        config(['mobile.packing_read' => true]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'packing.read']);
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $firstId)->assertJsonMissing(['id' => $otherId]);
        $this->getJson($path.'/'.$firstId)->assertOk()->assertJsonPath('status', 'pending')
            ->assertJsonPath('reference', $manifest['packingReference'])
            ->assertJsonPath('parcels', 1)->assertJsonPath('remainingUnits', 5);
        $this->getJson($path.'/'.$otherId)->assertNotFound();

        $this->authenticate($this->other);
        $this->getJson($path.'/'.$firstId)->assertNotFound();
        $this->getJson($path.'/'.$otherId)->assertOk()->assertJsonPath('reference', $manifest['packingOtherReference']);

        $this->assertSame(0, $this->fixture->audit($manifest['packingAuditSha256'])['packingWrites']);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('packing_parcels', 1);
        $closed = $this->fixture->close($manifest['packingAuditSha256']);
        $this->assertSame(2, $closed['packingScopesRetired']);
        $this->assertSame(2, $closed['packingOrdersCancelled']);
        $this->assertDatabaseHas('operational_task_scopes', ['id' => $blindScope->id, 'enabled' => true]);
        $this->assertDatabaseHas('packing_profiles', ['warehouse_id' => $manifest['packingWarehouseId'], 'enabled' => false]);
        $this->assertDatabaseCount('packing_parcels', 1);
        $this->authenticate($this->operator);
        $this->getJson($path.'/'.$firstId)->assertNotFound();
    }

    public function test_fixture_audit_detects_a_changed_parcel_without_a_count_change(): void
    {
        $manifest = $this->fixture->seed();
        DB::table('packing_parcels')->where('packing_job_id', $manifest['packingId'])->update(['weight_g' => 51]);
        $this->assertDatabaseCount('packing_parcels', 1);

        try {
            $this->fixture->audit($manifest['packingAuditSha256']);
            $this->fail('La auditoría debía detectar la alteración del bulto.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Cambió la cohorte sintética de packing', $exception->getMessage());
        }

        $closed = $this->fixture->close($manifest['packingAuditSha256']);
        $this->assertSame(2, $closed['packingScopesRetired']);
        $this->assertSame(0, $closed['packingOrdersCancelled']);
        $this->assertDatabaseHas('packing_parcels', ['packing_job_id' => $manifest['packingId'], 'weight_g' => 51]);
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
            ['id' => 'fixture-packing-'.$actor->id, 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }
}
