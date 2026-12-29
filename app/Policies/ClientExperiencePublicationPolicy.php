<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

final class ClientExperiencePublicationPolicy
{
    public function manage(User $user): bool
    {
        if (! $user->active || $user->client_id !== null || $user->portal_permissions !== null) {
            return false;
        }

        return $user->hasRole(Role::SUPERADMIN)
            || ($user->hasRole(Role::ADMINISTRACION) && in_array((int) $user->id, config('client_experience_content.editor_ids', []), true));
    }
}
