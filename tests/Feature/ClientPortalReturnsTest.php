<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClientPortalReturnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_use_the_public_projection_and_keep_two_clients_separate(): void
    {
        if (! class_exists(ReturnCase::class)) {
            $this->markTestSkipped('El caso integrado requiere el contrato de devoluciones del Hilo 5.');
        }

        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $role = Role::whereSlug(Role::CLIENTE)->firstOrFail();
        $warehouse = Warehouse::factory()->create();
        $atlas = User::factory()->withRole($role)->for(Client::factory())->create();
        $litoral = User::factory()->withRole($role)->for(Client::factory())->create();
        $own = $this->returned($atlas->client_id, $warehouse->id, 'DEV-ATLAS');
        $other = $this->returned($litoral->client_id, $warehouse->id, 'DEV-LITORAL');
        $unknown = $this->returned(null, $warehouse->id, 'DEV-INTERNA');
        $own->lines()->create([
            'operation_key' => (string) Str::uuid(), 'creation_hash' => str_repeat('a', 64),
            'description' => 'Identificador interno', 'expected_units' => 46, 'state' => 'expected',
            'evidence_path' => 'private/u082.pdf',
        ]);
        foreach (['client' => 'Comunicada al cliente', 'internal' => 'Nota privada de calidad'] as $visibility => $message) {
            $own->events()->create([
                'operation_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('b', 64),
                'action' => 'recorded', 'visibility' => $visibility, 'message' => $message,
            ]);
        }

        $this->actingAs($atlas)->get(route('client-portal.returns.index', ['client_id' => $litoral->client_id]))
            ->assertOk()->assertSee('DEV-ATLAS')->assertDontSee('DEV-LITORAL')->assertDontSee('DEV-INTERNA');
        $this->get(route('client-portal.returns.show', $own->public_id))->assertOk()
            ->assertSee('En inspección')->assertSee('46 ud. previstas')->assertSee('Comunicada al cliente')
            ->assertDontSee('Nota privada de calidad')->assertDontSee('private/u082.pdf')->assertDontSee('Identificador interno');
        $this->get(route('client-portal.returns.show', $other->public_id))->assertNotFound();
        $this->get(route('client-portal.returns.show', $unknown->public_id))->assertNotFound();
        $this->get(route('client-portal.returns.show', 'no-es-un-uuid'))->assertNotFound();
        $this->actingAs($litoral)->get(route('client-portal.returns.index'))->assertOk()
            ->assertSee('DEV-LITORAL')->assertDontSee('DEV-ATLAS');
        $this->get(route('client-portal.returns.show', $own->public_id))->assertNotFound();
    }

    private function returned(?int $client, int $warehouse, string $reference): ReturnCase
    {
        return ReturnCase::query()->create([
            'public_id' => (string) Str::uuid(), 'creation_hash' => str_repeat('c', 64),
            'client_id' => $client, 'warehouse_id' => $warehouse, 'external_reference' => $reference,
            'kind' => 'unannounced', 'state' => 'inspection', 'reason' => 'Motivo interno',
        ]);
    }
}
