<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileInboundAlertPreferenceTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/mobile/v1';

    private const PREFERENCE = self::API.'/notifications/inbound/preferences';

    private const CAPABILITY = ['key' => 'notifications.inbound.preferences'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.inbound_inbox' => true, 'mobile.inbound_alert_preferences' => true]);
        Notification::fake();
        Queue::fake();
    }

    public function test_opt_in_is_explicit_idempotent_and_isolated_to_account_and_installation(): void
    {
        $actor = $this->operator();
        $one = $this->start($actor, (string) Str::uuid());
        $two = $this->start($actor, (string) Str::uuid());
        $otherActor = $this->start($this->operator(), $one['installationId']);

        $this->getJson(self::PREFERENCE)->assertUnauthorized();
        $this->getJson(self::API.'/me', $this->as($one))->assertOk()->assertJsonFragment(self::CAPABILITY);
        $this->getJson(self::PREFERENCE, $this->as($one))->assertOk()
            ->assertExactJson(['mode' => 'laboratory', 'consent' => false, 'eligible' => false]);
        $this->postJson(self::PREFERENCE, ['consent' => 'true'], $this->as($one))->assertUnprocessable();
        $this->postJson(self::PREFERENCE, [], $this->as($one))->assertUnprocessable();
        $this->postJson(self::PREFERENCE, ['consent' => true, 'token' => 'synthetic'], $this->as($one))->assertUnprocessable();
        $this->postJson(self::PREFERENCE.'?installationId=synthetic', ['consent' => true], $this->as($one))->assertUnprocessable();
        $this->assertSame(0, MobileSession::query()->where('lab_inbound_alert_consent', true)->count());

        $this->postJson(self::PREFERENCE, ['consent' => true], $this->as($one))->assertOk()
            ->assertExactJson(['mode' => 'laboratory', 'consent' => true, 'eligible' => true]);
        $saved = MobileSession::query()->where('lab_inbound_alert_consent', true)->sole();
        $this->travel(2)->seconds();
        $this->postJson(self::PREFERENCE, ['consent' => true], $this->as($one))->assertOk()->assertJsonPath('eligible', true);
        $this->assertTrue($saved->updated_at->eq(MobileSession::query()->where('lab_inbound_alert_consent', true)->sole()->updated_at));
        foreach ([$two, $otherActor] as $session) {
            $this->getJson(self::PREFERENCE, $this->as($session))->assertOk()->assertJsonPath('consent', false);
        }
        $this->postJson(self::PREFERENCE, ['consent' => false], $this->as($one))->assertOk()->assertJsonPath('eligible', false);
        $this->assertSame(0, MobileSession::query()->where('lab_inbound_alert_consent', true)->count());
        $this->assertDatabaseCount('mobile_inbound_alert_reads', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_rotation_preserves_the_family_but_replacement_and_either_logout_revoke_it(): void
    {
        $actor = $this->operator();
        $installation = (string) Str::uuid();
        $one = $this->start($actor, $installation);
        $two = $this->start($actor, (string) Str::uuid());
        $this->postJson(self::PREFERENCE, ['consent' => true], $this->as($one))->assertOk();
        $rotated = $this->postJson(self::API.'/auth/sessions/refresh', [
            'installationId' => $installation, 'refreshToken' => $one['refreshToken'],
        ], ['X-Mobile-Revision' => '1'])->assertOk()->json();
        $this->getJson(self::PREFERENCE, $this->as($one))->assertUnauthorized();
        $this->getJson(self::PREFERENCE, $this->as($rotated))->assertOk()->assertJsonPath('eligible', true);

        $replacement = $this->start($actor, $installation);
        $this->getJson(self::PREFERENCE, $this->as($rotated))->assertUnauthorized();
        $this->getJson(self::PREFERENCE, $this->as($replacement))->assertOk()->assertJsonPath('eligible', false);
        $this->postJson(self::PREFERENCE, ['consent' => true], $this->as($replacement))->assertOk();
        $replacementId = MobileSession::query()->where('installation_id', $installation)->whereNull('revoked_at')->sole()->id;
        $this->deleteJson(self::API.'/auth/sessions/'.$replacementId, [], $this->as($two))->assertNoContent();
        $this->postJson(self::PREFERENCE, ['consent' => true], $this->as($replacement))->assertUnauthorized();

        $signedOut = $this->start($actor, $installation);
        $this->postJson(self::PREFERENCE, ['consent' => true], $this->as($signedOut))->assertOk();
        $this->deleteJson(self::API.'/auth/sessions/current', [], $this->as($signedOut))->assertNoContent();
        $this->getJson(self::PREFERENCE, $this->as($signedOut))->assertUnauthorized();
        $fresh = $this->as($this->start($actor, $installation));
        $this->getJson(self::PREFERENCE, $fresh)->assertOk()->assertJsonPath('eligible', false);
        $this->postJson(self::PREFERENCE, ['consent' => true], $fresh)->assertOk();
        $this->travel(9)->hours();
        $this->getJson(self::PREFERENCE, $fresh)->assertUnauthorized();
    }

    public function test_flag_and_current_inbox_scope_gate_eligibility_and_allow_withdrawal_after_scope_loss(): void
    {
        $actor = $this->operator();
        $session = $this->as($this->start($actor, (string) Str::uuid()));
        config(['mobile.inbound_alert_preferences' => false]);
        $this->getJson(self::PREFERENCE, $session)->assertNotFound();
        $this->postJson(self::PREFERENCE, ['consent' => true], $session)->assertNotFound();
        $this->getJson(self::API.'/me', $session)->assertOk()->assertJsonMissing(self::CAPABILITY);
        $this->getJson(self::API.'/notifications', $session)->assertOk();
        config(['mobile.inbound_alert_preferences' => true, 'mobile.variant' => 'stable']);
        $this->getJson(self::PREFERENCE, $session)->assertNotFound();
        config(['mobile.variant' => 'grouped']);
        $outside = $this->as($this->start($this->operator(withScope: false), (string) Str::uuid()));
        $this->getJson(self::PREFERENCE, $outside)->assertForbidden();
        $this->postJson(self::PREFERENCE, ['consent' => true], $outside)->assertForbidden();
        $this->postJson(self::PREFERENCE, ['consent' => true], $session)->assertOk();
        OperationalTaskScope::query()->where('user_id', $actor->id)->delete();
        $this->getJson(self::API.'/me', $session)->assertOk()->assertJsonMissing(self::CAPABILITY);
        $this->getJson(self::PREFERENCE, $session)->assertOk()
            ->assertExactJson(['mode' => 'laboratory', 'consent' => true, 'eligible' => false]);
        $this->postJson(self::PREFERENCE, ['consent' => true], $session)->assertForbidden();
        $this->postJson(self::PREFERENCE, ['consent' => false], $session)->assertOk()->assertJsonPath('consent', false);
        $this->getJson(self::PREFERENCE, $session)->assertForbidden();
    }

    private function operator(bool $withScope = true): User
    {
        $actor = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create();
        if ($withScope) {
            $client = Client::factory()->create(['active' => true]);
            $warehouse = Warehouse::factory()->create(['client_id' => $client->id, 'active' => true]);
            OperationalTaskScope::query()->create([
                'user_id' => $actor->id, 'client_id' => $client->id,
                'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
        }

        return $actor;
    }

    private function start(User $actor, string $installation): array
    {
        return app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => $installation, 'platform' => 'android'],
        );
    }

    private function as(array $session): array
    {
        return ['Authorization' => 'Bearer '.$session['accessToken'], 'X-Mobile-Revision' => '1'];
    }
}
