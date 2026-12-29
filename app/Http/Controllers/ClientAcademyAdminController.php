<?php

namespace App\Http\Controllers;

use App\Models\ClientAcademyAttempt;
use App\Models\ClientAcademyEdition;
use App\Services\Audit\AuditLogService;
use App\Services\ClientExperience\ClientAcademyCatalog;
use App\Support\WmsNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClientAcademyAdminController extends Controller
{
    public function __construct(private readonly ClientAcademyCatalog $catalog, private readonly AuditLogService $audit) {}

    public function index(Request $request): View
    {
        $this->authorizeEditor($request);
        $counts = ClientAcademyAttempt::query()->select('module')
            ->selectRaw('count(assessment_passed_at) as evaluations, count(challenge_completed_at) as challenges')
            ->groupBy('module')->get()->keyBy('module');

        return view('client.experience.academy.admin.index', ['modules' => $this->catalog->defaults(), 'counts' => $counts,
            'editions' => ClientAcademyEdition::query()->get()->keyBy('module'), 'navigationSections' => WmsNavigation::sectionsForUser($request->user())]);
    }

    public function edit(Request $request, string $module): View
    {
        $this->authorizeEditor($request);
        $defaults = $this->defaultModule($module);

        return $this->editor($request, $module, $defaults, ClientAcademyEdition::query()->find($module));
    }

    public function capture(Request $request, string $module): BinaryFileResponse
    {
        $this->authorizeEditor($request);
        $path = $this->catalog->capturePath($this->defaultModule($module));
        abort_unless($path, 404);

        return response()->file($path, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request, string $module): View|RedirectResponse
    {
        $this->authorizeEditor($request);
        $defaults = $this->defaultModule($module);
        $data = $request->validate([
            'intent' => ['required', 'in:preview,save'],
            'summary' => ['required', 'string', 'max:350'], 'example' => ['nullable', 'string', 'max:1000'],
            'steps' => ['required', 'string', 'max:1800'],
            'challenge_title' => ['nullable', 'string', 'max:100'], 'challenge_example' => ['nullable', 'string', 'max:1000'],
            'published' => ['required', 'boolean'], 'challenge_published' => ['required', 'boolean'],
            'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $steps = array_values(array_filter(array_map('trim', preg_split('/\R/u', $data['steps']) ?: []), fn (string $step): bool => $step !== ''));
        if ($steps === [] || count($steps) > 8) {
            throw ValidationException::withMessages(['steps' => 'Introduce entre uno y ocho pasos, uno por línea.']);
        }

        $content = ['summary' => $data['summary'], 'example' => $data['example'] ?? null, 'steps' => $steps];
        if (isset($defaults['challenge'])) {
            $content += ['challenge_title' => $data['challenge_title'] ?? $defaults['challenge']['title'],
                'challenge_example' => $data['challenge_example'] ?? null];
        }
        $attributes = ['content' => $content, 'published' => $request->boolean('published'),
            'challenge_published' => isset($defaults['challenge']) && $request->boolean('challenge_published'),
            'publish_at' => empty($data['publish_at']) ? null : CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['publish_at'], 'Europe/Madrid')->setTimezone(config('app.timezone')),
            'updated_by' => $request->user()->id];

        if ($data['intent'] === 'preview') {
            return $this->editor($request, $module, $defaults, new ClientAcademyEdition($attributes), preview: true);
        }

        DB::transaction(function () use ($module, $attributes, $request): void {
            $edition = ClientAcademyEdition::query()->lockForUpdate()->find($module) ?? new ClientAcademyEdition(['module' => $module]);
            $fields = ['content', 'published', 'challenge_published', 'publish_at'];
            $before = array_intersect_key($edition->toArray(), array_flip($fields));
            $edition->fill($attributes)->save();
            $this->audit->record(event: 'client_academy_edition_saved', module: 'client_academy', description: 'Publicación de Academia para clientes actualizada.',
                user: $request->user(), oldValues: $before, newValues: array_intersect_key($edition->toArray(), array_flip($fields)), metadata: ['module' => $module]);
        }, attempts: 3);

        return to_route('client-experience.admin.academy.edit', $module)->with('status', 'Configuración de Academia guardada.');
    }

    private function editor(Request $request, string $module, array $defaults, ?ClientAcademyEdition $edition, bool $preview = false): View
    {
        return view('client.experience.academy.admin.edit', ['slug' => $module, 'lesson' => $this->catalog->applyEdition($defaults, $edition),
            'captureUrl' => $this->catalog->capturePath($defaults) ? route('client-experience.admin.academy.capture', $module) : null,
            'edition' => $edition, 'preview' => $preview, 'navigationSections' => WmsNavigation::sectionsForUser($request->user())]);
    }

    private function defaultModule(string $slug): array
    {
        $module = $this->catalog->defaults()[$slug] ?? null;
        abort_unless($module, 404);

        return $module;
    }

    private function authorizeEditor(Request $request): void
    {
        $editor = $request->user();
        abort_unless($editor?->active && $editor->isSuperAdmin() && $editor->client_id === null, 403);
    }
}
