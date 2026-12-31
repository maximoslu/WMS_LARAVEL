<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileExperienceLabFixture;
use Tests\TestCase;

final class MobileExperienceLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_academy_fixture_credits_the_holder_audits_the_reads_and_retires_only_the_cohort(): void
    {
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $aurora = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $prototype = User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => $aurora->id, 'email' => 'aurora@mobile-lab.test', 'active' => true, 'portal_permissions' => null,
        ]);
        $fixture = new MobileExperienceLabFixture('RL4700000001');
        $manifest = $fixture->seed();
        $owner = $this->headers($manifest['ownerLogin']);
        $delegate = $this->headers($manifest['delegateLogin']);

        $this->getJson('/api/mobile/v1/portal/experience', $owner)->assertOk()
            ->assertJsonPath('academyCompleted', 1)->assertJsonPath('points', $manifest['points']);
        $this->getJson('/api/mobile/v1/portal/experience/recognition?status=earned&limit=1', $owner)->assertOk()
            ->assertJsonPath('items.0.key', $manifest['earnedKey'])->assertJsonPath('points', $manifest['points'])
            ->assertJsonCount(1, 'items');
        $this->getJson('/api/mobile/v1/portal/experience/recognition', $delegate)->assertForbidden();
        $this->assertSame([
            'readOnly' => true, 'academyAttempts' => 1, 'awards' => 2, 'achievements' => 1,
            'newEvents' => 0, 'newNotes' => 0, 'newNotices' => 0, 'sha256' => $manifest['sha256'],
        ], $fixture->audit($manifest['sha256']));

        DB::table('client_experience_profiles')->where('client_id', $manifest['clientId'])->increment('points');
        try {
            $fixture->audit($manifest['sha256']);
            $this->fail('El auditor debe rechazar cambios de saldo aunque conserve las filas.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('modificó el saldo', $exception->getMessage());
        }

        $this->assertSame(['retiredClients' => 1, 'retiredAccounts' => 2, 'revokedSessions' => 2], $fixture->close());
        $this->assertTrue($prototype->fresh()->active);
        $this->assertTrue($aurora->fresh()->active);
        $this->assertDatabaseHas('clients', ['id' => $manifest['clientId'], 'active' => false]);
        $this->assertDatabaseCount('client_experience_achievements', 1);
        $this->getJson('/api/mobile/v1/portal/experience/recognition', $owner)->assertUnauthorized();
    }

    private function headers(string $login): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $login, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
