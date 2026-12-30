<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientExperience\ExperienceProgress;
use App\Services\ClientExperience\ExperienceProgressConfiguration;
use App\Services\Mobile\MobileSessionService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileExperienceRecognitionTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const DETAIL = self::API.'/portal/experience/recognition';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
    }

    public function test_detail_uses_canonical_levels_and_earned_badges_with_filtering_and_stable_pages(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-30T12:15:00Z'));
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $admin = $this->actor(Role::SUPERADMIN);
        $progress = app(ExperienceProgress::class);
        $progress->award($owner, $client->id, 'module_completed', 'academy:module:mis-pedidos');
        $progress->award($owner, $client->id, 'assessment_passed', 'academy:module:mis-pedidos');
        $progress->award($owner, $client->id, 'challenge_completed', 'academy:challenge:interpretar-parcial');
        $progress->updatePreferences($owner, $client->id, ['show_progress' => false]);

        $configuration = app(ExperienceProgressConfiguration::class);
        $settings = $configuration->read($admin);
        $levels = $settings['levels'];
        $levels[1]['label'] = 'Nivel plata del ensayo';
        $levels[1]['minimum'] = 275;
        $achievements = $settings['achievements'];
        $achievements[0]['active'] = false;
        $configuration->update($admin, ['levels' => $levels, 'achievements' => $achievements]);
        $snapshot = DB::table('client_experience_profiles')->orderBy('id')->get()->all();

        $headers = $this->headers($owner);
        $this->getJson(self::API.'/me', $headers)->assertOk()
            ->assertJsonFragment(['key' => 'experience.recognition', 'clientIds' => [(string) $client->id]]);
        $this->getJson(self::API.'/portal/experience', $headers)->assertOk()->assertJsonPath('points', null);
        $this->getJson(self::DETAIL.'?status=earned&limit=1', $headers)->assertOk()->assertExactJson([
            'state' => 'available', 'points' => 300,
            'level' => ['key' => 'silver', 'label' => 'Nivel plata del ensayo', 'minimumPoints' => 275],
            'nextLevel' => ['key' => 'gold', 'label' => 'Oro', 'minimumPoints' => 500],
            'items' => [[
                'key' => 'first-step', 'label' => 'Primer paso', 'description' => 'Empieza a conocer tu portal.',
                'criterion' => 'Completa tu primer módulo de Academia.', 'earned' => true, 'available' => false,
                'earnedAt' => '2026-12-30T12:15:00Z', 'points' => 0,
            ]],
            'page' => 1, 'nextPage' => 2,
        ]);
        $this->getJson(self::DETAIL.'?status=earned&limit=1&page=2', $headers)->assertOk()
            ->assertJsonPath('items.0.key', 'order-expert')->assertJsonPath('nextPage', 3);
        $this->getJson(self::DETAIL.'?status=earned&limit=1&page=3', $headers)->assertOk()
            ->assertJsonPath('items.0.key', 'shipping-mastery')->assertJsonPath('nextPage', null);
        $this->getJson(self::DETAIL.'?status=available&limit=1', $headers)->assertOk()
            ->assertJsonPath('items.0.key', 'inventory-specialist')->assertJsonPath('items.0.earnedAt', null)
            ->assertJsonPath('items.0.earned', false)->assertJsonPath('nextPage', 2);
        $this->getJson(self::DETAIL.'?status=all', $headers)->assertOk()->assertDontSee('my-first-order')
            ->assertJsonMissingPath('history')->assertJsonMissingPath('items.0.source')->assertJsonMissingPath('items.0.action');
        $this->getJson(self::DETAIL.'?status=earned&page=4&limit=1', $headers)->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::DETAIL.'?status=retired', $headers)->assertUnprocessable();
        $this->getJson(self::DETAIL.'?page=1001', $headers)->assertUnprocessable();
        $this->getJson(self::DETAIL.'?limit=101', $headers)->assertUnprocessable();

        $this->assertEquals($snapshot, DB::table('client_experience_profiles')->orderBy('id')->get()->all());
        $this->assertDatabaseCount('client_experience_awards', 3);
        $this->assertDatabaseCount('client_experience_achievements', 3);
        $this->assertDatabaseCount('client_experience_daily_metrics', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_detail_is_private_to_the_holder_and_cannot_take_a_client_or_user_scope_from_query(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $otherClient = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $peer = $this->actor(Role::CLIENTE, $client);
        $other = $this->actor(Role::CLIENTE, $otherClient);
        $delegate = $this->actor(Role::CLIENTE, $client, ['cases', 'reports']);
        $admin = $this->actor(Role::ADMINISTRACION, $client);
        app(ExperienceProgress::class)->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida');

        $this->getJson(self::DETAIL.'?status=earned', $this->headers($owner))->assertOk()->assertJsonPath('points', 50)
            ->assertJsonCount(1, 'items');
        foreach ([$peer, $other] as $actor) {
            $this->getJson(self::DETAIL.'?status=earned&clientId='.$client->id.'&userId='.$owner->id, $this->headers($actor))
                ->assertOk()->assertJsonPath('points', 0)->assertJsonPath('items', []);
        }
        foreach ([$delegate, $admin] as $actor) {
            $headers = $this->headers($actor);
            $this->getJson(self::DETAIL, $headers)->assertForbidden();
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'experience.recognition']);
        }

        $this->assertDatabaseCount('client_experience_profiles', 1);
        $this->assertDatabaseCount('client_experience_awards', 1);
    }

    public function test_opt_out_and_unknown_preferences_hide_recognition_and_do_not_create_profile_or_awards(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $headers = $this->headers($owner);
        $progress = app(ExperienceProgress::class);
        $progress->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida');
        $progress->updatePreferences($owner, $client->id, ['gamification_enabled' => false]);

        $empty = ['state' => 'disabled', 'points' => null, 'level' => null, 'nextLevel' => null, 'items' => [], 'page' => 1, 'nextPage' => null];
        $this->getJson(self::DETAIL.'?status=earned', $headers)->assertOk()->assertExactJson($empty);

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
        $this->getJson(self::DETAIL, $headers)->assertOk()->assertExactJson(array_replace($empty, ['state' => 'unavailable']));
        $this->assertFalse($reader->summaryCalled);
        $this->assertDatabaseCount('client_experience_profiles', 1);
        $this->assertDatabaseCount('client_experience_awards', 1);
    }

    private function actor(string $role, ?Client $client = null, ?array $grants = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'client_id' => $client?->id, 'active' => true, 'portal_permissions' => $grants,
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
