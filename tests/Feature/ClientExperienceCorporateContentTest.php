<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientExperiencePublication;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientExperience\CorporateContent;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ClientExperienceCorporateContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->seed(RoleSeeder::class);

        if (! Route::has('client-experience.content.index')) {
            Route::middleware('web')->group(base_path('routes/client-experience-content.php'));
            Route::getRoutes()->refreshNameLookups();
        }
    }

    public function test_catalog_has_one_distinct_reflection_per_calendar_day_and_unique_slogans(): void
    {
        $dates = [];
        $slogans = [];
        $from = CarbonImmutable::parse('2028-01-01', CorporateContent::TIMEZONE);
        $until = $from->addYear();
        for ($date = $from; $date->lt($until); $date = $date->addDay()) {
            $content = CorporateContent::catalog($date);
            $this->assertNotSame('', trim($content['reflection']));
            $this->assertLessThanOrEqual(320, mb_strlen($content['reflection']));
            $this->assertNotSame('', trim($content['slogan']));
            $this->assertLessThanOrEqual(140, mb_strlen($content['slogan']));
            $this->assertNotSame(end($slogans), $content['slogan']);
            $dates[] = $content['reflection'];
            $slogans[] = $content['slogan'];
        }

        $this->assertCount(366, array_unique($dates));
        $this->assertGreaterThanOrEqual(60, count(array_unique($slogans)));
    }

    public function test_madrid_midnight_leap_day_and_per_field_catalog_fallbacks(): void
    {
        $date = CarbonImmutable::parse('2028-02-29', CorporateContent::TIMEZONE);
        ClientExperiencePublication::query()->create(['publication_date' => '2028-02-29', 'reflection' => 'Texto de prueba para el día bisiesto']);
        ClientExperiencePublication::query()->create(['publication_date' => '2028-03-01', 'slogan' => 'Eslogan programado de prueba']);
        $this->travelTo(CarbonImmutable::parse('2028-02-28 22:59:59', 'UTC'));
        $previous = CorporateContent::today();
        $this->assertSame(CorporateContent::catalog($date->subDay()), $previous);
        $this->travelTo(CarbonImmutable::parse('2028-02-28 23:00:00', 'UTC'));
        $catalog = CorporateContent::catalog($date);
        $this->assertSame(['reflection' => 'Texto de prueba para el día bisiesto', 'slogan' => $catalog['slogan']], CorporateContent::today());
        $this->travelTo(CarbonImmutable::parse('2028-02-29 20:30:00', 'UTC'));
        $this->assertSame('Texto de prueba para el día bisiesto', CorporateContent::today()['reflection']);
        $this->travelTo(CarbonImmutable::parse('2028-02-29 23:00:00', 'UTC'));
        $march = CorporateContent::today();
        $this->assertSame(['reflection' => CorporateContent::catalog($date->addDay())['reflection'], 'slogan' => 'Eslogan programado de prueba'], $march);
        $this->travelTo(CarbonImmutable::parse('2029-03-01 05:00:00', 'UTC'));
        $this->assertSame($march['reflection'], CorporateContent::today()['reflection']);
    }

    public function test_catalog_still_resolves_when_the_publication_table_is_unavailable(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-03-26 22:01:00', 'UTC'));
        $expected = CorporateContent::catalog(CarbonImmutable::parse('2028-03-27', CorporateContent::TIMEZONE));
        Schema::drop('client_experience_publications');

        $this->assertSame($expected, CorporateContent::today());
    }

    public function test_only_authorized_global_editors_can_view_schedule_preview_or_update(): void
    {
        $url = route('client-experience.content.index');
        $preview = route('client-experience.content.preview');
        $update = route('client-experience.content.update');
        $this->get($url)->assertRedirect(route('login'));
        $client = Client::factory()->create();
        $editor = $this->actor(Role::ADMINISTRACION);
        $scoped = $this->actor(Role::ADMINISTRACION, ['client_id' => $client->id]);
        $clientActor = $this->actor(Role::CLIENTE, ['client_id' => $client->id]);
        $disabled = $this->actor(Role::SUPERADMIN, ['active' => false]);
        $delegated = $this->actor(Role::CLIENTE, ['client_id' => $client->id, 'portal_permissions' => ['reports']]);
        config(['client_experience_content.editor_ids' => [$editor->id, $scoped->id, $clientActor->id]]);

        foreach ([$this->actor(Role::ADMINISTRACION), $this->actor(Role::ALMACEN), $scoped, $clientActor, $disabled, $delegated] as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
            $this->put($preview)->assertForbidden();
            $this->put($update)->assertForbidden();
        }
        $this->actingAs($editor)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->actor(Role::SUPERADMIN))->get($url)->assertOk();
        $this->assertDatabaseCount('client_experience_publications', 0);
    }

    public function test_preview_does_not_write_and_scheduling_audits_changes_without_losing_a_newer_edit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-28 23:15:00', 'UTC'));
        $global = $this->actor(Role::SUPERADMIN);
        $editor = $this->actor(Role::ADMINISTRACION);
        config(['client_experience_content.editor_ids' => [$editor->id]]);
        $preview = route('client-experience.content.preview');
        $update = route('client-experience.content.update');
        $date = '2028-03-01';
        $content = ['publication_date' => $date, 'reflection' => '<b>Reflexión segura</b>', 'slogan' => '', 'version' => 0];

        $this->actingAs($global)->put($preview, $content)->assertOk()
            ->assertSee('Vista previa de los cambios')->assertSee('&lt;b&gt;Reflexión segura&lt;/b&gt;', false)
            ->assertDontSee('<b>Reflexión segura</b>', false);
        $this->assertDatabaseCount('client_experience_publications', 0);
        $this->assertDatabaseCount('audit_logs', 0);

        $url = route('client-experience.content.index', ['date' => $date]);
        $this->put($update, $content)->assertRedirect($url)->assertSessionHas('status', 'Programación guardada.');
        $this->assertDatabaseHas('client_experience_publications', ['publication_date' => $date, 'reflection' => '<b>Reflexión segura</b>', 'slogan' => null, 'version' => 1]);
        $this->put($update, array_replace($content, ['version' => 1]))->assertRedirect($url);
        $this->assertDatabaseCount('audit_logs', 1);

        $this->actingAs($editor)->putJson($update, array_replace($content, ['slogan' => 'Texto antiguo']))->assertUnprocessable()
            ->assertJsonValidationErrors(['version']);
        $this->assertDatabaseHas('client_experience_publications', ['publication_date' => $date, 'slogan' => null, 'version' => 1]);
        $this->put($update, array_replace($content, ['reflection' => '', 'slogan' => 'Eslogan nuevo', 'version' => 1]))->assertRedirect($url);
        $this->assertDatabaseHas('client_experience_publications', ['publication_date' => $date, 'reflection' => null, 'slogan' => 'Eslogan nuevo', 'version' => 2]);

        $revisions = AuditLog::query()->where('module', 'client_experience')->orderBy('id')->get();
        $this->assertSame([$global->id, $editor->id], $revisions->pluck('user_id')->all());
        $this->assertSame('<b>Reflexión segura</b>', $revisions->last()->old_values['reflection']);
        $this->assertSame('Eslogan nuevo', $revisions->last()->new_values['slogan']);
        $this->assertSame($date, $revisions->last()->metadata['publication_date']);
        $this->get(route('client-experience.content.index', ['tab' => 'historial']))->assertOk()
            ->assertSee('Historial editorial')->assertSee('Eslogan nuevo')->assertSee('Versión 2');

        $this->putJson($update, ['publication_date' => '2028-02-29', 'reflection' => 'Hoy en Madrid', 'version' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['publication_date']);
        $this->assertDatabaseCount('client_experience_publications', 1);
    }

    private function actor(string $role, array $attributes = []): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create($attributes);
    }
}
