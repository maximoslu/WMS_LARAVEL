<?php

namespace App\Services\ClientExperience;

use App\Models\Role;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ExperienceProgress
{
    private const PROFILES = 'client_experience_profiles';

    private const AWARDS = 'client_experience_awards';

    private const ACHIEVEMENTS = 'client_experience_achievements';

    private const HISTORY_LIMIT = 20;

    public function __construct(private readonly ExperienceProgressConfiguration $configuration) {}

    public function award(User $user, int $customerId, string $action, string $source): void
    {
        $limits = ExperienceProgressCatalog::limits($action, $source);
        if ($limits === null) {
            return;
        }

        $attempt = function () use ($user, $customerId, $action, $source, $limits): void {
            try {
                $this->grant($user, $customerId, $action, $source, $limits);
            } catch (Throwable $exception) {
                $this->unavailable($exception);
            }
        };

        try {
            if (DB::transactionLevel() > 0) {
                DB::afterCommit($attempt);
            } else {
                $attempt();
            }
        } catch (Throwable $exception) {
            $this->unavailable($exception);
        }
    }

    public function preferences(User $user, int $customerId): array
    {
        try {
            abort_unless($this->isSubject($user, $customerId), 404);

            return $this->readPreferences($this->profile($user, $customerId)->first());
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->unavailable($exception);

            return [];
        }
    }

    public function updatePreferences(User $user, int $customerId, array $changes): array
    {
        try {
            return DB::transaction(function () use ($user, $customerId, $changes): array {
                abort_unless($this->isSubject($user, $customerId, lock: true), 404);
                $rules = array_fill_keys(array_keys(ExperienceProgressCatalog::PREFERENCES), ['sometimes', 'required', 'boolean']);
                if (array_diff_key($changes, $rules) !== []) {
                    throw ValidationException::withMessages(['preferences' => 'Hay preferencias desconocidas.']);
                }
                $validated = array_map(fn ($value): bool => (bool) $value, Validator::make($changes, $rules)->validate());
                if ($validated === []) {
                    return $this->readPreferences($this->profile($user, $customerId)->first());
                }

                $profile = $this->lockedProfile($user, $customerId);
                DB::table(self::PROFILES)->where('id', $profile->id)->update([...$validated, 'updated_at' => now()]);

                return array_replace($this->readPreferences($profile), $validated);
            }, 3);
        } catch (HttpExceptionInterface|ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->unavailable($exception);

            throw ValidationException::withMessages(['preferences' => 'No se pudieron guardar tus preferencias. Inténtalo más tarde.']);
        }
    }

    public function summary(User $user, int $customerId, bool $includeHistory = true): array
    {
        $empty = ['enabled' => false, 'points' => 0, 'level' => null, 'next' => null, 'achievements' => [], 'history' => []];
        try {
            return DB::transaction(function () use ($user, $customerId, $empty, $includeHistory): array {
                abort_unless($this->isSubject($user, $customerId), 404);
                $profile = $this->profile($user, $customerId)->first();
                $rules = $this->configuration->current();
                if (! $rules['enabled'] || ! $this->readPreferences($profile)['gamification_enabled']) {
                    return $empty;
                }

                $points = (int) ($profile?->points ?? 0);
                $levels = collect($rules['levels']);
                $badges = $profile === null ? collect() : DB::table(self::ACHIEVEMENTS)->where('profile_id', $profile->id)
                    ->orderByDesc('id')->get()->keyBy('achievement_key');

                return [
                    'enabled' => true,
                    'points' => $points,
                    'level' => $levels->last(fn (array $level): bool => $level['minimum'] <= $points),
                    'next' => $levels->first(fn (array $level): bool => $level['minimum'] > $points),
                    'achievements' => $this->achievements($rules['achievements'], $badges),
                    'history' => $profile !== null && $includeHistory ? $this->history($profile->id, $badges) : [],
                ];
            });
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->unavailable($exception);

            return $empty;
        }
    }

    private function grant(User $user, int $customerId, string $action, string $source, array $limits): void
    {
        DB::transaction(function () use ($user, $customerId, $action, $source, $limits): void {
            if (! $this->isSubject($user, $customerId, lock: true)) {
                return;
            }
            $rules = $this->configuration->current();
            $points = $rules['scores'][$action];
            if (! $rules['enabled'] || $points === 0) {
                return;
            }
            $profile = $this->lockedProfile($user, $customerId);
            if (! $profile->gamification_enabled) {
                return;
            }

            $at = now('UTC');
            $date = $at->copy()->setTimezone('Europe/Madrid')->toDateString();
            $sourceKey = hash('sha256', $source);
            $awards = DB::table(self::AWARDS)->where('profile_id', $profile->id)->get(['action', 'source_key', 'earned_on']);
            $sameAction = $awards->where('action', $action);
            if ($sameAction->contains('source_key', $sourceKey) || $sameAction->count() >= $limits['total']
                || $sameAction->where('earned_on', $date)->count() >= $limits['daily']) {
                return;
            }

            $entry = ['action' => $action, 'source_key' => $sourceKey, 'earned_on' => $date];
            DB::table(self::AWARDS)->insert(['profile_id' => $profile->id, ...$entry, 'points' => $points, 'earned_at' => $at]);
            $total = (int) $profile->points + $points;
            $total = $this->grantBadges($profile->id, $rules['achievements'], $awards->push((object) $entry)->groupBy('action'), $total, $at);
            DB::table(self::PROFILES)->where('id', $profile->id)->update(['points' => $total, 'updated_at' => $at]);
        }, 3);
    }

    private function grantBadges(int $profile, array $catalogue, Collection $awards, int $points, CarbonInterface $at): int
    {
        $owned = DB::table(self::ACHIEVEMENTS)->where('profile_id', $profile)->pluck('achievement_key')->flip();
        $available = collect($catalogue)->filter(fn (array $badge): bool => ExperienceProgressCatalog::available($badge)
            && ! $owned->has($badge['key']));
        $new = [];
        do {
            $qualified = $available->filter(fn (array $badge): bool => $this->qualifies($badge, $awards, $points));
            foreach ($qualified as $badge) {
                $new[] = [
                    'profile_id' => $profile,
                    'achievement_key' => $badge['key'],
                    'snapshot' => json_encode($this->badge($badge, $at->toIso8601String()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'earned_at' => $at,
                ];
                $points += $badge['points'];
            }
            $available = $available->diffKeys($qualified);
        } while ($qualified->isNotEmpty() && $available->isNotEmpty());

        if ($new !== []) {
            DB::table(self::ACHIEVEMENTS)->insert($new);
        }

        return $points;
    }

    private function qualifies(array $badge, Collection $awards, int $points): bool
    {
        if ($badge['action'] === null) {
            return $points >= $badge['threshold'];
        }

        $matches = $awards->get($badge['action'], collect());
        if ($badge['source'] !== null) {
            $matches = $matches->where('source_key', hash('sha256', $badge['source']));
        }

        return $matches->count() >= $badge['threshold'];
    }

    private function achievements(array $catalogue, Collection $owned): array
    {
        $badges = $owned->map(fn (stdClass $row): array => json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR));
        $visible = [];
        foreach ($catalogue as $badge) {
            $available = ExperienceProgressCatalog::available($badge);
            if ($badges->has($badge['key']) || $available) {
                $visible[$badge['key']] = [
                    ...($badges->get($badge['key']) ?? $this->badge($badge, null)),
                    'available' => $available,
                ];
            }
        }

        return array_values($visible + $badges->map(fn (array $badge): array => $badge + ['available' => false])->all());
    }

    private function badge(array $badge, ?string $date): array
    {
        return [
            'key' => $badge['key'],
            'label' => $badge['label'],
            'description' => $badge['description'],
            'icon' => $badge['icon'],
            'criterion' => $badge['criterion'],
            'earned' => $date !== null,
            'earned_at' => $date,
            'points' => $badge['points'],
        ];
    }

    private function history(int $profile, Collection $badges): array
    {
        $awards = DB::table(self::AWARDS)->where('profile_id', $profile)->orderByDesc('id')->limit(self::HISTORY_LIMIT)
            ->get(['action', 'points', 'earned_at'])->map(fn (stdClass $row): array => [
                'kind' => 'award',
                'action' => $row->action,
                'label' => ExperienceProgressCatalog::ACTION_LABELS[$row->action],
                'points' => (int) $row->points,
                'earned_at' => Carbon::parse($row->earned_at, 'UTC')->toIso8601String(),
            ]);
        $achievements = $badges->take(self::HISTORY_LIMIT)->map(fn (stdClass $row): array => json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR))
            ->values()->map(fn (array $badge): array => [
                'kind' => 'achievement',
                'action' => $badge['key'],
                'label' => $badge['label'],
                'points' => $badge['points'],
                'earned_at' => $badge['earned_at'],
            ]);

        return $achievements->concat($awards)->sortByDesc(fn (array $event): int => Carbon::parse($event['earned_at'])->timestamp)->take(self::HISTORY_LIMIT)->values()->all();
    }

    private function isSubject(User $user, int $customerId, bool $lock = false): bool
    {
        if ($customerId < 1 || $user->id === null || (int) $user->client_id !== $customerId) {
            return false;
        }
        $query = User::query()->whereKey($user->id)->where('active', true)->where('client_id', $customerId)
            ->whereNull('portal_permissions')
            ->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
            ->whereHas('client', fn ($query) => $query->where('active', true));

        return $lock ? $query->lockForUpdate()->first(['id']) !== null : $query->exists();
    }

    private function profile(User $user, int $customerId): Builder
    {
        return DB::table(self::PROFILES)->where('user_id', $user->id)->where('client_id', $customerId);
    }

    private function lockedProfile(User $user, int $customerId): stdClass
    {
        DB::table(self::PROFILES)->insertOrIgnore([
            'user_id' => $user->id,
            'client_id' => $customerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->profile($user, $customerId)->lockForUpdate()->firstOrFail();
    }

    private function readPreferences(?stdClass $profile): array
    {
        $preferences = ExperienceProgressCatalog::PREFERENCES;
        foreach ($preferences as $key => $default) {
            $preferences[$key] = (bool) ($profile?->$key ?? $default);
        }

        return $preferences;
    }

    private function unavailable(Throwable $exception): void
    {
        try {
            Log::warning('Progreso de MAXIMO Experience temporalmente no disponible.', ['exception_type' => $exception::class]);
        } catch (Throwable) {
            // Progress is optional even when the logging backend is unavailable.
        }
    }
}
