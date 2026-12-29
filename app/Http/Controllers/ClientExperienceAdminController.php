<?php

namespace App\Http\Controllers;

use App\Models\ClientExperiencePublication;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientExperience\ExperienceProgressConfiguration;
use App\Services\ClientExperience\ExperienceStatistics;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

final class ClientExperienceAdminController extends Controller
{
    public static function canManage(?User $user): bool
    {
        return (bool) ($user?->active && $user->client_id === null && $user->hasRole(Role::SUPERADMIN));
    }

    public function index(Request $request, ExperienceStatistics $statistics): View
    {
        $user = $request->user();
        $canManage = self::canManage($user);
        $canManageContent = Route::has('client-experience.content.index')
            && Gate::forUser($user)->allows('manage', ClientExperiencePublication::class);
        abort_unless($canManage || $canManageContent, 403);

        return view('client.experience.admin', [
            'settings' => $canManage ? app(ExperienceProgressConfiguration::class)->read($user) : null,
            'statistics' => $canManage ? $statistics->summary() : null,
            'canManageContent' => $canManageContent,
            'navigationSections' => WmsNavigation::sectionsForUser($user),
        ]);
    }

    public function update(Request $request, ExperienceProgressConfiguration $configuration): RedirectResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $shape = $request->validate([
            'enabled' => ['sometimes', 'required', 'boolean'],
            'scores' => ['sometimes', 'required', 'array'],
            'levels' => ['sometimes', 'required', 'array', 'size:6'],
            'achievements' => ['sometimes', 'required', 'array', 'max:40'],
            'new_achievement' => ['sometimes', 'nullable', 'array'],
        ]);
        if (isset($shape['enabled'])) {
            $shape['enabled'] = $request->boolean('enabled');
        }
        $addition = $shape['new_achievement'] ?? [];
        if (filled($addition['key'] ?? null)) {
            $shape['achievements'][] = $addition;
        }
        unset($shape['new_achievement']);
        $configuration->update($request->user(), $shape);

        return redirect()->route('client-experience.admin.index')->with('status', 'Configuración de MAXIMO Experience guardada.');
    }
}
