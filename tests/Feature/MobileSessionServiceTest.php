<?php

namespace Tests\Feature;

use App\Models\MobileSession;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AccountTwoFactor;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\TestCase;

final class MobileSessionServiceTest extends TestCase
{
    private const PASSWORD = 'Fixture-only-mobile-account-900';

    private MobileSessionService $sessions;

    protected function setUp(): void
    {
        parent::setUp();

        // Crear solamente tablas en una conexión efímera. Un error de configuración
        // aborta antes de ejecutar migraciones o consultas de datos.
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || DB::connection()->getDriverName() !== 'sqlite'
            || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }

        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        $this->sessions = $this->app->make(MobileSessionService::class);
    }

    public function test_credentials_are_opaque_and_rotated_once_and_expired_access_can_be_revoked(): void
    {
        $actor = $this->actor();
        $initial = $this->signIn($actor);
        $stored = MobileSession::query()->sole();
        $this->assertSame(hash('sha256', $initial['accessToken']), $stored->access_hash);
        $this->assertSame(hash('sha256', $initial['refreshToken']), $stored->refresh_hash);
        $this->assertSame($actor->id, $this->sessions->user($this->request($initial['accessToken']))->id);

        $this->travel(16)->minutes();
        $this->denied('access_expired', fn () => $this->sessions->user($this->request($initial['accessToken'])));
        $rotated = $this->sessions->refresh($this->request(), $initial['refreshToken'], 'fixture-one');
        $this->assertNotSame($initial['refreshToken'], $rotated['refreshToken']);

        $this->denied('session_revoked',
            fn () => $this->sessions->refresh($this->request(), $initial['refreshToken'], 'fixture-one'));
        $this->assertSame($actor->id, $this->sessions->user($this->request($rotated['accessToken']))->id);

        $this->sessions->revoke($this->request($initial['accessToken']));
        $this->denied('session_revoked', fn () => $this->sessions->user($this->request($rotated['accessToken'])));
        $this->denied('session_revoked',
            fn () => $this->sessions->refresh($this->request(), $rotated['refreshToken'], 'fixture-one'));
    }

    public function test_a_real_totp_code_is_consumed_once_and_bound_to_the_installation(): void
    {
        $actor = $this->actor();
        $secret = $this->app->make(AccountTwoFactor::class)->newSecret();
        $actor->forceFill(['two_factor_secret' => $secret, 'two_factor_version' => 1])->save();
        $challenge = $this->signIn($actor);
        $this->assertSame(['totp'], $challenge['methods']);
        $this->assertArrayNotHasKey('accessToken', $challenge);
        $code = $this->app->make(Google2FA::class)->getCurrentOtp($secret);

        $this->denied('invalid_mfa',
            fn () => $this->sessions->answerFactor($this->request(), $challenge['id'], 'fixture-two', 'totp', $code));
        $session = $this->sessions->answerFactor($this->request(), $challenge['id'], 'fixture-one', 'totp', $code);
        $this->assertSame($actor->id, $this->sessions->user($this->request($session['accessToken']))->id);

        $this->denied('invalid_mfa',
            fn () => $this->sessions->answerFactor($this->request(), $challenge['id'], 'fixture-one', 'totp', $code));
        $next = $this->signIn($actor);
        $this->denied('invalid_mfa',
            fn () => $this->sessions->answerFactor($this->request(), $next['id'], 'fixture-one', 'totp', $code));
    }

    public function test_a_recovery_code_can_be_consumed_once(): void
    {
        $actor = $this->actor();
        $factor = $this->app->make(AccountTwoFactor::class);
        $code = $factor->newRecoveryCodes()[0];
        $actor->forceFill([
            'two_factor_secret' => $factor->newSecret(),
            'two_factor_version' => 1,
            'two_factor_recovery_hashes' => [hash('sha256', $code)],
        ])->save();
        $challenge = $this->signIn($actor);
        $this->assertSame(['totp', 'recovery'], $challenge['methods']);

        $this->sessions->answerFactor($this->request(), $challenge['id'], 'fixture-one', 'recovery', $code);

        $next = $this->signIn($actor);
        $this->assertSame(['totp'], $next['methods']);
        $this->denied('invalid_mfa',
            fn () => $this->sessions->answerFactor($this->request(), $next['id'], 'fixture-one', 'recovery', $code));
    }

    public function test_deactivation_and_changes_to_password_or_mfa_invalidate_the_existing_session(): void
    {
        $actor = $this->actor();
        $session = $this->signIn($actor);
        $actor->update(['active' => false]);
        $this->denied('session_revoked', fn () => $this->sessions->user($this->request($session['accessToken'])));
        $this->denied('invalid_credentials', fn () => $this->signIn($actor));

        $actor->update(['active' => true]);
        $new = $this->signIn($actor);
        $actor->update(['password' => 'Another-fixture-password']);
        $this->denied('session_revoked', fn () => $this->sessions->user($this->request($new['accessToken'])));

        $actor->update(['password' => self::PASSWORD]);
        $beforeFactor = $this->signIn($actor);
        $actor->forceFill(['two_factor_version' => 2])->save();
        $this->denied('session_revoked',
            fn () => $this->sessions->refresh($this->request(), $beforeFactor['refreshToken'], 'fixture-one'));
    }

    public function test_a_session_can_list_and_revoke_only_other_live_families_of_its_account(): void
    {
        $actor = $this->actor();
        $current = $this->signIn($actor);
        $other = $this->signIn($actor, 'fixture-two', 'android');
        $outside = $this->signIn($this->actor());
        $otherId = (string) MobileSession::query()->where('access_hash', hash('sha256', $other['accessToken']))->sole()->id;
        $outsideId = (string) MobileSession::query()->where('access_hash', hash('sha256', $outside['accessToken']))->sole()->id;
        $request = $this->request($current['accessToken']);

        $list = $this->sessions->activeForAccount($request, 1);
        $this->assertCount(2, $list['items']);
        $this->assertSame(['id', 'platform', 'current', 'startedAt', 'expiresAt'], array_keys($list['items'][0]));
        $this->assertSame($otherId, $list['items'][0]['id']);
        $this->assertSame('android', $list['items'][0]['platform']);
        $this->assertFalse($list['items'][0]['current']);
        $this->assertTrue($list['items'][1]['current']);
        $this->assertNull($list['nextPage']);
        $this->denied('not_found', fn () => $this->sessions->revokeOther($request, $outsideId), 404);
        $this->denied('session_is_current', fn () => $this->sessions->revokeOther($request, $list['items'][1]['id']), 409);

        $rotated = $this->sessions->refresh($this->request(), $other['refreshToken'], 'fixture-two');
        $this->sessions->revokeOther($request, $otherId);
        $this->denied('session_revoked', fn () => $this->sessions->user($this->request($rotated['accessToken'])));
        $this->denied('session_revoked', fn () => $this->sessions->refresh($this->request(), $rotated['refreshToken'], 'fixture-two'));
        $this->denied('not_found', fn () => $this->sessions->revokeOther($request, $otherId), 404);
        $this->assertCount(1, $this->sessions->activeForAccount($request, 1)['items']);
        $this->assertNotSame($actor->id, $this->sessions->user($this->request($outside['accessToken']))->id);
    }

    public function test_installation_replacement_invalidates_only_that_installation(): void
    {
        $actor = $this->actor();
        $first = $this->signIn($actor);
        $second = $this->signIn($actor, 'fixture-two');
        $replacement = $this->signIn($actor);

        $this->denied('session_revoked', fn () => $this->sessions->user($this->request($first['accessToken'])));
        $this->assertSame($actor->id, $this->sessions->user($this->request($second['accessToken']))->id);
        $this->assertCount(2, $this->sessions->activeForAccount($this->request($replacement['accessToken']), 1)['items']);
    }

    private function actor(): User
    {
        return User::factory()->create([
            'password' => self::PASSWORD,
            'role_id' => Role::query()->where('slug', Role::ALMACEN)->sole()->id,
            'active' => true,
        ]);
    }

    private function signIn(User $actor, string $installation = 'fixture-one', string $platform = 'web'): array
    {
        return $this->sessions->signIn($this->request(), $actor->email, self::PASSWORD, ['id' => $installation, 'platform' => $platform]);
    }

    private function request(?string $token = null): Request
    {
        $request = Request::create('https://localhost:18191/api/mobile/v1/me');
        if ($token !== null) {
            $request->headers->set('Authorization', 'Bearer '.$token);
        }

        return $request;
    }

    private function denied(string $code, callable $call, int $status = 401): void
    {
        try {
            $call();
            $this->fail("La operación debería haberse denegado con $code.");
        } catch (MobileProblem $error) {
            $this->assertSame($status, $error->getStatusCode());
            $this->assertSame($code, $error->problemCode);
        }
    }
}
