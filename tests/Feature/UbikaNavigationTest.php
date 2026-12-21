<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\WmsNavigation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UbikaNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_existing_destinations_keep_their_role_boundaries(): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $expected = [
            'stock' => 10, 'stock-inventory' => 10, 'bookings' => 10, 'solicitudes' => 10,
            'stock-relocations' => 20, 'items' => 20, 'locations' => 20, 'panel-turno' => 20,
            'bookings-calendar' => 20, 'merchandise-request-forecast' => 20,
            'entradas' => 20, 'labels' => 20, 'salidas' => 20, 'operaciones-diarias' => 20,
            'dispatch-manifests' => 20, 'deca' => 20, 'deca-quick' => 20, 'trazabilidad' => 20,
            'almacenes' => 20, 'proveedores' => 20,
            'clientes' => 30, 'albaranes-gestion' => 30, 'usuarios' => 30,
            'access-requests' => 30, 'auditoria' => 30,
            'stock-adjustments' => 40, 'backups' => 40,
        ];
        foreach (Role::all() as $role) {
            $user = User::factory()->create(['role_id' => $role->id, 'client_id' => $role->level === 10 ? $client->id : null]);
            $modules = collect(WmsNavigation::allVisibleModulesForUser($user))->keyBy('key');
            foreach ($expected as $key => $minimum) {
                $this->assertSame($role->level >= $minimum, $modules->has($key), $role->slug.' / '.$key);
            }
            $this->assertSame($role->level === 10, $modules->has('mis-albaranes'));
            foreach ($modules as $module) {
                $this->assertTrue(Route::has($module['display_route']));
            }
            $dashboard = $this->actingAs($user)->get(route('dashboard'));
            if ($role->slug === Role::OPERARIO) {
                $dashboard->assertRedirect(route('pda.terminal'));
            } else {
                $dashboard->assertOk()->assertSee('Saltar al contenido')->assertSee('id="main-content"', false);
            }
        }
    }

    public function test_active_section_and_current_link_follow_the_existing_orders_route(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['role_id' => Role::where('slug', Role::ALMACEN)->firstOrFail()->id]);
        $response = $this->actingAs($user)->get(route('merchandise-requests.index'))->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $current = $xpath->query('//nav//a[@aria-current="page"]');
        $this->assertCount(1, $current);
        $this->assertSame(route('merchandise-requests.index'), $current->item(0)->getAttribute('href'));
        $this->assertSame(1, $xpath->query('//nav//details[@open]')->length);
        $response->assertDontSee('Devoluciones')->assertDontSee('Conexiones')->assertDontSee('PDA');
    }

    public function test_client_cannot_reach_internal_receipts_or_configuration(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create([
            'role_id' => Role::where('slug', Role::CLIENTE)->firstOrFail()->id,
            'client_id' => Client::factory()->create()->id,
        ]);
        $this->actingAs($user)->get(route('goods-receipts.index'))->assertForbidden();
        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('client-goods-receipts.index'))->assertOk();
    }

    public function test_transport_lists_only_existing_destinations_and_preserves_route_authorization(): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['active' => true]);
        $customer = User::factory()->withRole(Role::where('slug', Role::CLIENTE)->firstOrFail())->for($client)->create();

        $this->assertNotContains('transport', array_column(WmsNavigation::sectionsForUser($customer), 'key'));
        foreach (['dispatch-manifests.index', 'deca.index', 'deca.quick'] as $route) {
            $this->actingAs($customer)->get(route($route))->assertForbidden();
        }

        $operator = User::factory()->withRole(Role::where('slug', Role::ALMACEN)->firstOrFail())->for($client)->create(['active' => true]);
        $sections = collect(WmsNavigation::sectionsForUser($operator))->keyBy('key');
        $this->assertSame(['dispatch-manifests.index', 'deca.index', 'deca.quick'], array_column($sections['transport']['children'], 'route'));
        $this->assertSame(['merchandise-requests.index', 'merchandise-requests.forecast.index', 'dispatches.index'], array_column($sections['orders']['children'], 'route'));

        $response = $this->actingAs($operator)->get(route('dispatch-manifests.index'))->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $current = $xpath->query('//nav//details[@open]//a[@aria-current="page"]');
        $this->assertCount(1, $current);
        $this->assertSame(route('dispatch-manifests.index'), $current->item(0)->getAttribute('href'));

        $warehouse = Warehouse::factory()->create(['active' => true]);
        $this->get(route('dispatch-manifests.index', ['scope' => $client->id.'-'.$warehouse->id]))->assertNotFound();
    }
}
