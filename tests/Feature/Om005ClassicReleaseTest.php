<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class Om005ClassicReleaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_classic_routes_remain_available_and_laboratory_routes_stay_closed_in_production_mode(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $administrator = User::factory()
            ->for(Role::query()->where('slug', Role::ADMINISTRACION)->sole())
            ->create();
        $customer = User::factory()
            ->for(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->for(Client::factory())
            ->create();

        $this->app->instance('env', 'production');
        config([
            'integrations.lab_enabled' => true,
            'training.enabled' => true,
            'wms.picking_laboratory' => true,
            'wms.portal_extensions.integrations.enabled' => true,
        ]);

        $this->actingAs($administrator)->get(route('goods-receipts.index'))->assertOk();
        $this->get(route('dispatches.index'))->assertOk();
        $this->get(route('lab.joint'))->assertNotFound();
        $this->get(route('picking.index'))->assertNotFound();
        $this->get(route('picking.exceptions.index'))->assertNotFound();
        $this->get(route('integration-admin.index'))->assertNotFound();
        $this->get(route('training.index'))->assertNotFound();
        $this->getJson('/api/v1/items')->assertNotFound();

        $this->actingAs($customer)->get(route('merchandise-requests.create'))->assertOk();
        $this->get(route('stock.index'))->assertOk();
        $this->get(route('client-portal.integrations.index'))->assertNotFound();

        $this->artisan('integrations:work')->assertExitCode(1);
        $this->artisan('integrations:reconcile')->assertExitCode(1);
        $this->artisan('wms:picking-replenishments:plan')
            ->expectsOutput('0 reposiciones planificadas.')->assertSuccessful();
        $this->artisan('wms:inventory-counts:generate')
            ->expectsOutput('0 recuentos cíclicos creados.')->assertSuccessful();
        $this->artisan('wms:inventory-counts:picking-shortages')
            ->expectsOutput('0 recuentos por faltantes de picking creados.')->assertSuccessful();
        $this->artisan('wms:portal-reports:generate')
            ->expectsOutput('Informes generados: 0')->assertSuccessful();

        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
