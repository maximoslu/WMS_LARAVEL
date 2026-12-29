<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\TrainingWorkspace;
use App\Services\Training\TrainingAccess;
use App\Services\Training\TrainingCurriculum;
use App\Services\Training\TrainingMetrics;
use App\Services\Training\TrainingPractice;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class TrainingController extends Controller
{
    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingCurriculum $curriculum,
        private readonly TrainingPractice $practice,
        private readonly TrainingMetrics $metrics,
    ) {}

    public function index(Request $request): View
    {
        $filter = $request->validate(['workspace' => ['nullable', 'integer', 'min:1']]);
        $actor = $request->user();
        $workspaces = $this->access->visible($actor);
        $workspace = isset($filter['workspace']) ? $workspaces->firstWhere('id', (int) $filter['workspace']) : $workspaces->first();
        abort_if(isset($filter['workspace']) && ! $workspace, 404);
        $showMetrics = $workspace && $actor->canAccessRole(Role::ALMACEN);

        return view('training.index', [
            'workspaces' => $workspaces, 'workspace' => $workspace,
            'lessons' => $workspace ? $this->curriculum->lessons($workspace, $actor) : [],
            'progress' => $workspace ? $this->practice->records($actor, $workspace) : [],
            'guides' => $this->curriculum->guides($actor),
            'metrics' => $showMetrics ? $this->metrics->read($actor, $workspace) : null,
            'moduleLabels' => TrainingCurriculum::MODULES,
            'supervisor' => $actor->canAccessRole(Role::ADMINISTRACION),
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function lesson(Request $request, int $workspace, string $lesson): View
    {
        $actor = $request->user();
        $space = $this->access->workspace($actor, $workspace);
        $definition = $this->curriculum->lessons($space, $actor)[$lesson] ?? null;
        abort_unless($definition, 404);
        $progress = $this->practice->records($actor, $space)[$lesson] ?? null;
        $checks = $definition['checks'] ?? [$definition];

        return view('training.lesson', [
            'workspace' => $space, 'lessonKey' => $lesson, 'lesson' => $definition,
            'progress' => $progress, 'checkCount' => count($checks),
            'check' => $checks[$progress?->step ?? 0] ?? null,
            'scenario' => $space->scenario_items[0] ?? ['sku' => 'LAB-CAJA', 'code' => 'LAB-C01', 'bin' => 'LAB-A01', 'units' => 24],
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function respond(Request $request, int $workspace, string $lesson): RedirectResponse
    {
        $data = $request->validate(['answer' => ['required', 'string', 'max:20'], 'revision' => ['required', 'integer', 'min:0']]);
        $status = $this->practice->respond($request->user(), $workspace, $lesson, (int) $data['revision'], $data['answer']);

        return redirect()->route('training.lesson', [$workspace, $lesson])->with('training_status', $status);
    }

    public function restart(Request $request, int $workspace, string $lesson): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0']]);
        $status = $this->practice->restart($request->user(), $workspace, $lesson, (int) $data['revision']);

        return redirect()->route('training.lesson', [$workspace, $lesson])->with('training_status', $status);
    }

    public function supervise(Request $request, int $workspace): View
    {
        $actor = $request->user();
        $space = $this->access->workspace($actor, $workspace, supervisor: true);
        $records = $space->progress()->where('lesson_version', TrainingCurriculum::VERSION)->get();

        return view('training.supervise', [
            'workspace' => $space, 'metrics' => $this->metrics->read($actor, $space, supervisor: true),
            'learners' => $records->unique('user_id')->count(),
            'completions' => $records->whereNotNull('completed_at')->count(),
            'goals' => $space->goals()->pluck('target', 'activity'),
            'moduleLabels' => TrainingCurriculum::MODULES,
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function goal(Request $request, int $workspace): RedirectResponse
    {
        $actor = $request->user();
        $space = $this->access->workspace($actor, $workspace, supervisor: true);
        $data = $request->validate([
            'activity' => ['required', Rule::in($this->curriculum->effectiveModules($space))],
            'target' => ['required', 'integer', 'min:0', 'max:250'],
        ]);

        DB::transaction(function () use ($space, $actor, $data): void {
            $locked = TrainingWorkspace::query()->lockForUpdate()->findOrFail($space->id);
            $this->access->authorize($actor, $locked, supervisor: true, lock: true);
            abort_unless($locked->recognitions_enabled && in_array($data['activity'], $this->curriculum->effectiveModules($locked), true), 409);
            if ((int) $data['target'] === 0) {
                $locked->goals()->where('activity', $data['activity'])->delete();

                return;
            }

            $locked->goals()->updateOrCreate(['activity' => $data['activity']], ['target' => (int) $data['target']]);
        }, 3);

        return back()->with('status', 'Objetivo actualizado.');
    }
}
