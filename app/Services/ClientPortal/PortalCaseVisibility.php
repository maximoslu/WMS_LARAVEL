<?php

namespace App\Services\ClientPortal;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\PortalCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class PortalCaseVisibility
{
    /** @return Builder<PortalCase> */
    public function scope(User $actor, bool $staff = false): Builder
    {
        abort_unless($actor->active, 403);

        return PortalCase::query()
            ->when(EnsureClientPortalSelfService::pilotMode(), fn (Builder $query) => $query
                ->whereHas('client', fn (Builder $client) => $client->where('active', true)
                    ->where('portal_self_service_pilot_enabled', true)))
            ->when(! $staff || $actor->client_id !== null, fn (Builder $query) => $query->where('client_id', $actor->client_id))
            ->when(EnsureClientPortalSelfService::pilotMode() || $actor->portal_permissions !== null,
                fn (Builder $query) => $query->whereNull('return_public_id'));
    }
}
