<?php

namespace App\Http\Controllers;

use App\Services\ClientPortal\PortalReports;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PortalReportController extends Controller
{
    public function index(Request $request): View
    {
        return view('client.portal.reports', [
            'reportTypes' => PortalReports::TYPES,
            'reports' => $this->scope($request, 'portal_report_runs')->latest('id')->paginate(15),
            'schedule' => $this->scope($request, 'portal_report_schedules')->first(),
        ]);
    }

    public function generate(Request $request, PortalReports $reports): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $report = $reports->generate($request->user(), $data['types']);

        return to_route('client-portal.reports.download', $report);
    }

    public function schedule(Request $request, PortalReports $reports): RedirectResponse
    {
        $cadence = $request->validate(['cadence' => ['required', Rule::in(['off', 'daily', 'weekly', 'monthly'])]])['cadence'];
        if ($cadence === 'off') {
            $this->scope($request, 'portal_report_schedules')->delete();

            return back()->with('status', 'Programación desactivada.');
        }

        $data = $request->validate($this->rules());
        DB::table('portal_report_schedules')->upsert([[
            'user_id' => $request->user()->id,
            'client_id' => $request->user()->client_id,
            'cadence' => $cadence,
            'report_types' => json_encode($data['types'], JSON_THROW_ON_ERROR),
            'next_due_at' => $reports->nextDate($cadence),
            'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id'], ['client_id', 'cadence', 'report_types', 'next_due_at', 'updated_at']);

        return back()->with('status', 'Programación guardada.');
    }

    public function download(Request $request, string $report): StreamedResponse
    {
        $record = $this->scope($request, 'portal_report_runs')->where('public_id', $report)->first();
        $disk = Storage::disk('local');
        abort_unless($record && $disk->exists($record->path), 404);

        return $disk->download($record->path, 'informe-maximo.xlsx', ['X-Content-Type-Options' => 'nosniff']);
    }

    public function preferences(Request $request): RedirectResponse
    {
        $data = $request->validate(['portal_notices_enabled' => ['required', 'boolean']]);
        $request->user()->forceFill($data)->save();

        return back()->with('status', 'Preferencias guardadas.');
    }

    private function scope(Request $request, string $table): Builder
    {
        return DB::table($table)->where('user_id', $request->user()->id)->where('client_id', $request->user()->client_id);
    }

    private function rules(): array
    {
        return ['types' => ['required', 'array', 'min:1', 'max:3'], 'types.*' => ['required', 'distinct', Rule::in(array_keys(PortalReports::TYPES))]];
    }
}
