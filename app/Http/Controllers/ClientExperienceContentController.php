<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClientExperiencePublication;
use App\Services\Audit\AuditLogService;
use App\Services\ClientExperience\CorporateContent;
use App\Support\WmsNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ClientExperienceContentController extends Controller
{
    private const TABS = ['programacion' => 'Programación', 'vista-previa' => 'Vista previa', 'historial' => 'Historial'];

    private const EVENT = 'corporate_content_scheduled';

    private const MODULE = 'client_experience';

    private const FIELDS = ['reflection', 'slogan'];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'tab' => ['nullable', Rule::in(array_keys(self::TABS))],
        ]);
        $date = isset($filters['date']) ? $this->date($filters['date']) : $this->today()->addDay();

        return $this->page($request, $date, $filters['tab'] ?? 'programacion');
    }

    public function preview(Request $request): Response
    {
        $draft = $this->draft($request);

        return $this->page($request, $this->date($draft['publication_date']), 'vista-previa', $draft);
    }

    public function update(Request $request, AuditLogService $audit): RedirectResponse
    {
        $data = $this->draft($request, scheduling: true);
        $date = $data['publication_date'];
        $values = ['reflection' => $data['reflection'] ?? null, 'slogan' => $data['slogan'] ?? null];

        try {
            $changed = DB::transaction(function () use ($audit, $request, $date, $data, $values): bool {
                $publication = ClientExperiencePublication::query()->where('publication_date', $date)->lockForUpdate()->first();
                $expectedVersion = $publication?->version ?? 0;
                if ($date <= $this->today()->toDateString()) {
                    throw ValidationException::withMessages(['publication_date' => 'Elige una fecha futura en horario de Madrid.'])
                        ->redirectTo($this->editorUrl($date));
                }
                if ($expectedVersion !== (int) $data['version']) {
                    $this->stale($date);
                }

                $previous = $publication?->only(self::FIELDS) ?? ['reflection' => null, 'slogan' => null];
                if ($previous === $values) {
                    return false;
                }

                $publication ??= new ClientExperiencePublication(['publication_date' => $date]);
                $publication->fill($values + ['version' => $expectedVersion + 1])->save();
                $audit->record(self::EVENT, self::MODULE, 'Actualización del contenido corporativo programado.',
                    auditable: $publication, user: $request->user(), oldValues: $previous, newValues: $values,
                    metadata: ['publication_date' => $date, 'version' => $publication->version]);

                return true;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $this->stale($date);
        }

        return to_route('client-experience.content.index', ['date' => $date])
            ->with('status', $changed ? 'Programación guardada.' : 'La programación ya coincide con el contenido indicado.');
    }

    private function page(Request $request, CarbonImmutable $date, string $tab, ?array $draft = null): Response
    {
        $today = $this->today();
        $publication = ClientExperiencePublication::query()->where('publication_date', $date->toDateString())->first();
        $fields = $draft === null ? ($publication?->only(self::FIELDS) ?? []) : Arr::only($draft, self::FIELDS);
        $preview = array_filter($fields, static fn (?string $value): bool => $value !== null) + CorporateContent::catalog($date);
        $upcoming = $tab === 'programacion' ? ClientExperiencePublication::query()
            ->where('publication_date', '>=', $today->toDateString())->orderBy('publication_date')->limit(15)->get() : collect();
        $history = $tab === 'historial' ? AuditLog::query()->where('module', self::MODULE)->where('event', self::EVENT)
            ->where('auditable_type', (new ClientExperiencePublication)->getMorphClass())
            ->latest('id')->paginate(15)->withQueryString() : null;

        return response()->view('client-experience.content', [
            'tabs' => self::TABS, 'tab' => $tab, 'date' => $date, 'today' => $today,
            'fields' => $fields, 'version' => $draft['version'] ?? $publication?->version ?? 0, 'isDraft' => $draft !== null,
            'preview' => $preview, 'upcoming' => $upcoming, 'history' => $history,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function draft(Request $request, bool $scheduling = false): array
    {
        $validator = Validator::make($request->all(), [
            'publication_date' => ['required', 'date_format:Y-m-d', ...($scheduling ? ['after:'.$this->today()->toDateString()] : [])],
            'reflection' => ['nullable', 'string', 'max:320'],
            'slogan' => ['nullable', 'string', 'max:140'],
            'version' => ['required', 'integer', 'min:0'],
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($this->editorUrl($request->input('publication_date')));
        }

        return $validator->validated();
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::today(CorporateContent::TIMEZONE);
    }

    private function date(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, CorporateContent::TIMEZONE);
    }

    private function editorUrl(mixed $date): string
    {
        $valid = Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->passes();

        return route('client-experience.content.index', $valid ? ['date' => $date] : []);
    }

    private function stale(string $date): never
    {
        throw ValidationException::withMessages(['version' => 'Otra edición ya cambió este día. Revisa la versión vigente antes de guardar.'])
            ->redirectTo($this->editorUrl($date));
    }
}
