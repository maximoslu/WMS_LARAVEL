<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\DailyOperations\LogisticsBilling;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BillingSimulationNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_direction_opens_the_simulator_and_the_quote_keeps_its_inputs_in_view(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create();
        $admin = User::factory()->for($client)
            ->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $service = DB::table('billing_services')->where('code', 'DISPATCH')->sole();
        app(LogisticsBilling::class)->addRate($client, $service, [
            'valid_from' => '2026-11-18', 'unit' => 'movement', 'price' => '7,35',
            'minimum' => '0', 'round_step' => '1', 'surcharge' => '0',
        ], $admin);

        $filter = ['client_id' => $client->id, 'month' => '2026-11'];
        $billing = route('logistics-billing.index', $filter);
        $simulator = $billing.'#simular-tarifa';
        $dashboard = $this->actingAs($admin)->get(route('executive.index', [
            'client_id' => $client->id, 'from' => '2026-11', 'to' => '2026-11',
        ]))->assertOk();

        $draft = $this->get($billing)->assertOk();
        $quote = $this->post(route('logistics-billing.simulate'), $filter + [
            'date' => '2026-11-18', 'service_code' => $service->code, 'unit' => 'movement', 'quantity' => '2',
        ])->assertSessionHasNoErrors();
        $result = $this->get($billing)->assertOk();
        $this->assertDatabaseCount('billing_operations', 0);
        $this->assertDatabaseCount('billing_periods', 0);

        $draft->assertSee('id="simular-tarifa"', false);
        $dashboard->assertSee($simulator)->assertSee('el simulador de U09');
        $quote->assertRedirect($simulator);
        $result->assertSee('Escenario estimado')
            ->assertSee('14,70 €')->assertSee('value="2026-11-18"', false)
            ->assertSee('value="DISPATCH" selected', false)
            ->assertSee('value="movement" selected', false)
            ->assertSee('name="quantity" value="2"', false);

        $this->post(route('logistics-billing.simulate'), $filter + [
            'date' => '2026-11-18', 'service_code' => $service->code, 'unit' => 'movement', 'quantity' => '2',
        ])->assertRedirect($simulator);
        $this->get(route('logistics-billing.index', ['month' => '2026-12'] + $filter))
            ->assertOk()->assertDontSee('Escenario estimado')->assertSee('value="2026-12-01"', false);
    }
}
