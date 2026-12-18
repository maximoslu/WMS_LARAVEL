<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class ExecutiveCostValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_validates_declared_costs_for_one_client_and_month_without_updating_indicators(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['name' => 'Cliente ficticio para coste de servir']);
        $other = Client::factory()->create();
        $warehouse = Warehouse::factory()->for($client)->create();
        $admin = User::factory()->for($client)->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $operator = User::factory()->for($client)->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create();
        $scope = ['client_id' => $client->id, 'from' => '2026-11', 'to' => '2026-11'];
        $url = route('executive.costs.validate');
        $payload = [
            'format' => 'maximo.cost-to-serve.v1', 'client_id' => $client->id, 'month' => '2026-11', 'currency' => 'EUR',
            'source_reference' => 'Extracto sintético 008', 'allocation_basis' => 'Reparto ficticio directo al cliente',
            'lines' => [
                ['source_line' => 'R01', 'activity' => 'Recepción', 'cost_cents' => 7501],
                ['source_line' => 'E02', 'activity' => 'Expedición', 'cost_cents' => 3199],
            ],
        ];
        $upload = fn (array $data, array $filter = []) => $this->post($url, $filter + $scope + [
            'costs' => UploadedFile::fake()->createWithContent('costes.json', json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)),
        ]);

        $this->actingAs($operator);
        $upload($payload)->assertForbidden();
        $this->actingAs($admin);
        $upload($payload, ['client_id' => $other->id])->assertNotFound();
        $dashboard = route('executive.index', $scope);
        $this->get($dashboard)->assertOk()->assertSee($url)->assertSee('Validar fichero de coste de servir');

        $this->withHeader('Accept', 'application/json');
        $upload($payload, ['warehouse_id' => $warehouse->id])->assertUnprocessable()->assertJsonValidationErrors('costs');
        $upload($payload, ['to' => '2026-12'])->assertUnprocessable()->assertJsonValidationErrors('costs');
        $upload(['client_id' => $other->id] + $payload)->assertUnprocessable()->assertJsonValidationErrors('costs');
        $upload(['month' => '2026-10'] + $payload)->assertUnprocessable()->assertJsonValidationErrors('costs');
        $upload(['currency' => 'USD'] + $payload)->assertUnprocessable()->assertJsonValidationErrors('costs.currency');
        $upload(['allocation_basis' => ''] + $payload)->assertUnprocessable()->assertJsonValidationErrors('costs.allocation_basis');
        $upload(['lines' => array_fill(0, 2, $payload['lines'][0])] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['costs.lines.0.source_line', 'costs.lines.1.source_line']);
        foreach ([-1, 1.0, '7501'] as $invalid) {
            $upload(['lines' => [['cost_cents' => $invalid] + $payload['lines'][0]]] + $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('costs.lines.0.cost_cents');
        }

        $result = $upload($payload)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Costes declarados · fichero válido')->assertSee('Pendiente de acreditar por Dirección')
            ->assertSee('Extracto sintético 008')->assertSee('107,00 €');
        $this->assertSame(10700, $result->viewData('costs')['total_cents']);
        $this->get($dashboard)->assertOk()->assertSee('costes operativos y margen por cliente · No disponible')
            ->assertDontSee('Extracto sintético 008')->assertDontSee('107,00 €');
        $this->assertDatabaseCount('billing_periods', 0);
        $this->assertDatabaseCount('billing_external_documents', 0);
    }
}
