<?php

declare(strict_types=1);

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
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileLocationCapacityLabFixture;
use Tests\TestCase;

final class MobileLocationCapacityLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    private MobileLocationCapacityLabFixture $fixture;

    private User $owner;

    private User $control;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        Queue::fake();
        config(['mobile.variant' => 'grouped', 'mobile.location_capacity' => true]);
        $this->owner = $this->account('administracion', Role::ADMINISTRACION);
        $this->control = $this->account('almacen', Role::ALMACEN);
        $this->fixture = new MobileLocationCapacityLabFixture('RL30DECABCD');
    }

    public function test_cohort_uses_canonical_receipts_and_accreditation_and_retires_only_its_scopes(): void
    {
        $other = Warehouse::factory()->for(Client::factory()->state(['active' => true]))->create(['active' => true]);
        $otherScope = OperationalTaskScope::query()->create([
            'client_id' => $other->client_id, 'warehouse_id' => $other->id, 'user_id' => $this->owner->id, 'enabled' => true,
        ]);
        $cohort = $this->fixture->seed();
        $this->assertSame($this->owner->email, $cohort['ownerLogin']);
        $this->assertSame($this->control->email, $cohort['controlLogin']);
        $pair = ['clientId' => $cohort['clientId'], 'warehouseId' => $cohort['warehouseId']];
        $shared = ['warehouseId' => $cohort['sharedWarehouseId']] + $pair;
        $url = fn (array $parameters): string => '/api/mobile/v1/executive/location-capacity?'.http_build_query($parameters);

        $this->authenticate($this->owner);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['warehouseId' => $pair['warehouseId']])
            ->assertJsonMissing(['warehouseId' => $shared['warehouseId']]);
        $this->getJson($url($pair + ['query' => strtolower($cohort['query']), 'limit' => 1]))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('nextPage', 2)->assertJsonPath('items.0.code', $cohort['knownCode'])
            ->assertJsonPath('items.0.status', 'attention')->assertJsonPath('items.0.occupiedPercent', '75')
            ->assertJsonPath('items.0.metrics.logisticUnits', ['applicable' => true, 'total' => '24', 'occupied' => '18', 'available' => '6', 'committed' => '0']);
        $this->getJson($url($pair + ['page' => 2, 'limit' => 1]))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('nextPage', null)->assertJsonPath('items.0.code', $cohort['pendingCode'])
            ->assertJsonPath('items.0.status', 'pending')->assertJsonPath('items.0.occupiedPercent', null)
            ->assertJsonPath('items.0.metrics.logisticUnits', ['applicable' => true, 'total' => '24', 'occupied' => null, 'available' => null, 'committed' => '0']);
        $this->getJson($url($pair + ['query' => $cohort['pendingCode']]))->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.code', $cohort['pendingCode']);
        $this->getJson($url($shared))->assertNotFound()->assertJsonMissingPath('items');

        $this->authenticate($this->control);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'location-capacity.read']);
        $this->getJson($url($pair))->assertForbidden()->assertJsonMissingPath('items');

        $audit = $this->fixture->audit($cohort['sha256']);
        $this->assertSame([
            'stockUnits' => 210, 'receiptMovements' => 2, 'designerEvents' => 2, 'reservations' => 0,
            'putaways' => 0, 'newStockWrites' => 0, 'newOperationalAuditEvents' => 0, 'sha256' => $cohort['sha256'],
        ], $audit);
        $this->assertSame(['retiredScopes' => 3, 'clientArchived' => true], $this->fixture->close());
        $this->assertSame(['retiredScopes' => 0, 'clientArchived' => true], $this->fixture->close());
        $this->assertTrue($otherScope->refresh()->enabled);
        $this->assertTrue($this->owner->refresh()->active);
        $this->assertDatabaseCount('inventory_movements', 2);

        $this->authenticate($this->owner);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['warehouseId' => $pair['warehouseId']]);
        $this->getJson($url($pair))->assertNotFound()->assertJsonMissingPath('items');
    }

    public function test_audit_surfaces_mutation_and_close_preserves_the_evidence(): void
    {
        $cohort = $this->fixture->seed();
        DB::table('location_capacity_settings')->whereIn('location_id', DB::table('locations')
            ->select('id')->where('warehouse_id', $cohort['warehouseId']))->increment('version');

        try {
            $this->fixture->audit($cohort['sha256']);
            $this->fail('Se debe rechazar una huella cambiada.');
        } catch (RuntimeException $exception) {
            $this->assertSame('La cohorte cambió tras las consultas de capacidad.', $exception->getMessage());
        }

        $this->assertSame(['retiredScopes' => 3, 'clientArchived' => true], $this->fixture->close());
        $this->assertDatabaseCount('stock_pallets', 2);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertSame(2, DB::table('location_capacity_settings')->where('version', 3)->count());
        $this->expectExceptionMessage('Conserva la cohorte de capacidad existente');
        $this->fixture->seed();
    }

    private function account(string $local, string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['email' => $local.'@mobile-lab.test', 'client_id' => null, 'active' => true]);
    }

    private function authenticate(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }
}
