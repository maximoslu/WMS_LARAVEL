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
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileExecutiveClientDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/mobile/v1/executive/clients';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.executive_client_directory' => true]);
    }

    public function test_administration_reads_only_current_scoped_clients_with_minimum_projection(): void
    {
        $allowed = Client::factory()->create(['name' => 'A% Depósito', 'code' => 'SCOPE-A', 'delivery_city' => 'Madrid', 'delivery_country' => 'España']);
        $foreign = Client::factory()->create(['name' => 'B Depósito', 'code' => 'SCOPE-B']);
        $inactive = Client::factory()->inactive()->create(['name' => 'C Depósito', 'code' => 'SCOPE-C']);
        $dismissedWarehouse = Client::factory()->create(['name' => 'D Depósito', 'code' => 'SCOPE-D']);
        $admin = $this->actor(Role::ADMINISTRACION);
        $scope = $this->grant($admin, $allowed);
        $this->grant($admin, $inactive);
        $this->grant($admin, $dismissedWarehouse, false);
        $this->signIn($admin);

        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonFragment(['key' => 'executive.clients.read']);
        $this->getJson(self::PATH.'?limit=1')->assertOk()->assertExactJson([
            'items' => [[
                'clientId' => (string) $allowed->id, 'name' => 'A% Depósito', 'code' => 'SCOPE-A',
                'city' => 'Madrid', 'country' => 'España',
            ]],
            'page' => 1,
            'nextPage' => null,
        ]);
        $this->getJson(self::PATH.'?query=SCOPE-B')->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::PATH.'?query=%25')->assertOk()->assertJsonPath('items.0.clientId', (string) $allowed->id);
        $this->getJson(self::PATH.'?clientId='.$foreign->id)->assertUnprocessable();
        $scope->update(['enabled' => false]);
        $this->getJson(self::PATH)->assertForbidden()->assertJsonMissingPath('items');
        $this->assertDatabaseCount('clients', 4);
    }

    public function test_global_direction_can_page_and_search_active_clients_without_exposing_contacts(): void
    {
        $first = Client::factory()->create(['name' => 'A Dirección', 'code' => 'D-A', 'delivery_city' => 'Madrid']);
        $second = Client::factory()->create(['name' => 'B Dirección', 'code' => 'D-B', 'delivery_city' => 'Valencia']);
        Client::factory()->inactive()->create(['name' => 'C Dirección', 'code' => 'D-C']);
        $this->signIn($this->actor(Role::SUPERADMIN));

        $this->getJson(self::PATH.'?limit=1')->assertOk()->assertJsonPath('items.0.clientId', (string) $first->id)->assertJsonPath('nextPage', 2);
        $this->getJson(self::PATH.'?limit=1&page=2')->assertOk()->assertJsonPath('items.0.clientId', (string) $second->id)->assertJsonPath('nextPage', null);
        $this->getJson(self::PATH.'?query=valencia')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.clientId', (string) $second->id)->assertJsonMissingPath('items.0.email')
            ->assertJsonMissingPath('items.0.delivery_address');
        $this->getJson(self::PATH.'?query=_')->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::PATH.'?page=1001')->assertUnprocessable();
        $this->getJson(self::PATH.'?limit=51')->assertUnprocessable();
    }

    public function test_does_not_grant_the_catalog_to_other_roles_or_outside_the_flag(): void
    {
        $client = Client::factory()->create();
        $this->getJson(self::PATH)->assertUnauthorized();
        $operator = $this->actor(Role::ALMACEN);
        $this->grant($operator, $client);
        foreach ([$operator, $this->actor(Role::CLIENTE, $client->id)] as $actor) {
            $this->signIn($actor);
            $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'executive.clients.read']);
            $this->getJson(self::PATH)->assertForbidden();
        }
        $this->signIn($this->actor(Role::SUPERADMIN));
        config(['mobile.executive_client_directory' => false]);
        $this->getJson('/api/mobile/v1/me')->assertOk()->assertJsonMissing(['key' => 'executive.clients.read']);
        $this->getJson(self::PATH)->assertNotFound();
    }

    private function actor(string $role, ?int $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client]);
    }

    private function grant(User $actor, Client $client, bool $warehouseActive = true): OperationalTaskScope
    {
        $warehouse = Warehouse::factory()->create(['client_id' => $client->id, 'active' => $warehouseActive]);

        return OperationalTaskScope::query()->create([
            'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
    }

    private function signIn(User $actor): void
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);
    }
}
