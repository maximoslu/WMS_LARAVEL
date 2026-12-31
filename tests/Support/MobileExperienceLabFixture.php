<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Client;
use App\Models\MobileSession;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientExperience\ClientAcademyCatalog;
use App\Services\ClientExperience\ClientAcademyProgress;
use App\Services\ClientExperience\PortalExperience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class MobileExperienceLabFixture
{
    private const MODULE = 'bienvenido';

    private const EARNED = 'first-step';

    private const GRANTS = ['owner' => null, 'delegate' => ['reports']];

    private readonly string $code;

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->code = 'MOB-'.$cohort.'-EXP-PROGRESS';
    }

    public function seed(): array
    {
        $logins = $this->logins();
        $module = app(ClientAcademyCatalog::class)->published()[self::MODULE] ?? null;
        if ($module === null) {
            throw new RuntimeException('El módulo de bienvenida no está publicado.');
        }

        [$client, $owner] = DB::transaction(function () use ($logins, $module): array {
            if (Client::query()->where('code', $this->code)->exists() || User::query()->whereIn('email', $logins)->exists()) {
                throw new RuntimeException('Conserva el resultado existente y usa una cohorte nueva de Experience.');
            }
            $prototype = User::query()->where('email', 'aurora@mobile-lab.test')->where('active', true)
                ->whereNull('portal_permissions')->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
                ->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA')->where('active', true))->sole();
            $client = Client::query()->create([
                'code' => $this->code, 'name' => 'Cliente sintético Experience '.$this->cohort, 'active' => true,
            ]);
            $actors = [];
            foreach (self::GRANTS as $account => $grants) {
                $actors[$account] = User::query()->create([
                    'name' => 'Cuenta sintética Experience '.$account.' '.$this->cohort, 'email' => $logins[$account],
                    'client_id' => $client->id, 'role_id' => $prototype->role_id, 'active' => true,
                    'portal_permissions' => $grants, 'password' => $prototype->getAuthPassword(),
                ]);
            }
            $owner = $actors['owner'];
            $result = app(ClientAcademyProgress::class)->answer(
                $owner, $client->id, self::MODULE, $module, false, 0, $module['assessment']['correct'],
            );
            if ($result !== 'passed') {
                throw new RuntimeException('La evaluación de bienvenida no quedó acreditada.');
            }

            return [$client, $owner];
        }, 3);

        // Academia concede los puntos y el reconocimiento una vez confirmada la transacción.
        try {
            $recognition = app(PortalExperience::class)->recognition($owner);
            $earned = array_column(array_filter($recognition['achievements'] ?? [], fn (array $badge): bool => $badge['earned']), 'key');
            $snapshot = $this->snapshot($client);
            if (! ($recognition['enabled'] ?? false) || ! isset($recognition['level'])
                || ($recognition['points'] ?? 0) < 1 || array_values($earned) !== [self::EARNED]
                || $snapshot['profiles'] !== 1 || $snapshot['academyAttempts'] !== 1
                || $snapshot['awards'] !== 2 || $snapshot['achievements'] !== 1
                || $snapshot['events'] !== 0 || $snapshot['cases'] !== 0 || $snapshot['messages'] !== 0
                || $snapshot['notices'] !== 0 || $snapshot['deliveries'] !== 0 || $snapshot['jobs'] !== 0) {
                throw new RuntimeException('No quedó acreditado el único reconocimiento sintético esperado.');
            }

            return [
                'clientId' => (string) $client->id, 'ownerLogin' => $logins['owner'], 'delegateLogin' => $logins['delegate'],
                'points' => $recognition['points'], 'earnedKey' => self::EARNED, 'sha256' => $snapshot['sha256'],
            ];
        } catch (Throwable $exception) {
            $this->close();

            throw $exception;
        }
    }

    public function audit(string $expected): array
    {
        $client = Client::query()->where('code', $this->code)->where('active', true)->sole();
        $snapshot = $this->snapshot($client);
        if (preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1 || ! hash_equals($expected, $snapshot['sha256'])) {
            throw new RuntimeException('Experience modificó el saldo, las acreditaciones, los eventos o los avisos durante la lectura.');
        }

        return [
            'readOnly' => true, 'academyAttempts' => $snapshot['academyAttempts'], 'awards' => $snapshot['awards'],
            'achievements' => $snapshot['achievements'], 'newEvents' => 0, 'newNotes' => 0, 'newNotices' => 0,
            'sha256' => $expected,
        ];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $client = Client::query()->where('code', $this->code)->lockForUpdate()->sole();
            $actors = $this->accounts($client)->lockForUpdate()->get()->modelKeys();
            $revoked = MobileSession::query()->whereIn('user_id', $actors)->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            $this->accounts($client)->update(['active' => false]);
            $client->update(['active' => false]);

            return ['retiredClients' => 1, 'retiredAccounts' => count($actors), 'revokedSessions' => $revoked];
        }, 3);
    }

    private function accounts(Client $client): Builder
    {
        return User::query()->where('client_id', $client->id)->whereIn('email', $this->logins());
    }

    private function snapshot(Client $client): array
    {
        $accounts = $this->accounts($client)->with('role')->get()->keyBy('email');
        foreach (self::GRANTS as $account => $grants) {
            $actor = $accounts->get($this->logins()[$account]);
            if (! $actor?->active || ! $actor->hasRole(Role::CLIENTE) || $actor->portal_permissions !== $grants) {
                throw new RuntimeException('Cambió el ámbito del titular o de la delegada de Experience.');
            }
        }

        $actors = $accounts->modelKeys();
        $recipients = [...$this->logins(), ...array_map(fn (int $id): string => 'user:'.$id, $actors)];
        $subject = fn ($query) => $query->where('client_id', $client->id)->orWhereIn('user_id', $actors);
        $profiles = DB::table('client_experience_profiles')->where($subject)->orderBy('id')->get();
        $profileIds = $profiles->pluck('id');
        $cases = DB::table('portal_cases')->where('client_id', $client->id)->orWhereIn('opened_by', $actors)->orderBy('id')->get();
        $rows = [
            'profiles' => $profiles,
            'academyAttempts' => DB::table('client_academy_attempts')->where($subject)->orderBy('id')->get(),
            'awards' => DB::table('client_experience_awards')->whereIn('profile_id', $profileIds)->orderBy('id')->get(),
            'achievements' => DB::table('client_experience_achievements')->whereIn('profile_id', $profileIds)->orderBy('id')->get(),
            'metrics' => DB::table('client_experience_daily_metrics')->orderBy('day')->orderBy('metric')->get(),
            'events' => DB::table('audit_logs')->where($subject)->whereNotIn('event', [
                'mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked',
            ])->orderBy('id')->get(),
            'cases' => $cases,
            'messages' => DB::table('portal_case_messages')->whereIn('portal_case_id', $cases->pluck('id'))
                ->orWhereIn('author_id', $actors)->orderBy('id')->get(),
            'notices' => DB::table('notifications')->where(fn ($query) => $query
                ->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id', $actors))
                ->orWhere('data', 'like', '%'.$this->code.'%')->orderBy('id')->get(),
            'deliveries' => DB::table('notification_deliveries')
                ->whereIn('recipient_hash', array_map(fn (string $recipient): string => hash('sha256', $recipient), $recipients))
                ->orderBy('id')->get(),
            'jobs' => DB::table('jobs')->where('payload', 'like', '%'.$this->code.'%')->orderBy('id')->get(),
        ];

        return array_map(fn ($items): int => $items->count(), $rows)
            + ['sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
    }

    private function logins(): array
    {
        $prefix = 'experience-'.strtolower($this->cohort);

        return [
            'owner' => $prefix.'-owner@mobile-lab.test',
            'delegate' => $prefix.'-delegate@mobile-lab.test',
        ];
    }
}
