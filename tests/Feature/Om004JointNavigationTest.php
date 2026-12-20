<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class Om004JointNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_walkthrough_links_the_new_screens_only_for_laboratory_administration(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $administrator = User::factory()->for(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $customer = User::factory()
            ->for(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->for(Client::factory())
            ->create();

        config(['wms.picking_laboratory' => false]);
        $this->actingAs($administrator)->get(route('lab.joint'))->assertNotFound();

        config(['wms.picking_laboratory' => true]);
        $this->actingAs($customer)->get(route('lab.joint'))->assertForbidden();
        $walkthrough = $this->actingAs($administrator)->get(route('lab.joint'))->assertOk();

        $destinations = [
            route('picking.exceptions.index'),
            route('logistics-billing.incidents'),
            route('shift-board.index', ['queue' => 'open']),
            route('shift-board.index', ['queue' => 'exceptions']),
            route('clients.create'),
        ];
        foreach ($destinations as $url) {
            $walkthrough->assertSee($url);
            $this->get($url)->assertOk();
        }
    }
}
