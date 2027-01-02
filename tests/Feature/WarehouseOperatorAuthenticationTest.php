<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WarehouseOperatorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_signs_in_with_a_case_insensitive_username_without_email(): void
    {
        $operator = $this->operator('juan.garcia');
        $this->post(route('login.store'), ['email' => ' JUAN.GARCIA ', 'password' => 'Contraseña inicial'])
            ->assertRedirect(route('stock.index'))->assertSessionHas('operator_session_version', 0);

        $this->assertAuthenticatedAs($operator);
        $this->assertDatabaseHas('audit_logs', ['event' => 'login', 'user_id' => $operator->id, 'user_name' => $operator->name]);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_existing_administration_signs_in_with_email_without_operator_session_requirements(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create([
            'role_id' => Role::query()->where('slug', Role::ADMINISTRACION)->valueOrFail('id'),
            'email' => 'Admin@maximo.test',
            'password' => 'Contraseña inicial',
        ]);
        $this->post(route('login.store'), ['email' => 'admin@maximo.test', 'password' => 'Contraseña inicial'])
            ->assertRedirect(route('dashboard'))->assertSessionMissing('operator_session_version');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_operator_email_is_optional_contact_and_never_authenticates_or_triggers_email_recovery(): void
    {
        $operator = $this->operator('operario01');
        $operator->update(['email' => 'operario01@maximo.test']);
        $this->post(route('login.store'), ['email' => $operator->email, 'password' => 'Contraseña inicial'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post(route('password.email'), ['email' => $operator->email])->assertSessionHas('status');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $operator->email]);
    }

    public function test_initial_password_change_blocks_all_operational_routes_until_success_and_revokes_older_sessions(): void
    {
        $operator = $this->operator('pedro.lopez', mustChange: true);
        $this->post(route('login.store'), ['username' => $operator->username, 'password' => 'Contraseña inicial'])
            ->assertRedirect(route('operator.password.edit'));
        $this->get(route('stock.index'))->assertRedirect(route('operator.password.edit'));
        $this->getJson(route('stock.index'))->assertStatus(428);

        $payload = ['password' => 'Nueva contraseña fuerte', 'password_confirmation' => 'Nueva contraseña fuerte'];
        $this->put(route('operator.password.update'), ['current_password' => 'incorrecta'] + $payload)
            ->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password');
        $this->put(route('operator.password.update'), ['current_password' => 'Contraseña inicial'] + $payload)
            ->assertRedirect(route('stock.index'))->assertSessionHas('operator_session_version', 1);
        $this->assertFalse($operator->fresh()->must_change_password);
        $this->assertTrue(Hash::check($payload['password'], $operator->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['event' => 'password_changed', 'user_id' => $operator->id, 'new_values' => null]);

        $this->withSession(['operator_session_version' => 0])->actingAs($operator->fresh())
            ->getJson(route('stock.index'))->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_reset_or_deactivation_blocks_existing_session_and_inactive_accounts_cannot_sign_in(): void
    {
        $operator = $this->operator('operario02');
        $this->actingAs($operator)->withSession(['operator_session_version' => 0]);
        $replacement = $operator->fresh();
        $replacement->rotateOperatorSessions();
        $replacement->forceFill(['active' => false])->save();
        $this->actingAs($replacement)->get(route('stock.index'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post(route('login.store'), ['email' => $operator->username, 'password' => 'Contraseña inicial'])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseHas('users', ['id' => $operator->id, 'operator_session_version' => 1, 'active' => false]);
    }

    public function test_repeated_operator_login_attempts_are_rate_limited(): void
    {
        $operator = $this->operator('operario03');
        foreach (range(1, 10) as $attempt) {
            $this->postJson(route('login.store'), ['username' => $operator->username, 'password' => 'incorrecta'])
                ->assertUnprocessable();
        }
        $this->postJson(route('login.store'), ['username' => $operator->username, 'password' => 'Contraseña inicial'])
            ->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertGuest();
    }

    private function operator(string $username, bool $mustChange = false): User
    {
        $this->seed(RoleSeeder::class);

        return User::factory()->create([
            'role_id' => Role::query()->where('slug', Role::ALMACEN)->valueOrFail('id'),
            'username' => $username,
            'email' => null,
            'password' => 'Contraseña inicial',
            'must_change_password' => $mustChange,
        ]);
    }
}
