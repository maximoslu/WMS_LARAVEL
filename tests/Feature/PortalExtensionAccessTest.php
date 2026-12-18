<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PortalExtensionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_buyer_portal_has_no_public_access_page(): void
    {
        config(['wms.buyer_portal_enabled' => false, 'integrations.lab_enabled' => true]);

        $this->get(route('buyer-portal.access'))->assertNotFound();
        $this->get(route('buyer-portal.operation'))->assertNotFound();
        $this->post(route('buyer-portal.authenticate'), ['buyer_access_code' => 'ficticio'])->assertNotFound();
    }

    public function test_integration_routes_and_links_require_an_installed_enabled_module_and_explicit_delegation(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $role = Role::query()->where('slug', Role::CLIENTE)->firstOrFail();
        $atlas = Client::factory()->create();
        $owner = User::factory()->withRole($role)->for($atlas)->create();
        $delegate = User::factory()->withRole($role)->for($atlas)->create(['portal_permissions' => ['integrations']]);
        $restricted = User::factory()->withRole($role)->for($atlas)->create(['portal_permissions' => ['reports']]);
        $remote = User::factory()->withRole($role)->for(Client::factory())->create();
        $routeName = 'client-portal.integrations.u08-test';
        config([
            'integrations.lab_enabled' => true,
            'wms.portal_extensions.integrations.route' => $routeName,
            'wms.portal_extensions.integrations.enabled' => true,
        ]);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertDontSee('Tiendas e integraciones');

        Route::get('/fixture-u08-integrations', fn () => 'Ruta instalada')
            ->middleware(['web', 'auth', 'can:client-portal.integrations'])
            ->name($routeName);
        Route::getRoutes()->refreshNameLookups();

        $url = route($routeName);
        $this->get(route('dashboard'))->assertOk()->assertSee('Tiendas e integraciones');
        $this->get($url)->assertOk();

        $this->actingAs($delegate)->get(route('client-portal.delegate'))->assertOk()->assertSee('Tiendas e integraciones');
        $this->get($url)->assertOk();
        $this->actingAs($restricted)->get(route('client-portal.delegate'))->assertOk()->assertDontSee('Tiendas e integraciones');
        $this->get($url)->assertForbidden();

        $remote->client->update(['active' => false]);
        $this->actingAs($remote)->get($url)->assertForbidden();

        config(['wms.portal_extensions.integrations.enabled' => false]);
        $this->actingAs($owner)->get($url)->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Tiendas e integraciones');
        $this->actingAs($delegate)->get($url)->assertForbidden();
    }
}
