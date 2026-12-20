<?php

namespace App\Support;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

final class ClientPortalExtensions
{
    public const DELEGATED_ACTIONS = [
        'billing' => 'Consulta de facturación',
        'integrations' => 'Consulta de integraciones',
    ];

    public static function forUser(User $user): array
    {
        return array_values(array_filter(config('wms.portal_extensions', []), fn (array $module): bool => self::available($module)
            && Gate::forUser($user)->allows($module['ability'])));
    }

    public static function delegatedActions(): array
    {
        return array_filter(self::DELEGATED_ACTIONS, fn (string $key): bool => self::available(config("wms.portal_extensions.$key", [])), ARRAY_FILTER_USE_KEY);
    }

    public static function allows(User $user, string $key): bool
    {
        return (! EnsureClientPortalSelfService::pilotMode() || EnsureClientPortalSelfService::allowsClient($user->client))
            && self::available(config("wms.portal_extensions.$key", []))
            && $user->active && $user->hasRole(Role::CLIENTE) && $user->client?->active
            && ($user->portal_permissions === null || in_array($key, $user->portal_permissions, true));
    }

    private static function available(array $module): bool
    {
        $enabled = isset($module['enabled_config']) ? config($module['enabled_config']) : ($module['enabled'] ?? false);

        return $enabled === true
            && (! isset($module['requires_config']) || config($module['requires_config']) === true)
            && isset($module['label'], $module['route'], $module['ability'])
            && Route::has($module['route']);
    }
}
