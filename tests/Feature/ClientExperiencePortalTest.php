<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientExperience\CorporateContent;
use App\Services\ClientExperience\ExperienceProgress;
use App\Services\ClientExperience\ExperienceProgressConfiguration;
use App\Services\ClientExperience\ExperienceStatistics;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class ClientExperiencePortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_welcome_keeps_operating_links_and_uses_private_preferences(): void
    {
        $first = $this->person('Ada de Atlas', Client::factory()->create(['name' => 'Atlas ficticia']));
        $second = $this->person('Luz de Litoral', Client::factory()->create(['name' => 'Litoral ficticia']));
        $today = CorporateContent::today();

        $this->actingAs($first)->get(route('dashboard', ['client_id' => $second->client_id]))
            ->assertOk()->assertSeeInOrder(['Hola, Ada de Atlas', 'Nuevo pedido', 'Mis existencias', 'MAXIMO Experience'])
            ->assertSee($today['reflection'])->assertSee($today['slogan'])->assertDontSee('Litoral ficticia');

        $this->put(route('client-portal.experience.hide-reflection'), ['client_id' => $second->client_id])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee($today['reflection'])->assertSee($today['slogan']);
        $this->put(route('client-portal.experience.preferences'), ['gamification_enabled' => '0'])->assertRedirect();
        $this->get(route('client-portal.experience.show'))->assertOk()->assertSee('El reconocimiento está desactivado');
        $this->get(route('merchandise-requests.create'))->assertOk();

        $this->actingAs($second)->get(route('dashboard'))->assertOk()
            ->assertSee('Hola, Luz de Litoral')->assertSee($today['reflection'])->assertDontSee('Atlas ficticia');
        $this->assertDatabaseCount('merchandise_requests', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_delegates_clients_and_warehouse_cannot_manage_experience_and_survey_is_anonymous(): void
    {
        $client = Client::factory()->create();
        $holder = $this->person('Titular del ensayo', $client);
        $delegate = $this->person('Delegada del ensayo', $client);
        $delegate->update(['portal_permissions' => ['returns']]);
        $warehouse = User::factory()->withRole(Role::whereSlug(Role::ALMACEN)->firstOrFail())->create();
        $office = User::factory()->withRole(Role::whereSlug(Role::SUPERADMIN)->firstOrFail())->create(['client_id' => null]);
        $management = route('client-experience.admin.index');
        $survey = route('client-portal.experience.survey');

        $this->actingAs($delegate)->get(route('client-portal.experience.show'))->assertForbidden();
        $this->post($survey, ['rating' => 5])->assertForbidden();
        $this->actingAs($warehouse)->get($management)->assertForbidden();
        $this->actingAs($holder)->get($management)->assertForbidden();
        $this->post($survey, ['rating' => 9])->assertSessionHasErrors('rating');
        $this->post($survey, ['rating' => 4, 'user_id' => $delegate->id])->assertSessionHas('status', 'Gracias por valorar tu experiencia.');
        $this->post($survey, ['rating' => 1])->assertSessionHas('status', 'Ya has respondido a la encuesta de hoy.');
        $this->assertDatabaseHas('client_experience_daily_metrics', ['metric' => ExperienceStatistics::SATISFACTION, 'samples' => 1, 'total' => 4]);

        $this->actingAs($office)->get($management)->assertOk()->assertSee('Uso y autonomía del portal')
            ->assertSee('4,0 / 5')->assertDontSee('Titular del ensayo')->assertDontSee('Delegada del ensayo');
    }

    public function test_portal_and_order_processing_continue_after_progress_failure(): void
    {
        $holder = $this->person('Titular de contingencia', Client::factory()->create());
        $this->app->bind(ExperienceProgress::class, fn () => throw new RuntimeException('Progreso temporalmente indisponible.'));

        $this->actingAs($holder)->get(route('dashboard'))->assertOk()->assertSee('Nuevo pedido')->assertSee('Mis existencias');
        $this->get(route('client-portal.experience.show'))->assertOk()->assertSee('Las preferencias no están disponibles');
        $this->put(route('client-portal.experience.preferences'), ['show_reflection' => 0])
            ->assertRedirect(route('client-portal.experience.show'))->assertSessionHas('warning');
        $this->post(route('merchandise-requests.store'), ['submit_action' => 'submit'])
            ->assertSessionHasErrors();
        $this->post(route('merchandise-requests.store'), ['submit_action' => 'draft'])->assertRedirect();
        $this->assertDatabaseHas('merchandise_requests', ['client_id' => $holder->client_id, 'status' => MerchandiseRequest::STATUS_DRAFT]);
        $this->assertDatabaseHas('client_experience_daily_metrics', ['metric' => ExperienceStatistics::ORDER_VALIDATION, 'samples' => 1]);
        $this->assertDatabaseMissing('client_experience_daily_metrics', ['metric' => ExperienceStatistics::ORDER_SUBMITTED]);
    }

    public function test_unknown_preferences_do_not_reveal_recognitions_or_the_reflection(): void
    {
        $holder = $this->person('Titular sin preferencias disponibles', Client::factory()->create());
        $reader = new class
        {
            public bool $summaryCalled = false;

            public function preferences(): array
            {
                return [];
            }

            public function summary(): array
            {
                $this->summaryCalled = true;

                return [];
            }
        };
        $this->app->instance(ExperienceProgress::class, $reader);

        $this->actingAs($holder)->get(route('dashboard'))->assertOk()->assertDontSee('Reflexión del día');
        $this->get(route('client-portal.experience.show'))->assertOk()->assertSee('El nivel no está disponible');
        $this->assertFalse($reader->summaryCalled);
    }

    public function test_management_rejects_stale_configuration_and_never_replaces_catalog_on_partial_add(): void
    {
        $actor = User::factory()->withRole(Role::whereSlug(Role::SUPERADMIN)->firstOrFail())->create(['client_id' => null]);
        $configuration = app(ExperienceProgressConfiguration::class);
        $previous = $configuration->read($actor);
        $revision = ExperienceProgressConfiguration::revision($previous);
        $url = route('client-experience.admin.update');

        $this->actingAs($actor)->put($url, ['revision' => $revision, 'new_achievement' => ['key' => 'new-test']])
            ->assertSessionHasErrors('achievements');
        $this->assertSame($previous, $configuration->read($actor));
        $this->put($url, ['revision' => $revision, 'scores' => ['module_completed' => 63]])
            ->assertRedirect(route('client-experience.admin.index'));
        $this->put($url, ['revision' => $revision, 'scores' => ['module_completed' => 12]])
            ->assertSessionHasErrors('revision');
        $this->assertSame(63, $configuration->read($actor)['scores']['module_completed']);
        $this->assertEquals($previous['achievements'], $configuration->read($actor)['achievements']);
    }

    public function test_metrics_are_aggregated_across_madrid_midnight(): void
    {
        $service = app(ExperienceStatistics::class);
        $this->travelTo(CarbonImmutable::parse('2028-02-28 22:58:00 UTC'));
        $this->assertTrue($service->record(ExperienceStatistics::ORDER_SUBMITTED, 90));
        $this->assertTrue($service->record(ExperienceStatistics::ORDER_SUBMITTED, 50));
        $this->travelTo(CarbonImmutable::parse('2028-02-28 23:02:00 UTC'));
        $this->assertTrue($service->record(ExperienceStatistics::ORDER_SUBMITTED, 120));
        $this->assertDatabaseHas('client_experience_daily_metrics', ['day' => '2028-02-28', 'samples' => 2, 'total' => 140]);
        $this->assertDatabaseHas('client_experience_daily_metrics', ['day' => '2028-02-29', 'samples' => 1, 'total' => 120]);
        $this->assertSame(2, DB::table('client_experience_daily_metrics')->count());
    }

    private function person(string $name, Client $client): User
    {
        return User::factory()->withRole(Role::whereSlug(Role::CLIENTE)->firstOrFail())
            ->create(['name' => $name, 'client_id' => $client->id]);
    }
}
