<?php

namespace App\Http\Controllers;

use App\Services\ClientExperience\ExperienceProgress;
use App\Services\ClientExperience\ExperienceStatistics;
use App\Services\ClientExperience\PortalExperience;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

final class ClientExperienceController extends Controller
{
    public function show(Request $request, PortalExperience $portal): View
    {
        return view('client.experience.show', ['experience' => $portal->forUser($request->user(), includeHistory: true)]);
    }

    public function survey(Request $request, ExperienceStatistics $statistics): RedirectResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5']]);

        return redirect()->route('client-portal.experience.show')
            ->with('status', $statistics->survey($request->user(), (int) $data['rating']));
    }

    public function preferences(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gamification_enabled' => ['sometimes', 'required', 'boolean'],
            'show_progress' => ['sometimes', 'required', 'boolean'],
            'animations' => ['sometimes', 'required', 'boolean'],
            'show_reflection' => ['sometimes', 'required', 'boolean'],
        ]);
        $user = $request->user();
        $destination = $request->routeIs('client-portal.experience.hide-reflection') ? 'dashboard' : 'client-portal.experience.show';

        if ($destination === 'dashboard') {
            $data = ['show_reflection' => false];
        }

        try {
            app(ExperienceProgress::class)->updatePreferences($user, (int) $user->client_id, array_map(fn ($value): bool => (bool) $value, $data));
        } catch (Throwable $exception) {
            rescue(static fn () => report($exception), report: false);

            return redirect()->route($destination)->with('warning', 'Las preferencias de MAXIMO Experience no se guardaron. Inténtalo de nuevo.');
        }

        return redirect()->route($destination)->with('status', 'Preferencias de MAXIMO Experience guardadas.');
    }
}
