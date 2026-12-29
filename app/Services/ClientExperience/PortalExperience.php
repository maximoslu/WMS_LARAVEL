<?php

namespace App\Services\ClientExperience;

use App\Models\Role;
use App\Models\User;
use Throwable;

final class PortalExperience
{
    public function availableFor(?User $user): bool
    {
        if (! $user?->active || ! $user->hasRole(Role::CLIENTE) || $user->portal_permissions !== null) {
            return false;
        }

        return $user->relationLoaded('client')
            ? (bool) $user->getRelation('client')?->active
            : $user->client()->where('active', true)->exists();
    }

    public function forUser(User $user, bool $includeHistory = false): array
    {
        if (! $this->availableFor($user)) {
            return [];
        }

        $clientId = (int) $user->client_id;
        $preferences = $this->optional(fn () => app(ExperienceProgress::class)->preferences($user, $clientId));

        return [
            'preferences' => $preferences,
            'progress' => ($preferences !== [] && ($preferences['show_progress'] || $includeHistory))
                ? $this->optional(fn () => app(ExperienceProgress::class)->summary($user, $clientId, includeHistory: $includeHistory))
                : [],
            'academy' => $this->optional(fn () => app(ClientAcademyProgress::class)->summary($user, $clientId)),
            'content' => $this->corporate(),
        ];
    }

    public function corporate(): array
    {
        $attributes = request()->attributes;
        if (! $attributes->has(self::class)) {
            $attributes->set(self::class, $this->optional(fn () => CorporateContent::today()));
        }

        return $attributes->get(self::class);
    }

    private function optional(callable $read): array
    {
        try {
            return $read();
        } catch (Throwable $exception) {
            rescue(static fn () => report($exception), report: false);

            return [];
        }
    }
}
