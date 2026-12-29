<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureClientPortalAccess;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientExperience\ClientAcademyProgress;
use App\Services\ClientExperience\ExperienceProgress;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ClientAcademyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        if (! Route::has('client-portal.academy.index')) {
            Route::middleware(['web', 'auth', EnsureClientPortalAccess::class])->prefix('mi-portal')->name('client-portal.')
                ->group(base_path('routes/client-experience-academy.php'));
        }
        if (! Route::has('client-experience.admin.academy.index')) {
            Route::middleware('web')->group(base_path('routes/client-experience-academy-admin.php'));
        }
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_nine_client_modules_are_available_only_to_active_holders_and_pilot_links_are_conditional(): void
    {
        $client = Client::factory()->create(['portal_self_service_pilot_enabled' => false]);
        $holder = $this->member($client);
        $delegated = $this->member($client, ['portal_permissions' => ['reports']]);
        $inactive = $this->member($client, ['active' => false]);
        $index = route('client-portal.academy.index');
        $import = route('client-portal.academy.show', 'importacion-pedidos');

        $this->get($index)->assertRedirect(route('login'));
        $this->actingAs($delegated)->get($index)->assertForbidden();
        $this->actingAs($inactive)->get($index)->assertForbidden();
        $this->actingAs($this->editor())->get($index)->assertForbidden();
        $this->actingAs($holder)->get($index)->assertOk()->assertViewHas('modules', fn (array $modules): bool => count($modules) === 9)
            ->assertSeeText('0 de 9 módulos completados')->assertSeeText('Retos formativos opcionales');
        $this->get(route('academy.index'))->assertForbidden();
        config(['wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => true]);
        $this->get($import)->assertOk()->assertSeeText('Ejemplo ficticio')->assertSeeText('Preguntas frecuentes')->assertViewHas('link', fn ($link): bool => $link === null);
        $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
        $holder->unsetRelation('client');
        $this->get($import)->assertOk()->assertViewHas('link', ['href' => route('client-portal.orders.index'), 'label' => 'Consultar Importación de pedidos']);
        $client->update(['active' => false]);
        $holder->unsetRelation('client');
        $this->get($index)->assertForbidden();
    }

    public function test_training_captures_apply_the_same_access_as_their_module_and_editor(): void
    {
        $client = Client::factory()->create();
        $holder = $this->member($client);
        $delegate = $this->member($client, ['portal_permissions' => ['reports']]);
        $page = route('client-portal.academy.show', 'mis-pedidos');
        $capture = route('client-portal.academy.capture', 'mis-pedidos');
        $editorCapture = route('client-experience.admin.academy.capture', 'mis-pedidos');

        $this->get($capture)->assertRedirect(route('login'));
        $this->actingAs($delegate)->get($capture)->assertForbidden();
        $this->actingAs($holder)->get($page)->assertOk()->assertSee($capture);
        $this->get($capture)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($editorCapture)->assertForbidden();
        $this->actingAs($this->editor())->get($editorCapture)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_simulated_assessments_and_challenges_preserve_tenant_privacy_and_repeat_without_changing_original_milestones(): void
    {
        $client = Client::factory()->create();
        $otherClient = Client::factory()->create();
        $holder = $this->member($client);
        $colleague = $this->member($client);
        $other = $this->member($otherClient);
        $awards = new class
        {
            public array $events = [];

            public function award(User $user, int $customerId, string $action, string $source): void
            {
                $this->events["{$user->id}:$customerId:$action:$source"] = true;
            }
        };
        $this->app->instance(ExperienceProgress::class, $awards);
        $slug = 'mis-pedidos';
        $show = route('client-portal.academy.show', $slug);
        $assessment = route('client-portal.academy.assessment', $slug);
        $challenge = route('client-portal.academy.challenge', $slug);
        $restart = route('client-portal.academy.restart', $slug);

        $this->actingAs($holder)->post($challenge, ['revision' => 0, 'assessment_choice' => 'five'])->assertConflict();
        $this->postJson($assessment, ['revision' => 0, 'assessment_choice' => 'injected-source'])->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->from($show)->post($assessment, ['revision' => 0, 'assessment_choice' => 'injected-source'])->assertSessionHasErrors('answer');
        $this->get($show)->assertSeeText('Selecciona una respuesta de esta actividad.');
        $this->post($assessment, ['revision' => 0, 'assessment_choice' => 'one'])->assertRedirect($show);
        $this->get($show)->assertSeeText('Inténtalo de nuevo')->assertDontSeeText('Evaluación superada');
        $this->assertSame([], $awards->events);
        $this->post($assessment, ['revision' => 1, 'assessment_choice' => 'two', 'client_id' => $otherClient->id, 'source' => 'pedido-real'])->assertRedirect($show);
        $this->get($show)->assertSeeText('Evaluación superada');
        $this->post($challenge, ['revision' => 2, 'assessment_choice' => 'five'])->assertRedirect($show);
        $this->get($show)->assertSeeText('Reto superado');
        $this->post($restart, ['revision' => 3])->assertRedirect($show);
        $this->post($assessment, ['revision' => 1, 'assessment_choice' => 'two'])->assertRedirect($show);
        $this->get($show)->assertSeeText('El intento cambió')->assertSeeText('Este módulo ya figura como completado');
        $this->post($assessment, ['revision' => 4, 'assessment_choice' => 'two'])->assertRedirect($show);
        $this->post($challenge, ['revision' => 5, 'assessment_choice' => 'five'])->assertRedirect($show);
        $this->assertCount(3, $awards->events);
        $this->assertArrayHasKey("{$holder->id}:{$client->id}:module_completed:academy:module:mis-pedidos", $awards->events);
        $this->assertArrayHasKey("{$holder->id}:{$client->id}:assessment_passed:academy:module:mis-pedidos", $awards->events);
        $this->assertArrayHasKey("{$holder->id}:{$client->id}:challenge_completed:academy:challenge:interpretar-parcial", $awards->events);
        $this->assertDatabaseHas('client_academy_attempts', ['user_id' => $holder->id, 'client_id' => $client->id, 'module' => $slug, 'revision' => 6]);

        $this->actingAs($colleague)->get($show)->assertDontSeeText('Evaluación superada')->assertDontSeeText('Reto superado');
        $this->actingAs($other)->get($show)->assertDontSeeText('Evaluación superada')->assertDontSeeText('Reto superado');
        $this->assertSame(0, app(ClientAcademyProgress::class)->summary($holder, $otherClient->id)['completed']);
        $this->assertSame(1, app(ClientAcademyProgress::class)->summary($holder, $client->id)['completed']);
        foreach (['merchandise_requests', 'goods_dispatches', 'inventory_movements', 'stock_reservations', 'goods_receipts', 'jobs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_awards_can_recover_from_a_failed_first_attempt_without_changing_persisted_training(): void
    {
        $holder = $this->member(Client::factory()->create());
        $awards = new class
        {
            public bool $fail = true;

            public array $events = [];

            public function award(User $user, int $customerId, string $action, string $source): void
            {
                if ($this->fail) {
                    throw new \RuntimeException('Reconocimiento de ensayo no disponible');
                }

                $this->events["$action:$source"] = true;
            }
        };
        $this->app->instance(ExperienceProgress::class, $awards);
        $slug = 'importacion-pedidos';
        $show = route('client-portal.academy.show', $slug);
        $assessment = route('client-portal.academy.assessment', $slug);
        $challenge = route('client-portal.academy.challenge', $slug);

        $this->actingAs($holder)->post($assessment, ['revision' => 0, 'assessment_choice' => 'fix'])->assertRedirect($show);
        $this->post($challenge, ['revision' => 1, 'assessment_choice' => 'verify'])->assertRedirect($show);
        $this->get($show)->assertOk()->assertSeeText('Evaluación superada')->assertSeeText('Reto superado');
        $awards->fail = false;
        $this->post($assessment, ['revision' => 0, 'assessment_choice' => 'drop'])->assertRedirect($show);
        $this->post($assessment, ['revision' => 9, 'assessment_choice' => 'fix'])->assertRedirect($show);
        $this->assertSame([], $awards->events);

        $this->post($assessment, ['revision' => 0, 'assessment_choice' => 'fix'])->assertSessionHas('academy_feedback.result', 'stale');
        $this->post($challenge, ['revision' => 1, 'assessment_choice' => 'verify'])->assertSessionHas('academy_feedback.result', 'stale');
        $this->assertSame(['module_completed:academy:module:importacion-pedidos' => true,
            'assessment_passed:academy:module:importacion-pedidos' => true, 'challenge_completed:academy:challenge:importacion-simulada' => true], $awards->events);
        $this->assertDatabaseHas('client_academy_attempts', ['user_id' => $holder->id, 'client_id' => $holder->client_id, 'module' => $slug,
            'revision' => 2, 'passed_in_attempt' => true, 'challenge_in_attempt' => true]);
        $this->assertDatabaseCount('merchandise_requests', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_direction_can_preview_and_schedule_without_changing_the_read_only_catalogue_until_publication(): void
    {
        $editor = $this->editor();
        $holder = $this->member(Client::factory()->create());
        $slug = 'mis-existencias';
        $update = route('client-experience.admin.academy.update', $slug);
        $show = route('client-portal.academy.show', $slug);
        $this->travelTo(now()->setDate(2026, 12, 29)->setTime(8, 0));
        $input = ['summary' => 'Texto de ensayo revisado', 'example' => 'Artículo ficticio LAB-18', 'steps' => "Comprueba el lote\nRevisa el disponible",
            'challenge_title' => 'Reto de ensayo revisado', 'challenge_example' => 'Sólo datos ficticios', 'published' => '1', 'challenge_published' => '0',
            'publish_at' => '2026-12-29T11:00'];

        $this->actingAs($holder)->put($update, $input + ['intent' => 'save'])->assertForbidden();
        $this->actingAs($editor)->put($update, $input + ['intent' => 'preview'])->assertOk()->assertSeeText('Vista previa')->assertSeeText('Texto de ensayo revisado');
        $this->assertDatabaseCount('client_academy_editions', 0);
        $this->put($update, $input + ['intent' => 'save'])->assertRedirect(route('client-experience.admin.academy.edit', $slug));
        $this->assertDatabaseHas('audit_logs', ['event' => 'client_academy_edition_saved', 'user_id' => $editor->id]);
        $this->actingAs($holder)->get($show)->assertNotFound();
        $this->post(route('client-portal.academy.assessment', $slug), ['revision' => 0, 'assessment_choice' => '36'])->assertNotFound();
        $this->travelTo(now()->setTime(11, 0));
        $this->get($show)->assertOk()->assertSeeText('Texto de ensayo revisado')->assertDontSeeText('Reto de ensayo revisado');
        $this->post(route('client-portal.academy.challenge', $slug), ['revision' => 0, 'assessment_choice' => 'available'])->assertNotFound();
        $this->actingAs($editor)->get(route('client-experience.admin.academy.index'))->assertOk()->assertSeeText('Evaluaciones superadas')->assertDontSee($holder->email);
    }

    public function test_a_client_scoped_superadmin_cannot_view_or_change_academy_editorial_settings(): void
    {
        $client = Client::factory()->create();
        $scoped = User::factory()->for($client)->for(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();

        $this->actingAs($scoped)->get(route('client-experience.admin.academy.index'))->assertForbidden();
        $this->get(route('client-experience.admin.academy.edit', 'mis-pedidos'))->assertForbidden();
        $this->put(route('client-experience.admin.academy.update', 'mis-pedidos'), [
            'intent' => 'save', 'summary' => 'Resumen ajeno', 'example' => 'Ejemplo ajeno', 'steps' => 'Paso ajeno',
            'published' => false, 'challenge_published' => false,
        ])->assertForbidden();
        $this->assertDatabaseCount('client_academy_editions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_editorial_examples_do_not_change_the_cases_that_are_graded(): void
    {
        $slug = 'mis-existencias';
        $this->actingAs($this->editor())->put(route('client-experience.admin.academy.update', $slug), [
            'intent' => 'save', 'summary' => 'Resumen revisado', 'steps' => 'Consulta un lote ficticio',
            'example' => 'Otro lote tiene 92 unidades físicas.', 'challenge_example' => 'Otro artículo tiene 34 unidades físicas.',
            'published' => true, 'challenge_published' => true,
        ])->assertRedirect();

        $show = route('client-portal.academy.show', $slug);
        $holder = $this->member(Client::factory()->create());
        $this->actingAs($holder)->get($show)->assertOk()->assertSeeText('Otro lote tiene 92 unidades físicas.')
            ->assertSeeText('LAB-CAJA tiene 48 unidades físicas')->assertSeeText('Otro artículo tiene 34 unidades físicas.')
            ->assertSeeText('LAB-CINTA tiene 20 unidades físicas');
        $this->post(route('client-portal.academy.assessment', $slug), ['revision' => 0, 'assessment_choice' => '36'])->assertRedirect($show);
        $this->post(route('client-portal.academy.challenge', $slug), ['revision' => 1, 'assessment_choice' => 'available'])->assertRedirect($show);
        $this->get($show)->assertSeeText('Evaluación superada')->assertSeeText('Reto superado');
    }

    private function member(Client $client, array $attributes = []): User
    {
        return User::factory()->for($client)->for(Role::query()->where('slug', Role::CLIENTE)->sole())->create($attributes);
    }

    private function editor(): User
    {
        return User::factory()->for(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
    }
}
