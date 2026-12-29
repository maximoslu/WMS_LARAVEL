<?php

namespace App\Services\ClientExperience;

use App\Models\ClientAcademyAttempt;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ClientAcademyProgress
{
    public function __construct(private readonly ClientAcademyCatalog $catalog) {}

    public function allows(User $user, int $customerId): bool
    {
        return $customerId > 0 && $user->active && $user->hasRole(Role::CLIENTE)
            && $user->portal_permissions === null && (int) $user->client_id === $customerId && $user->client?->active;
    }

    /** @return array{completed: int, total: int, percent: int, challenges_completed: int, challenges_total: int} */
    public function summary(User $user, int $customerId): array
    {
        $empty = ['completed' => 0, 'total' => 0, 'percent' => 0, 'challenges_completed' => 0, 'challenges_total' => 0];

        try {
            if (! $this->allows($user, $customerId)) {
                return $empty;
            }

            $modules = $this->catalog->published();
            $challenges = array_filter($modules, fn (array $module): bool => isset($module['challenge']));
            $attempts = $this->attempts($user, $customerId);
            $completed = $attempts->only(array_keys($modules))->whereNotNull('assessment_passed_at')->count();
            $total = count($modules);

            return ['completed' => $completed, 'total' => $total, 'percent' => $total > 0 ? (int) round($completed * 100 / $total) : 0,
                'challenges_completed' => $attempts->only(array_keys($challenges))->whereNotNull('challenge_completed_at')->count(),
                'challenges_total' => count($challenges)];
        } catch (Throwable $exception) {
            report($exception);

            return $empty;
        }
    }

    /** @return Collection<string, ClientAcademyAttempt> */
    public function attempts(User $user, int $customerId): Collection
    {
        abort_unless($this->allows($user, $customerId), 403);

        return ClientAcademyAttempt::query()->where('user_id', $user->id)->where('client_id', $customerId)->get()->toBase()->keyBy('module');
    }

    public function answer(User $user, int $customerId, string $slug, array $module, bool $challenge, int $revision, string $answer): string
    {
        abort_if($challenge && ! isset($module['challenge']), 404);
        $check = $challenge ? $module['challenge']['check'] : $module['assessment'];
        if (! array_key_exists($answer, $check['choices'])) {
            throw ValidationException::withMessages(['answer' => 'Selecciona una respuesta de esta actividad.']);
        }

        $result = DB::transaction(function () use ($user, $customerId, $slug, $challenge, $revision, $answer, $check): string {
            $attempt = $this->lockedAttempt($user, $customerId, $slug);
            $correct = $check['correct'] === $answer;
            if ($attempt->revision !== $revision) {
                $earned = $challenge ? $attempt->challenge_completed_at : $attempt->assessment_passed_at;

                if ($revision < $attempt->revision && $correct && $earned !== null) {
                    return 'stale-earned';
                }

                return 'stale';
            }
            abort_if($challenge && ! $attempt->passed_in_attempt, 409);
            if ($challenge ? $attempt->challenge_in_attempt : $attempt->passed_in_attempt) {
                return $correct ? 'passed' : 'stale';
            }

            $attempt->revision++;
            if ($correct && $challenge) {
                $attempt->challenge_in_attempt = true;
                $attempt->challenge_completed_at ??= now();
            } elseif ($correct) {
                $attempt->passed_in_attempt = true;
                $attempt->assessment_passed_at ??= now();
            }
            $attempt->save();

            return $correct ? 'passed' : 'retry';
        }, attempts: 3);

        if (in_array($result, ['passed', 'stale-earned'], true)) {
            if ($challenge) {
                $this->award($user, $customerId, 'challenge_completed', 'academy:challenge:'.$module['challenge']['slug']);
            } else {
                $this->award($user, $customerId, 'module_completed', 'academy:module:'.$slug);
                $this->award($user, $customerId, 'assessment_passed', 'academy:module:'.$slug);
            }
        }

        return $result === 'stale-earned' ? 'stale' : $result;
    }

    public function restart(User $user, int $customerId, string $slug, int $revision): string
    {
        return DB::transaction(function () use ($user, $customerId, $slug, $revision): string {
            $attempt = $this->lockedAttempt($user, $customerId, $slug);
            if (! $attempt->exists || $attempt->revision !== $revision) {
                return 'stale';
            }

            $attempt->update(['revision' => $attempt->revision + 1, 'passed_in_attempt' => false, 'challenge_in_attempt' => false]);

            return 'restarted';
        }, attempts: 3);
    }

    private function lockedAttempt(User $user, int $customerId, string $slug): ClientAcademyAttempt
    {
        $actor = User::query()->lockForUpdate()->findOrFail($user->id);
        abort_unless($this->allows($actor, $customerId), 403);

        return ClientAcademyAttempt::query()->firstOrNew(['user_id' => $actor->id, 'client_id' => $customerId, 'module' => $slug]);
    }

    private function award(User $user, int $customerId, string $action, string $source): void
    {
        try {
            if (class_exists(ExperienceProgress::class) || app()->bound(ExperienceProgress::class)) {
                app(ExperienceProgress::class)->award($user, $customerId, $action, $source);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
