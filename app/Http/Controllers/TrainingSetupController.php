<?php

namespace App\Http\Controllers;

use App\Models\TrainingImportPreview;
use App\Services\Training\TrainingAccess;
use App\Services\Training\TrainingCurriculum;
use App\Services\Training\TrainingSetup;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class TrainingSetupController extends Controller
{
    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingCurriculum $curriculum,
        private readonly TrainingSetup $setup,
    ) {}

    public function edit(Request $request): View
    {
        $actor = $request->user();
        $data = $request->validate(['workspace' => ['nullable', 'integer', 'min:1'], 'preview' => ['nullable', 'uuid']]);
        $options = $this->access->configurationScopes($actor);
        $workspace = isset($data['workspace']) ? $this->access->workspace($actor, (int) $data['workspace'], supervisor: true) : null;
        $preview = null;
        if (isset($data['preview'])) {
            abort_unless($workspace, 404);
            $preview = TrainingImportPreview::query()->where('workspace_id', $workspace->id)->where('user_id', $actor->id)
                ->where('public_id', $data['preview'])->firstOrFail();
        }

        return view('training.setup', [
            'options' => $options, 'workspace' => $workspace, 'preview' => $preview,
            'modules' => $this->curriculum->availableModules(),
            'modes' => $workspace ? $this->curriculum->modes($workspace) : [],
            'navigationSections' => WmsNavigation::sectionsForUser($actor),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $modules = $this->curriculum->availableModules();
        $data = $request->validate([
            'scope' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,15}:[1-9][0-9]{0,15}\z/'],
            'lab_name' => ['required', 'string', 'max:100'],
            'device_label' => ['required', 'string', TrainingSetup::LAB_TAG],
            'modules' => ['nullable', 'array', 'list', 'max:'.count($modules)],
            'modules.*' => ['required', 'distinct', Rule::in(array_keys($modules))],
            'recognitions_enabled' => ['sometimes', 'boolean'],
        ]);
        [$client, $warehouse] = explode(':', $data['scope'], 2);
        $workspace = $this->setup->save($request->user(), (int) $client, (int) $warehouse, [
            'lab_name' => $data['lab_name'], 'device_label' => $data['device_label'],
            'modules' => $data['modules'] ?? [],
            'recognitions_enabled' => $request->boolean('recognitions_enabled'),
        ]);

        return redirect()->route('training.setup', ['workspace' => $workspace->id])->with('status', 'Espacio de práctica configurado.');
    }

    public function preview(Request $request, int $workspace): RedirectResponse
    {
        $space = $this->access->workspace($request->user(), $workspace, supervisor: true);
        $data = $request->validate([
            'csv' => ['nullable', 'required_without:csv_file', 'string', 'max:64000'],
            'csv_file' => ['nullable', 'file', 'max:64'],
        ]);
        $csv = $request->file('csv_file')?->get() ?? ($data['csv'] ?? '');
        abort_unless(mb_check_encoding($csv, 'UTF-8') && ! str_contains($csv, "\0"), 422, 'El fichero debe ser un CSV de texto UTF-8.');
        $preview = $this->setup->preview($request->user(), $space, $csv);

        return redirect()->route('training.setup', ['workspace' => $space->id, 'preview' => $preview->public_id]);
    }

    public function apply(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate(['preview' => ['required', 'uuid']]);
        $this->setup->apply($request->user(), $workspace, $data['preview']);

        return redirect()->route('training.setup', ['workspace' => $workspace])->with('status', 'Importación aplicada al almacén de práctica.');
    }
}
