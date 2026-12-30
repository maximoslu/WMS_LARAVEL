<?php

namespace App\Services\Mobile;

use App\Models\MobileMfaChallenge;
use App\Models\MobileSession;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Auth\AccountTwoFactor;
use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;

final class MobileSessionService
{
    private const MAX_FACTOR_ATTEMPTS = 5;

    public function __construct(
        private readonly AccountTwoFactor $factor,
        private readonly AuditLogService $audit,
    ) {}

    public function signIn(
        Request $request,
        string $login,
        #[\SensitiveParameter] string $password,
        array $installation,
    ): array {
        $limit = 'mobile-login:'.hash('sha256', mb_strtolower($login));
        if (RateLimiter::tooManyAttempts($limit, 8)) {
            throw new MobileProblem(429, 'rate_limited', ['Retry-After' => (string) RateLimiter::availableIn($limit)]);
        }

        $result = (new Timebox)->call(function () use ($request, $login, $password, $installation): ?array {
            return DB::transaction(function () use ($request, $login, $password, $installation): ?array {
                $actor = User::query()->with(['role', 'client'])->where('email', $login)->lockForUpdate()->first();
                if ($actor === null || ! Hash::check($password, $actor->getAuthPassword()) || ! $this->enabled($actor)) {
                    return null;
                }

                if ($actor->two_factor_secret === null) {
                    return $this->start($request, $actor, $installation['id'], $installation['platform']);
                }

                $challengeId = $this->credential();
                $challenge = MobileMfaChallenge::query()->create([
                    'user_id' => $actor->id,
                    'challenge_hash' => hash('sha256', $challengeId),
                    'installation_id' => $installation['id'],
                    'platform' => $installation['platform'],
                    'factor_version' => $this->factorVersion($actor),
                    'password_stamp' => $this->passwordStamp($actor),
                    'expires_at' => now()->addMinutes(5),
                ]);
                $this->audit($request, $actor, 'mobile_mfa_requested', 'Segundo factor móvil solicitado.');

                return [
                    'id' => $challengeId,
                    'expiresAt' => $this->iso($challenge->expires_at),
                    'methods' => empty($actor->two_factor_recovery_hashes) ? ['totp'] : ['totp', 'recovery'],
                ];
            }, 3);
        }, 200000);

        if ($result === null) {
            RateLimiter::hit($limit, 300);
            $this->audit($request, null, 'mobile_signin_denied', 'Inicio de sesión móvil denegado.');

            throw new MobileProblem(401, 'invalid_credentials');
        }

        RateLimiter::clear($limit);

        return $result;
    }

    public function answerFactor(
        Request $request,
        #[\SensitiveParameter] string $challengeId,
        string $installationId,
        string $method,
        #[\SensitiveParameter] string $code,
    ): array {
        $digest = $this->digest($challengeId, 'invalid_mfa');
        $hint = MobileMfaChallenge::query()->where('challenge_hash', $digest)->first(['id', 'user_id']);
        if ($hint === null) {
            throw new MobileProblem(401, 'invalid_mfa');
        }

        $result = DB::transaction(function () use ($request, $hint, $installationId, $method, $code): ?array {
            $actor = User::query()->with(['role', 'client'])->lockForUpdate()->find($hint->user_id);
            $challenge = MobileMfaChallenge::query()->lockForUpdate()->find($hint->id);
            if ($actor === null || $challenge === null || ! $this->enabled($actor)
                || $actor->two_factor_secret === null || $challenge->installation_id !== $installationId
                || $challenge->factor_version !== $this->factorVersion($actor)
                || ! hash_equals($challenge->password_stamp, $this->passwordStamp($actor))
                || $challenge->used_at !== null || $challenge->expires_at->isPast()
                || $challenge->attempts >= self::MAX_FACTOR_ATTEMPTS) {
                return null;
            }

            $validFormat = $method === 'totp'
                ? preg_match('/\A[0-9]{6}\z/', $code) === 1
                : preg_match('/\A[A-Za-z0-9]{24}\z/', $code) === 1;
            if (! $validFormat || ! $this->factor->consume($actor, $code)) {
                $challenge->increment('attempts');
                $this->audit($request, $actor, 'mobile_mfa_denied', 'Segundo factor móvil denegado.');

                return null;
            }

            $challenge->update(['used_at' => now()]);
            $this->audit($request, $actor, 'mobile_mfa_verified', 'Segundo factor móvil verificado.');

            return $this->start($request, $actor, $installationId, $challenge->platform);
        }, 3);

        if ($result === null) {
            throw new MobileProblem(401, 'invalid_mfa');
        }

        return $result;
    }

    public function refresh(Request $request, #[\SensitiveParameter] string $token, string $installationId): array
    {
        $digest = $this->digest($token);
        $hint = MobileSession::query()->where('refresh_hash', $digest)->first(['id', 'user_id']);
        if ($hint === null) {
            throw new MobileProblem(401, 'session_revoked');
        }

        return DB::transaction(function () use ($request, $hint, $digest, $installationId): array {
            $actor = User::query()->with(['role', 'client'])->lockForUpdate()->find($hint->user_id);
            $session = MobileSession::query()->lockForUpdate()->find($hint->id);
            if ($session === null || $session->installation_id !== $installationId
                || ! hash_equals($session->refresh_hash, $digest) || ! $this->valid($session, $actor)
                || ! now()->addSeconds(2)->lt($session->refresh_expires_at)) {
                throw new MobileProblem(401, 'session_revoked');
            }

            $tokens = $this->replaceCredentials($session);
            $this->audit($request, $actor, 'mobile_session_refreshed', 'Credencial de sesión móvil renovada.');

            return $tokens;
        }, 3);
    }

    public function user(Request $request): User
    {
        return $this->activeAccess($request)->user;
    }

    public function assignmentHash(Request $request): string
    {
        return $this->hashSessionFamily($this->activeAccess($request));
    }

    public function withLockedAssignmentContext(Request $request, callable $operation): mixed
    {
        return $this->withLockedAccess($request, fn (User $actor, MobileSession $session): mixed => $operation(
            $actor, $this->hashSessionFamily($session),
        ));
    }

    public function withLockedActor(Request $request, Closure $operation): mixed
    {
        return $this->withLockedAccess($request, fn (User $actor): mixed => $operation($actor));
    }

    /** Invoke the operation with the current account and its installation session locked. */
    public function withLockedAccess(Request $request, callable $operation): mixed
    {
        $digest = $this->digest((string) $request->bearerToken());
        $known = $this->activeAccess($request);

        return DB::transaction(function () use ($known, $digest, $operation): mixed {
            $actor = User::query()->with(['role', 'client'])->lockForUpdate()->find($known->user_id);
            $session = MobileSession::query()->lockForUpdate()->find($known->id);
            $this->requireCurrentAccess($session, $actor, $digest);

            return $operation($actor, $session);
        }, 3);
    }

    private function activeAccess(Request $request): MobileSession
    {
        $digest = $this->digest((string) $request->bearerToken());
        $session = MobileSession::query()->with(['user.role', 'user.client'])->where('access_hash', $digest)->first();
        $this->requireCurrentAccess($session, $session?->user, $digest);

        return $session;
    }

    private function requireCurrentAccess(?MobileSession $session, ?User $actor, string $digest): void
    {
        if ($session === null || ! $this->valid($session, $actor) || ! hash_equals($session->access_hash, $digest)) {
            throw new MobileProblem(401, 'session_revoked');
        }
        if ($session->access_expires_at->isPast()) {
            throw new MobileProblem(401, 'access_expired');
        }
    }

    private function hashSessionFamily(MobileSession $session): string
    {
        return hash_hmac('sha256', 'wms-mobile-task-family:v1:'.$session->id, (string) config('app.key'));
    }

    public function activeForAccount(Request $request, int $page): array
    {
        $current = $this->activeAccess($request);
        $actor = $current->user;
        $sessions = MobileSession::query()->where('user_id', $actor->id)
            ->whereNull('revoked_at')->where('refresh_expires_at', '>', now())
            ->where('factor_version', $this->factorVersion($actor))
            ->where('password_stamp', $this->passwordStamp($actor))
            ->orderByDesc('id')->simplePaginate(20, page: $page);

        return [
            'items' => $sessions->getCollection()->map(fn (MobileSession $session) => [
                'id' => (string) $session->id,
                'platform' => $session->platform,
                'current' => $session->id === $current->id,
                'startedAt' => $this->iso($session->created_at),
                'expiresAt' => $this->iso($session->refresh_expires_at),
            ])->all(),
            'page' => $sessions->currentPage(),
            'nextPage' => $sessions->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    public function revokeOther(Request $request, string $id): void
    {
        $this->withLockedAccess($request, function (User $actor, MobileSession $current) use ($request, $id): void {
            if ((string) $current->id === $id) {
                throw new MobileProblem(409, 'session_is_current');
            }
            $session = MobileSession::query()->where('user_id', $actor->id)->lockForUpdate()->find($id);
            if ($session === null || ! $this->valid($session, $actor)) {
                throw new MobileProblem(404, 'not_found');
            }
            $session->update(['revoked_at' => now()]);
            $this->audit($request, $actor, 'mobile_session_revoked', 'Sesión móvil cerrada desde otra instalación.');
        });
    }

    public function revoke(Request $request): void
    {
        $digest = $this->digest((string) $request->bearerToken());
        $hint = MobileSession::query()->where('access_hash', $digest)
            ->orWhere('previous_access_hash', $digest)->first(['id', 'user_id']);
        if ($hint === null) {
            throw new MobileProblem(401, 'session_revoked');
        }

        DB::transaction(function () use ($request, $hint, $digest): void {
            $actor = User::query()->lockForUpdate()->find($hint->user_id);
            $session = MobileSession::query()->lockForUpdate()->find($hint->id);
            if ($session === null || $session->revoked_at !== null || $session->refresh_expires_at->isPast()
                || (! hash_equals($session->access_hash, $digest)
                    && ! hash_equals((string) $session->previous_access_hash, $digest))) {
                throw new MobileProblem(401, 'session_revoked');
            }

            $session->update(['revoked_at' => now()]);
            $this->audit($request, $actor, 'mobile_session_revoked', 'Sesión móvil cerrada.');
        }, 3);
    }

    private function start(Request $request, User $actor, string $installation, string $platform): array
    {
        $installationHash = hash('sha256', $installation);
        MobileSession::query()->where('user_id', $actor->id)->where('installation_hash', $installationHash)
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $session = new MobileSession([
            'user_id' => $actor->id,
            'factor_version' => $this->factorVersion($actor),
            'password_stamp' => $this->passwordStamp($actor),
            'installation_id' => $installation,
            'installation_hash' => $installationHash,
            'platform' => $platform,
            'refresh_expires_at' => now()->addHours(8),
        ]);
        $tokens = $this->replaceCredentials($session);
        $this->audit($request, $actor, 'mobile_session_started', 'Sesión móvil iniciada.');

        return $tokens;
    }

    private function replaceCredentials(MobileSession $session): array
    {
        $access = $this->credential();
        $refresh = $this->credential();
        $accessExpiry = now()->addMinutes(15)->min($session->refresh_expires_at->subSecond());
        $session->fill([
            'access_hash' => hash('sha256', $access),
            'previous_access_hash' => $session->access_hash,
            'refresh_hash' => hash('sha256', $refresh),
            'access_expires_at' => $accessExpiry,
        ])->save();

        return [
            'accessToken' => $access,
            'accessExpiresAt' => $this->iso($session->access_expires_at),
            'refreshToken' => $refresh,
            'refreshExpiresAt' => $this->iso($session->refresh_expires_at),
            'installationId' => $session->installation_id,
        ];
    }

    private function enabled(User $actor): bool
    {
        return $actor->active && Role::slugExists($actor->role?->slug ?? '')
            && ($actor->client_id === null ? ! $actor->hasRole(Role::CLIENTE) : $actor->client?->active === true);
    }

    private function valid(MobileSession $session, ?User $actor): bool
    {
        return $actor !== null && $this->enabled($actor)
            && $session->revoked_at === null && $session->refresh_expires_at->isFuture()
            && $session->factor_version === $this->factorVersion($actor)
            && hash_equals($session->password_stamp, $this->passwordStamp($actor));
    }

    private function factorVersion(User $actor): int
    {
        return (int) $actor->two_factor_version;
    }

    private function passwordStamp(User $actor): string
    {
        return hash_hmac('sha256', $actor->getAuthPassword(), (string) config('app.key'));
    }

    private function credential(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function digest(#[\SensitiveParameter] string $credential, string $code = 'session_revoked'): string
    {
        if (preg_match('/\A[0-9a-f]{64}\z/', $credential) !== 1) {
            throw new MobileProblem(401, $code);
        }

        return hash('sha256', $credential);
    }

    private function iso(CarbonInterface $date): string
    {
        return $date->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    private function audit(Request $request, ?User $actor, string $event, string $description): void
    {
        $this->audit->record(
            $event, 'mobile', $description, user: $actor,
            correlationId: MobileApiResponse::correlation($request), source: 'mobile_lab', request: $request,
        );
    }
}
