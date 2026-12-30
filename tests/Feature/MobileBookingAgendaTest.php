<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Booking;
use App\Models\Client;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class MobileBookingAgendaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_owner_can_filter_and_open_only_own_bookings_and_delegates_have_no_agenda(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $delegate = $this->actor(Role::CLIENTE, $client);
        $delegate->forceFill(['portal_permissions' => ['reports']])->save();
        $previous = Booking::factory()->for($client)->create(['scheduled_date' => '2026-12-29']);
        $visible = Booking::factory()->for($client)->create([
            'scheduled_date' => '2026-12-30', 'status' => Booking::STATUS_PLANNED,
            'internal_notes' => 'Solo equipo interno', 'loading_dock' => 'Muelle de prueba', 'pallets_expected' => 14,
        ]);
        $outside = Booking::factory()->for($other)->create(['scheduled_date' => '2026-12-30']);
        $headers = $this->headers($owner);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'bookings.read']);
        $this->getJson('/api/mobile/v1/bookings?from=2026-12-30&to=2026-12-30&status=planificado', $headers)
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $visible->id);
        $this->getJson('/api/mobile/v1/bookings?from=2026-12-30&to=2026-12-29', $headers)->assertUnprocessable();
        $this->getJson('/api/mobile/v1/bookings?query='.$previous->referenceCode(), $headers)
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $previous->id);
        $this->getJson('/api/mobile/v1/bookings/'.$visible->id, $headers)->assertOk()
            ->assertJsonPath('palletsExpected', 14)->assertJsonPath('loadingDock', 'Muelle de prueba')
            ->assertJsonMissingPath('internalNotes')->assertJsonMissingPath('contactPhone');
        $this->getJson('/api/mobile/v1/bookings/'.$outside->id, $headers)->assertNotFound();
        $this->getJson('/api/mobile/v1/bookings', $this->headers($delegate))->assertForbidden();
    }

    public function test_scoped_administration_requires_the_booking_pair_on_every_request(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $warehouse = Warehouse::factory()->for($client)->create(['active' => true]);
        $outside = Warehouse::factory()->for($client)->create(['active' => true]);
        $admin = $this->actor(Role::ADMINISTRACION);
        $scope = OperationalTaskScope::query()->create([
            'user_id' => $admin->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
        ]);
        $visible = Booking::factory()->for($client)->for($warehouse)->create();
        $hidden = Booking::factory()->for($client)->for($outside, 'warehouse')->create();
        Booking::factory()->for($client)->create();
        $headers = $this->headers($admin);
        $this->getJson('/api/mobile/v1/bookings', $headers)->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', (string) $visible->id);
        $this->getJson('/api/mobile/v1/bookings/'.$hidden->id, $headers)->assertNotFound();
        $scope->update(['enabled' => false]);
        $this->getJson('/api/mobile/v1/bookings/'.$visible->id, $headers)->assertForbidden();
    }

    private function actor(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['client_id' => $client?->id]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
