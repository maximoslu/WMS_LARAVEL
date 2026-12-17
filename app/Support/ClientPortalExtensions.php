<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

final class ClientPortalExtensions
{
    public static function forUser(User $user): array
    {
        return array_values(array_filter(config('wms.portal_extensions', []), fn (array $module): bool => ($module['enabled'] ?? false) === true
            && isset($module['label'], $module['route'], $module['ability'])
            && Route::has($module['route'])
            && Gate::forUser($user)->allows($module['ability'])));
    }
}
