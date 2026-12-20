<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Support\TransportMode;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class Om018TransportVehicleTest extends TestCase
{
    use RefreshDatabase;

    public function test_office_manages_a_monge_vehicle_and_retirement_excludes_it_from_transport_choices(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $office = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->firstOrFail())->create();
        $warehouse = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->firstOrFail())->create();
        $record = ['plate' => ' om 018-lab ', 'vehicle_type' => 'rigid', 'owner_name' => 'Monge de laboratorio',
            'owner_tax_id' => 'LAB-FISCAL', 'monge' => 1, 'pallet_capacity' => 18, 'payload_kg' => 5000, 'active' => 1];

        $this->actingAs($warehouse)->get(route('transport-vehicles.index'))->assertForbidden();
        $this->post(route('transport-vehicles.store'), $record)->assertForbidden();
        $this->actingAs($office)->post(route('transport-vehicles.store'), $record)->assertRedirect()->assertSessionHasNoErrors();
        $vehicle = TransportVehicle::query()->where('plate', 'OM018-LAB')->firstOrFail();
        $this->assertSame('rigid', TransportVehicle::mongeOptions()['OM018-LAB']);
        $this->assertSame('OM018-LAB', TransportMode::data('monge', ['tractor_plate' => $vehicle->plate], 'rigid', true)['tractor_plate']);

        $this->put(route('transport-vehicles.update', $vehicle), array_replace($record, ['active' => 0]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('OM018-LAB', TransportVehicle::mongeOptions());
        $this->get(route('transport-vehicles.edit', $vehicle))->assertOk()->assertSee('Historial de la ficha')->assertSee('Inactivo');
        $this->assertDatabaseCount('audit_logs', 2);
        $this->expectException(ValidationException::class);
        TransportMode::data('monge', ['tractor_plate' => 'OM018-LAB'], 'rigid', true);
    }
}
