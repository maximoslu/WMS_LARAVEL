<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Services\ClientExperience\ClientAcademyCatalog;
use App\Services\ClientExperience\ClientAcademyProgress;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClientAcademyController extends Controller
{
    public function __construct(private readonly ClientAcademyCatalog $catalog, private readonly ClientAcademyProgress $progress) {}

    public function index(Request $request): View
    {
        $customer = $this->customer($request);
        $user = $request->user();

        return view('client.experience.academy.index', ['modules' => $this->catalog->published(),
            'attempts' => $this->progress->attempts($user, $customer), 'summary' => $this->progress->summary($user, $customer),
            'navigationSections' => WmsNavigation::sectionsForUser($user)]);
    }

    public function show(Request $request, string $module): View
    {
        $customer = $this->customer($request);
        $user = $request->user();
        $lesson = $this->publishedModule($module);
        [$route, $label] = $lesson['link'];
        $link = Route::has($route) && (! ($lesson['link'][2] ?? false) || EnsureClientPortalSelfService::allowsClient($user->client))
            ? ['href' => route($route), 'label' => $label] : null;

        return view('client.experience.academy.show', ['slug' => $module, 'lesson' => $lesson,
            'attempt' => $this->progress->attempts($user, $customer)->get($module), 'link' => $link,
            'captureUrl' => $this->catalog->capturePath($lesson) ? route('client-portal.academy.capture', $module) : null,
            'navigationSections' => WmsNavigation::sectionsForUser($user)]);
    }

    public function capture(Request $request, string $module): BinaryFileResponse
    {
        $this->customer($request);
        $path = $this->catalog->capturePath($this->publishedModule($module));
        abort_unless($path, 404);

        return response()->file($path, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    public function assessment(Request $request, string $module): RedirectResponse
    {
        return $this->answer($request, $module, challenge: false);
    }

    public function challenge(Request $request, string $module): RedirectResponse
    {
        return $this->answer($request, $module, challenge: true);
    }

    public function restart(Request $request, string $module): RedirectResponse
    {
        $customer = $this->customer($request);
        $this->publishedModule($module);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0']]);
        $result = $this->progress->restart($request->user(), $customer, $module, (int) $data['revision']);

        return to_route('client-portal.academy.show', $module)->with('academy_feedback', ['module' => $module, 'result' => $result]);
    }

    private function answer(Request $request, string $module, bool $challenge): RedirectResponse
    {
        $customer = $this->customer($request);
        $lesson = $this->publishedModule($module);
        $data = $request->validate(['assessment_choice' => ['required', 'string', 'max:40'], 'revision' => ['required', 'integer', 'min:0']]);
        $result = $this->progress->answer($request->user(), $customer, $module, $lesson, $challenge, (int) $data['revision'], $data['assessment_choice']);

        return to_route('client-portal.academy.show', $module)->with('academy_feedback', ['module' => $module, 'result' => $result, 'challenge' => $challenge]);
    }

    private function customer(Request $request): int
    {
        $user = $request->user();
        $customer = (int) $user?->client_id;
        abort_unless($user && $this->progress->allows($user, $customer), 403);

        return $customer;
    }

    private function publishedModule(string $slug): array
    {
        $module = $this->catalog->published()[$slug] ?? null;
        abort_unless($module, 404);

        return $module;
    }
}
