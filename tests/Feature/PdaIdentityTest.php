<?php

namespace Tests\Feature;

use App\Http\Controllers\Pda\PdaIdentityController;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\PdaDevice;
use App\Models\PdaPin;
use App\Models\PdaSession;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Pda\PdaIdentity;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class PdaIdentityTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Warehouse $warehouse;

    private Warehouse $otherWarehouse;

    private User $admin;

    private User $operator;

    private string $browser;

    private string $deviceSecret;

    private int $deviceId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->client = Client::factory()->create();
        $this->warehouse = Warehouse::factory()->for($this->client)->create(['code' => 'PDA-1']);
        $this->otherWarehouse = Warehouse::factory()->for($this->client)->create(['code' => 'PDA-2']);
        $this->admin = $this->user(Role::ADMINISTRACION);
        $this->operator = $this->user(Role::ALMACEN);
        $this->enable($this->admin, $this->warehouse);
        $this->enable($this->operator, $this->warehouse);
        $this->browser = Str::random(40);

        // These bindings let the isolated identity worktree exercise the HTTP contract before integration.
        if (! Route::has('pda.login')) {
            Route::middleware('web')->group(function (): void {
                Route::post('/terminal-pda/entrar', [PdaIdentityController::class, 'login'])->name('pda.login');
                Route::post('/terminal-pda/salir', [PdaIdentityController::class, 'logout'])->name('pda.logout');
                Route::middleware(['auth', 'minimum.role:administracion'])->prefix('/gestion/terminal-pda')->group(function (): void {
                    Route::post('/dispositivos', [PdaIdentityController::class, 'provision'])->name('pda.devices.store');
                    Route::post('/pines', [PdaIdentityController::class, 'savePin'])->name('pda.pins.store');
                    Route::delete('/pines/{user}', [PdaIdentityController::class, 'revokePin'])->name('pda.pins.destroy');
                    Route::delete('/dispositivos/{device}', [PdaIdentityController::class, 'revokeDevice'])->name('pda.devices.destroy');
                });
            });
        }
        Route::getRoutes()->refreshNameLookups();
        Route::get('/terminal-pda/identity-test', function (Request $request, PdaIdentity $identity) {
            $context = $identity->context($request);

            return response()->json(['user_id' => $context['user']->id, 'client_id' => $context['client_id'], 'warehouse_id' => $context['warehouse_id']]);
        })->middleware('web');

        $this->withCredentials()->withCookie(config('session.cookie'), $this->browser);
        $result = $this->actingAs($this->admin)->postJson(route('pda.devices.store'), $this->scope() + ['label' => 'Terminal de prueba'])
            ->assertOk()->assertCookie(PdaIdentity::DEVICE_COOKIE);
        $cookie = $result->getCookie(PdaIdentity::DEVICE_COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame(PdaIdentity::COOKIE_PATH, $cookie->getPath());
        $this->deviceSecret = $cookie->getValue();
        $this->deviceId = PdaDevice::query()->sole()->id;
        $this->setPin('012739');
    }

    public function test_pin_authenticates_the_operational_scope_without_logging_in_to_the_wms(): void
    {
        $pin = PdaPin::query()->sole();
        $this->assertNotSame('012739', $pin->pin_hash);
        $this->assertArrayNotHasKey('pin_hash', $pin->toArray());
        $this->assertSame(hash('sha256', $this->deviceSecret), PdaDevice::query()->sole()->device_hash);
        $this->assertArrayNotHasKey('device_hash', PdaDevice::query()->sole()->toArray());

        $this->actingAs($this->admin)->postJson(route('pda.login'), ['email' => $this->operator->email, 'pin' => '012739'])->assertConflict();
        $this->connect();
        $session = $this->identify('012739');
        $this->assertGuest();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $session)->getJson('/terminal-pda/identity-test')
            ->assertExactJson(['user_id' => $this->operator->id, 'client_id' => $this->client->id, 'warehouse_id' => $this->warehouse->id]);
        $this->assertDatabaseHas('pda_sessions', ['session_hash' => hash('sha256', $session)]);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->operator->id, 'event' => 'pda_session_opened']);
    }

    public function test_operators_use_username_and_password_on_a_registered_terminal_and_replace_the_previous_session(): void
    {
        $this->operator->forceFill(['username' => 'operario01', 'email' => null, 'password' => 'Contraseña inicial'])->save();
        $this->operator->operatorWarehouses()->attach($this->warehouse->id);
        $second = $this->user(Role::ALMACEN);
        $second->forceFill(['username' => 'operario02', 'email' => null, 'password' => 'Contraseña distinta'])->save();
        $second->operatorWarehouses()->attach($this->warehouse->id);
        $this->enable($second, $this->warehouse);

        $first = $this->connect()->postJson(route('pda.login'), ['username' => 'OPERARIO01', 'password' => 'Contraseña inicial'])
            ->assertOk()->assertJsonPath('user.id', $this->operator->id)->assertJsonMissingPath('token')
            ->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $first)->getJson('/terminal-pda/identity-test')
            ->assertJsonPath('user_id', $this->operator->id);
        $secondCookie = $this->postJson(route('pda.login'), ['username' => 'operario02', 'password' => 'Contraseña distinta'])
            ->assertOk()->assertJsonPath('user.id', $second->id)->getCookie(PdaIdentity::SESSION_COOKIE)->getValue();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $first)->getJson('/terminal-pda/identity-test')->assertForbidden();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $secondCookie)->getJson('/terminal-pda/identity-test')
            ->assertJsonPath('user_id', $second->id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'pda_session_opened', 'user_id' => $second->id, 'user_name' => $second->name]);
        $this->assertGuest();

        $second->rotateOperatorSessions();
        $second->save();
        $this->getJson('/terminal-pda/identity-test')->assertForbidden();
    }

    public function test_pda_requires_an_active_operational_pair_and_completed_initial_password_change(): void
    {
        $this->operator->forceFill([
            'username' => 'operario01', 'email' => null, 'password' => 'Contraseña inicial', 'must_change_password' => true,
        ])->save();
        $this->operator->operatorWarehouses()->attach($this->warehouse->id);
        $credentials = ['username' => 'operario01', 'password' => 'Contraseña inicial'];
        $this->connect()->postJson(route('pda.login'), $credentials)->assertStatus(428);
        $this->assertDatabaseCount('pda_sessions', 0);

        OperationalTaskScope::query()->where('user_id', $this->operator->id)->update(['enabled' => false]);
        $this->postJson(route('pda.login'), $credentials)->assertUnprocessable();
        $this->assertDatabaseCount('pda_sessions', 0);
    }

    public function test_session_and_pin_are_bound_to_device_browser_and_warehouse(): void
    {
        $this->actingAs($this->admin)->postJson(route('pda.devices.store'), $this->scope($this->otherWarehouse) + ['label' => 'Fuera de ámbito'])
            ->assertForbidden();
        $this->enable($this->admin, $this->otherWarehouse);
        $this->actingAs($this->admin)->postJson(route('pda.pins.store'), $this->scope($this->otherWarehouse) + [
            'user_id' => $this->operator->id, 'pin' => '764023', 'pin_confirmation' => '764023',
        ])->assertUnprocessable();
        $result = $this->actingAs($this->admin)->postJson(route('pda.devices.store'), $this->scope($this->otherWarehouse) + ['label' => 'Otra nave'])
            ->assertOk();
        $otherDevice = $result->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();

        $this->connect($otherDevice)->postJson(route('pda.login'), ['email' => $this->operator->email, 'pin' => '012739'])->assertUnprocessable();
        $session = $this->connect()->identify('012739');
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $session)->connect($otherDevice)->getJson('/terminal-pda/identity-test')->assertForbidden();
        $this->connect()->withCookie(config('session.cookie'), Str::random(40))->getJson('/terminal-pda/identity-test')->assertForbidden();
        $this->connect()->withCookie(config('session.cookie'), $this->browser)->getJson('/terminal-pda/identity-test')->assertOk();
        OperationalTaskScope::query()->where('user_id', $this->operator->id)->update(['enabled' => false]);
        $this->getJson('/terminal-pda/identity-test')->assertForbidden();
    }

    public function test_academy_help_is_bound_to_the_active_pda_session(): void
    {
        $this->withoutVite();
        $session = $this->connect()->identify('012739');

        $this->withCookie(PdaIdentity::SESSION_COOKIE, $session)->get(route('pda.academy'))
            ->assertOk()->assertSee('Guías del terminal PDA')->assertSee('Consultar estado')->assertDontSee('Alta de clientes');
        $this->get(route('pda.academy.image', 'pda-lectores'))->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->get(route('pda.academy.image', 'clientes'))->assertNotFound();

        OperationalTaskScope::query()->where('user_id', $this->operator->id)->update(['enabled' => false]);
        $this->get(route('pda.academy'))->assertForbidden();
        $this->get(route('pda.academy.image', 'pda-lectores'))->assertForbidden();
    }

    public function test_failed_pins_rate_limit_the_account_across_terminal_devices(): void
    {
        $result = $this->actingAs($this->admin)->postJson(route('pda.devices.store'), $this->scope() + ['label' => 'Terminal de prueba dos'])
            ->assertOk();
        $other = $result->getCookie(PdaIdentity::DEVICE_COOKIE)->getValue();

        $this->connect();
        for ($count = 0; $count < 5; $count++) {
            $this->postJson(route('pda.login'), ['email' => strtoupper($this->operator->email), 'pin' => '987654'])->assertUnprocessable();
        }
        $this->connect($other)->postJson(route('pda.login'), ['email' => $this->operator->email, 'pin' => '012739'])->assertTooManyRequests()
            ->assertHeader('Retry-After');
        $this->assertDatabaseCount('pda_sessions', 0);
        $this->travel(16)->minutes();
        $this->identify('012739');
    }

    public function test_logout_pin_rotation_and_device_revocation_each_disable_the_session(): void
    {
        $old = $this->connect()->identify('012739');
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $old)->postJson(route('pda.logout'))->assertOk()
            ->assertCookieExpired(PdaIdentity::SESSION_COOKIE);
        $this->assertNotNull(PdaSession::query()->sole()->revoked_at);
        $this->getJson('/terminal-pda/identity-test')->assertForbidden();

        $rotated = $this->identify('012739');
        $this->setPin('126209');
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $rotated)->connect()->getJson('/terminal-pda/identity-test')->assertForbidden();
        $active = $this->identify('126209');
        $this->actingAs($this->admin)->deleteJson(route('pda.pins.destroy', ['user' => $this->operator->id]), $this->scope())->assertOk();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $active)->connect()->getJson('/terminal-pda/identity-test')->assertForbidden();

        $this->setPin('164874');
        $deviceSession = $this->connect()->identify('164874');
        $this->actingAs($this->admin)->deleteJson(route('pda.devices.destroy', ['device' => $this->deviceId]))->assertOk();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $deviceSession)->connect()->getJson('/terminal-pda/identity-test')->assertForbidden();
        $this->postJson(route('pda.login'), ['email' => $this->operator->email, 'pin' => '164874'])->assertForbidden();
    }

    public function test_pda_session_expires_and_pin_values_are_never_flashed_to_admin(): void
    {
        $session = $this->connect()->identify('012739');
        $this->travel(PdaIdentity::SESSION_MINUTES + 1)->minutes();
        $this->withCookie(PdaIdentity::SESSION_COOKIE, $session)->getJson('/terminal-pda/identity-test')->assertUnauthorized();

        $this->actingAs($this->admin)->post(route('pda.pins.store'), $this->scope() + [
            'user_id' => $this->operator->id, 'pin' => '921407', 'pin_confirmation' => '000000',
        ])->assertSessionHasErrors('pin')->assertSessionMissing('_old_input.pin')->assertSessionMissing('_old_input.pin_confirmation');
    }

    private function connect(?string $device = null): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withCookie(PdaIdentity::DEVICE_COOKIE, $device ?? $this->deviceSecret);
    }

    private function identify(string $pin): string
    {
        $result = $this->postJson(route('pda.login'), ['email' => $this->operator->email, 'pin' => $pin])->assertOk()
            ->assertJsonPath('user.id', $this->operator->id)->assertJsonMissingPath('secret')->assertJsonMissingPath('token');
        $cookie = $result->getCookie(PdaIdentity::SESSION_COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame(PdaIdentity::COOKIE_PATH, $cookie->getPath());

        return $cookie->getValue();
    }

    private function scope(?Warehouse $warehouse = null): array
    {
        return ['client_id' => $this->client->id, 'warehouse_id' => ($warehouse ?? $this->warehouse)->id];
    }

    private function setPin(string $pin): void
    {
        $this->actingAs($this->admin)->postJson(route('pda.pins.store'), $this->scope() + [
            'user_id' => $this->operator->id, 'pin' => $pin, 'pin_confirmation' => $pin,
        ])->assertOk();
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->valueOrFail('id')]);
    }

    private function enable(User $user, Warehouse $warehouse): void
    {
        OperationalTaskScope::query()->create($this->scope($warehouse) + ['user_id' => $user->id, 'enabled' => true]);
    }
}
