<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WarehouseOperatorManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_manages_individual_operators_without_email_and_explicit_client_scope(): void
    {
        $admin = $this->actor(Role::ADMINISTRACION);
        $client = Client::factory()->create();
        $outside = Client::factory()->create();
        $global = Warehouse::factory()->create(['client_id' => null]);
        $dedicated = Warehouse::factory()->for($client)->create();
        $otherWarehouse = Warehouse::factory()->for($outside)->create();
        $payload = $this->operatorData('juan.garcia', $global) + [
            'warehouse_clients' => [$global->id => [$client->id], $otherWarehouse->id => [$outside->id]],
        ];
        $this->actingAs($admin)->get(route('operators.create'))->assertOk()
            ->assertSee('Correo electrónico (opcional)')->assertSee('Operario de almacén');
        $this->post(route('operators.store'), $payload)->assertSessionHasNoErrors();
        $juan = User::query()->where('username', 'juan.garcia')->sole();
        $this->assertNull($juan->email);
        $this->assertTrue($juan->isWarehouseOperator());
        $this->assertTrue(Hash::check($payload['password'], $juan->password));
        $this->assertTrue($juan->must_change_password);
        $this->assertSame([$global->id], $juan->operatorWarehouses()->pluck('warehouses.id')->all());
        $this->assertDatabaseHas('operational_task_scopes', [
            'user_id' => $juan->id, 'warehouse_id' => $global->id, 'client_id' => $client->id, 'enabled' => true,
        ]);
        $this->assertDatabaseMissing('operational_task_scopes', ['user_id' => $juan->id, 'client_id' => $outside->id]);

        $this->post(route('operators.store'), $this->operatorData('JUAN.GARCIA', $dedicated))
            ->assertSessionHasErrors('username');
        $this->post(route('operators.store'), $this->operatorData('pedro.lopez', $dedicated))
            ->assertSessionHasNoErrors();
        $pedro = User::query()->where('username', 'pedro.lopez')->sole();
        $this->assertNotSame($juan->id, $pedro->id);
        $this->assertDatabaseHas('operational_task_scopes', [
            'user_id' => $pedro->id, 'warehouse_id' => $dedicated->id, 'client_id' => $client->id, 'enabled' => true,
        ]);

        $previousVersion = $juan->operator_session_version;
        $this->put(route('operators.update', $juan), [
            'name' => 'Juan García Actualizado', 'username' => $juan->username,
            'warehouse_ids' => [$dedicated->id], 'role_id' => $admin->role_id,
        ])->assertSessionHasNoErrors();
        $juan->refresh();
        $this->assertSame('Juan García Actualizado', $juan->name);
        $this->assertTrue($juan->isWarehouseOperator());
        $this->assertGreaterThan($previousVersion, $juan->operator_session_version);
        $this->assertSame([$dedicated->id], $juan->operatorWarehouses()->pluck('warehouses.id')->all());
        $this->assertDatabaseHas('operational_task_scopes', [
            'user_id' => $juan->id, 'warehouse_id' => $global->id, 'client_id' => $client->id, 'enabled' => false,
        ]);
        $this->get(route('operators.index'))->assertOk()->assertSee('Juan García Actualizado')->assertSee('pedro.lopez');
        $this->get(route('users.edit', $juan))->assertRedirect(route('operators.edit', $juan));
        $this->get(route('operators.edit', $juan))->assertOk()->assertSee('Juan García Actualizado')
            ->assertSee('Restablecer contraseña')->assertDontSee($payload['password']);
    }

    public function test_inactivation_and_reset_rotate_sessions_and_preserve_actor_and_history(): void
    {
        $admin = $this->actor(Role::ADMINISTRACION);
        $warehouse = Warehouse::factory()->create(['client_id' => null]);
        $this->actingAs($admin)->post(route('operators.store'), $this->operatorData('operario01', $warehouse))
            ->assertSessionHasNoErrors();
        $operator = User::query()->where('username', 'operario01')->sole();
        $version = $operator->operator_session_version;
        $this->patch(route('operators.status', $operator), ['active' => false])->assertSessionHasNoErrors();
        $operator->refresh();
        $this->assertFalse($operator->active);
        $this->assertGreaterThan($version, $operator->operator_session_version);
        $version = $operator->operator_session_version;

        $password = 'Segunda clave ficticia 27';
        $this->patch(route('operators.password', $operator), [
            'password' => $password, 'password_confirmation' => $password, 'must_change_password' => true,
        ])->assertSessionHasNoErrors();
        $this->get(route('operators.edit', $operator))->assertOk()->assertSee('Contraseña restablecida.');
        $operator->refresh();
        $this->assertFalse($operator->active);
        $this->assertGreaterThan($version, $operator->operator_session_version);
        $this->assertTrue(Hash::check($password, $operator->password));
        $this->get(route('operators.index', ['status' => 'inactive']))->assertOk()->assertSee('operario01')->assertDontSee($password);

        $history = AuditLog::query()->where('module', 'warehouse_operators')->where('subject_id', $operator->id)->orderBy('id')->get();
        $this->assertSame(['operator_created', 'operator_deactivated', 'operator_credentials_reset'], $history->pluck('event')->all());
        $this->assertSame([$admin->id], $history->pluck('user_id')->unique()->all());
        $this->assertStringNotContainsString($password, $history->toJson());
        $this->assertStringNotContainsString($operator->password, $history->toJson());
    }

    public function test_staff_without_admin_role_cannot_manage_operators_and_legacy_users_keep_email_requirement(): void
    {
        $admin = $this->actor(Role::ADMINISTRACION);
        $staff = $this->actor(Role::ALMACEN);
        $warehouse = Warehouse::factory()->create();
        $this->actingAs($staff)->get(route('operators.index'))->assertForbidden();
        $this->post(route('operators.store'), $this->operatorData('otro.operario', $warehouse))->assertForbidden();
        $this->actingAs($admin)->put(route('users.update', $staff), ['name' => 'Nombre histórico', 'email' => null])
            ->assertSessionHasErrors('email');
        $this->get(route('operators.edit', $staff))->assertNotFound();
    }

    private function actor(string $role): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create();
    }

    private function operatorData(string $username, Warehouse $warehouse): array
    {
        return [
            'name' => 'Operario de prueba', 'username' => $username,
            'password' => 'Clave ficticia de alta 27', 'password_confirmation' => 'Clave ficticia de alta 27',
            'active' => true, 'must_change_password' => true, 'warehouse_ids' => [$warehouse->id],
        ];
    }
}
