<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientExperience\ExperienceProgress;
use App\Services\ClientExperience\ExperienceProgressCatalog;
use App\Services\ClientExperience\ExperienceProgressConfiguration;
use App\Services\MerchandiseRequests\MerchandiseRequestCreationService;
use App\Support\WmsLineType;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ClientExperienceProgressTest extends TestCase
{
    use RefreshDatabase;

    private ExperienceProgress $progress;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->progress = app(ExperienceProgress::class);
    }

    public function test_private_progress_recognizes_each_academy_source_once_and_advances_level(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $sameCompany = $this->user(Role::CLIENTE, $client);
        $empty = $this->progress->summary($owner, $client->id);
        $this->assertSame('bronze', $empty['level']['key']);
        $this->assertSame(250, $empty['next']['minimum']);
        $this->assertFalse(collect($empty['achievements'])->firstWhere('key', 'first-step')['earned']);
        $this->assertFalse(collect($empty['achievements'])->contains('key', 'my-first-order'));

        $activities = [
            ['module_completed', 'academy:module:mis-pedidos'],
            ['assessment_passed', 'academy:module:mis-pedidos'],
            ['challenge_completed', 'academy:challenge:interpretar-parcial'],
        ];
        foreach ([1, 2, 3] as $attempt) {
            foreach ($activities as [$action, $source]) {
                $this->progress->award($owner, $client->id, $action, $source);
            }
        }

        DB::enableQueryLog();
        try {
            $summary = $this->progress->summary($owner, $client->id);
            $this->assertLessThanOrEqual(6, count(DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame(300, $summary['points']);
        $this->assertSame('silver', $summary['level']['key']);
        $this->assertSame('gold', $summary['next']['key']);
        $earned = collect($summary['achievements'])->where('earned', true)->keyBy('key');
        $this->assertSame(['first-step', 'order-expert', 'shipping-mastery'], $earned->keys()->all());
        $this->assertNotNull($earned['first-step']['earned_at']);
        $this->assertTrue($earned['first-step']['available']);
        $this->assertCount(6, $summary['history']);
        $this->assertSame(0, $this->progress->summary($sameCompany, $client->id)['points']);
        $this->assertDatabaseCount('client_experience_awards', 3);
        $this->assertDatabaseCount('client_experience_achievements', 3);
        $this->assertDatabaseHas('client_experience_awards', ['source_key' => hash('sha256', 'academy:module:mis-pedidos')]);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_preferences_store_for_the_owner_and_opt_out_suspends_awards_and_display(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $other = $this->user(Role::CLIENTE, $client);
        $this->assertFalse($this->progress->preferences($owner, $client->id)['animations']);
        $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida');

        $this->assertSame(
            ['gamification_enabled' => false, 'show_progress' => true, 'show_reflection' => false, 'animations' => false],
            $this->progress->updatePreferences($owner, $client->id, ['gamification_enabled' => false, 'show_reflection' => false]),
        );
        $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:mis-pedidos');
        $private = $this->progress->summary($owner, $client->id);
        $this->assertFalse($private['enabled']);
        $this->assertSame([], $private['achievements']);
        $this->assertSame([], $private['history']);
        $this->assertTrue($this->progress->preferences($other, $client->id)['show_reflection']);
        $this->assertDatabaseCount('client_experience_awards', 1);

        $this->progress->updatePreferences($owner, $client->id, ['gamification_enabled' => true]);
        $this->assertSame(50, $this->progress->summary($owner, $client->id)['points']);
        $this->assertFalse($this->progress->preferences($owner, $client->id)['show_reflection']);
    }

    public function test_inactive_users_foreign_clients_and_delegated_accounts_are_rejected(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $delegate = $this->user(Role::CLIENTE, $client, ['portal_permissions' => ['orders']]);
        $inactive = $this->user(Role::CLIENTE, $client, ['active' => false]);
        $staff = $this->user(Role::ADMINISTRACION, $client);

        foreach ([[$owner, $other->id], [$delegate, $client->id], [$inactive, $client->id], [$staff, $client->id]] as [$actor, $scope]) {
            $this->denied(404, fn () => $this->progress->summary($actor, $scope));
            $this->denied(404, fn () => $this->progress->preferences($actor, $scope));
            $this->denied(404, fn () => $this->progress->updatePreferences($actor, $scope, ['animations' => true]));
            $this->progress->award($actor, $scope, 'module_completed', 'academy:module:bienvenida');
        }

        $owner->forceFill(['portal_permissions' => []])->save();
        $this->denied(404, fn () => $this->progress->summary($owner, $client->id));
        $this->assertDatabaseCount('client_experience_profiles', 0);
        $this->assertDatabaseCount('client_experience_awards', 0);
    }

    public function test_daily_limits_follow_madrid_and_lifetime_limits_bound_training_awards(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $day = Carbon::parse('2026-12-29 22:30:00', 'UTC');
        $this->travelTo($day);
        foreach (range(1, 10) as $module) {
            $this->progress->award($owner, $client->id, 'module_completed', "academy:module:modulo-$module");
        }
        $this->assertSame(9, DB::table('client_experience_awards')->where('earned_on', '2026-12-29')->count());

        $this->travelTo($day->copy()->addHour());
        $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:modulo-10');
        $this->assertSame(1, DB::table('client_experience_awards')->where('earned_on', '2026-12-30')->count());

        foreach (range(11, 34) as $module) {
            $this->travelTo($day->copy()->addDays($module - 9));
            $this->progress->award($owner, $client->id, 'module_completed', "academy:module:modulo-$module");
        }
        $this->assertSame(1500, $this->progress->summary($owner, $client->id)['points']);
        $this->assertCount(20, $this->progress->summary($owner, $client->id)['history']);
        $this->assertDatabaseCount('client_experience_awards', 30);
    }

    public function test_reserved_signals_and_unrecognised_sources_do_not_create_progress(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        foreach ([
            ['profile_completed', 'profile'],
            ['first_correct_order', 'pedido-ensayo'],
            ['correct_order', 'pedido-ensayo'],
            ['first_import', 'importacion-ensayo'],
            ['constructive_suggestion', 'sugerencia-ensayo'],
            ['module_completed', 'academy:challenge:interpretar-parcial'],
            ['assessment_passed', 'modulo-sin-prefijo'],
        ] as [$action, $source]) {
            $this->progress->award($owner, $client->id, $action, $source);
        }
        $this->assertDatabaseCount('client_experience_awards', 0);
        $this->assertDatabaseCount('client_experience_profiles', 0);
    }

    public function test_after_commit_defers_award_and_rollbacks_do_not_register_progress(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $original = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida');
            $this->assertDatabaseCount('client_experience_awards', 0);
        } finally {
            DB::rollBack($original);
        }
        $this->assertDatabaseCount('client_experience_awards', 0);

        DB::transaction(fn () => $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida'));
        $this->assertDatabaseCount('client_experience_awards', 1);
    }

    public function test_a_progress_storage_failure_leaves_the_existing_order_path_operational(): void
    {
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $article = Item::factory()->for($client)->create();
        $unavailableTable = 'client_experience_awards';
        DB::connection()->beforeExecuting(function (string $query) use (&$unavailableTable): void {
            if ($unavailableTable !== null && str_contains($query, $unavailableTable)) {
                throw new RuntimeException('Fallo sintético del libro de progreso.');
            }
        });
        try {
            $order = DB::transaction(function () use ($client, $owner, $article): MerchandiseRequest {
                $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida');

                return app(MerchandiseRequestCreationService::class)->create($client->id, $owner, [], [[
                    'item_id' => $article->id, 'stock_pallet_id' => null, 'line_type' => WmsLineType::UNIT,
                    'stock_peak_index' => null, 'lot' => null, 'units_per_pallet' => 1,
                    'units_per_peak' => null, 'requested_pallets' => 0, 'requested_peaks' => 0, 'requested_units' => 2,
                ]]);
            });
            $this->assertSame(MerchandiseRequest::STATUS_PENDING, $order->fresh()->status);
            $this->assertSame(2, (int) $order->lines()->sole()->requested_units);
            $this->assertDatabaseCount('client_experience_profiles', 0);
            $this->progress->updatePreferences($owner, $client->id, ['show_reflection' => false]);
            $this->assertFalse($this->progress->summary($owner, $client->id)['enabled']);
            $this->assertFalse($this->progress->preferences($owner, $client->id)['show_reflection']);
            $unavailableTable = 'client_experience_profiles';
            $this->assertSame([], $this->progress->preferences($owner, $client->id));
            try {
                $this->progress->updatePreferences($owner, $client->id, ['show_reflection' => true]);
                $this->fail('Se informó éxito después del fallo de escritura.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('preferences', $exception->errors());
            }
            $this->assertDatabaseCount('inventory_movements', 0);
            $this->assertDatabaseCount('stock_reservations', 0);
        } finally {
            $unavailableTable = null;
        }

        $this->assertFalse($this->progress->preferences($owner, $client->id)['show_reflection']);
        $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida');
        $this->assertSame(50, $this->progress->summary($owner, $client->id)['points']);
    }

    public function test_global_configuration_authorizes_audits_and_preserves_previously_awarded_points(): void
    {
        $config = app(ExperienceProgressConfiguration::class);
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $admin = $this->user(Role::SUPERADMIN);
        foreach ([$owner, $this->user(Role::ADMINISTRACION), $this->user(Role::SUPERADMIN, $client)] as $actor) {
            $this->denied(403, fn () => $config->read($actor));
            $this->denied(403, fn () => $config->update($actor, ['enabled' => false]));
        }
        $this->assertCount(6, $config->read($admin)['levels']);
        $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida');

        $levels = ExperienceProgressCatalog::LEVELS;
        $levels[1]['minimum'] = 100;
        $updated = ['scores' => ['module_completed' => '80'], 'levels' => $levels];
        $this->assertSame(80, $config->update($admin, $updated)['scores']['module_completed']);
        $config->update($admin, $updated);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', ['event' => 'client_experience_configuration_updated', 'user_id' => $admin->id]);

        $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:mis-pedidos');
        $this->assertSame(130, $this->progress->summary($owner, $client->id)['points']);
        $this->assertSame('silver', $this->progress->summary($owner, $client->id)['level']['key']);
        $config->update($admin, ['enabled' => false]);
        $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:mis-existencias');
        $this->assertFalse($this->progress->summary($owner, $client->id)['enabled']);
        $config->update($admin, ['enabled' => true]);
        $this->assertSame(130, $this->progress->summary($owner, $client->id)['points']);
        $this->assertDatabaseCount('client_experience_awards', 2);
    }

    public function test_invalid_rules_are_rejected_and_earned_badges_keep_their_original_description(): void
    {
        $config = app(ExperienceProgressConfiguration::class);
        $client = Client::factory()->create(['active' => true]);
        $owner = $this->user(Role::CLIENTE, $client);
        $admin = $this->user(Role::SUPERADMIN);
        $levels = ExperienceProgressCatalog::LEVELS;
        $levels[1]['minimum'] = 0;
        foreach ([['scores' => ['module_completed' => -5]], ['levels' => $levels], ['cash_value' => 12]] as $settings) {
            try {
                $config->update($admin, $settings);
                $this->fail('Se guardaron reglas no válidas.');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
        $this->assertDatabaseCount('audit_logs', 0);

        $first = ExperienceProgressCatalog::defaults()['achievements'][0];
        $first['points'] = 250;
        $threshold = array_replace($first, ['key' => 'hito-prueba', 'label' => 'Hito de ensayo', 'action' => null, 'threshold' => 300, 'points' => 3]);
        $config->update($admin, ['achievements' => [$threshold, $first]]);
        $this->progress->award($owner, $client->id, 'module_completed', 'academy:module:bienvenida');
        $this->assertSame(303, $this->progress->summary($owner, $client->id)['points']);

        $first['label'] = 'Primer paso editado';
        $config->update($admin, ['achievements' => [$first]]);
        $current = $this->progress->summary($owner, $client->id);
        $this->assertSame(['Primer paso', 'Hito de ensayo'], array_column($current['achievements'], 'label'));
        $this->assertSame(303, $current['points']);
        $this->assertFalse(collect($current['achievements'])->firstWhere('key', 'hito-prueba')['available']);
        $this->assertDatabaseCount('client_experience_achievements', 2);
    }

    private function user(string $role, ?Client $client = null, array $attributes = []): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create($attributes + ['active' => true, 'client_id' => $client?->id]);
    }

    private function denied(int $status, callable $call): void
    {
        try {
            $call();
            $this->fail('Se permitió acceso fuera de ámbito.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        }
    }
}
