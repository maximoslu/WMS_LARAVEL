<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\PortalCase;
use App\Models\Role;
use App\Notifications\PortalUpdate;
use App\Services\Returns\ClientReturns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class PortalCaseController extends Controller
{
    public function index(Request $request, ClientReturns $returns): View
    {
        $staff = $this->staff($request);
        $data = $request->validate(['return_public_id' => ['nullable', 'uuid']]);
        $returnId = $data['return_public_id'] ?? null;
        $returnCase = ! $staff && $returnId ? $this->returnDetail($request, $returns, $returnId) : null;

        return view('client.portal.cases-index', [
            'staff' => $staff,
            'returnCase' => $returnCase,
            'cases' => $this->scope($request)->with(['client', 'assignee'])
                ->when($returnCase, fn (Builder $query) => $query->where('return_public_id', $returnCase['public_id']))
                ->latest('updated_at')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function store(Request $request, ClientReturns $returns): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(PortalCase::CATEGORIES))],
            'return_public_id' => ['nullable', 'uuid'],
            ...$this->messageRules(),
        ]);
        $returnId = $data['return_public_id'] ?? null;
        $returnCase = $returnId ? $this->returnDetail($request, $returns, $returnId) : null;

        $case = $this->withAttachment($request, function (array $attachment) use ($request, $data, $returnCase): PortalCase {
            $actor = $request->user();
            $case = PortalCase::query()->create([
                'public_id' => (string) Str::uuid(), 'client_id' => $actor->client_id, 'opened_by' => $actor->id,
                'status' => 'open', 'subject' => $data['subject'], 'category' => $data['category'],
                'return_public_id' => $returnCase['public_id'] ?? null,
            ]);
            $case->messages()->create($attachment + ['author_id' => $actor->id, 'from_staff' => false, 'body' => $data['body']]);

            return $case;
        });

        return to_route('client-portal.cases.show', $case->public_id);
    }

    public function show(Request $request, string $case): View
    {
        $ticket = $this->scope($request)->with(['client', 'assignee'])->where('public_id', $case)->firstOrFail();

        return view('client.portal.cases-show', [
            'case' => $ticket, 'staff' => $this->staff($request),
            'messages' => $ticket->messages()->with('author')->orderBy('id')->paginate(30),
        ]);
    }

    public function reply(Request $request, string $case): RedirectResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            ...$this->messageRules(),
            ...($staff ? ['status' => ['nullable', Rule::in(array_keys(PortalCase::STATES))], 'assign' => ['nullable', 'boolean']] : []),
        ]);
        $ticket = $this->withAttachment($request, function (array $attachment) use ($request, $case, $staff, $data): PortalCase {
            $actor = $request->user();
            $ticket = $this->scope($request)->where('public_id', $case)->lockForUpdate()->firstOrFail();
            abort_if(! $staff && $ticket->status === 'resolved', 409, 'El caso ya está resuelto.');
            $ticket->messages()->create($attachment + ['author_id' => $actor->id, 'from_staff' => $staff, 'body' => $data['body']]);
            if ($staff) {
                $ticket->update([
                    'status' => $data['status'] ?? $ticket->status,
                    'assigned_to' => ! empty($data['assign']) ? $actor->id : $ticket->assigned_to,
                ]);
                $recipient = $ticket->client->users()->whereKey($ticket->opened_by)->where('active', true)
                    ->where('portal_notices_enabled', true)->first();
                if ($recipient?->hasRole(Role::CLIENTE) && ($recipient->portal_permissions === null
                    || ($ticket->return_public_id === null && in_array('cases', $recipient->portal_permissions, true)))) {
                    $recipient->notify(new PortalUpdate('Respuesta de Administración', $ticket->subject,
                        route('client-portal.cases.show', $ticket->public_id, false)));
                }
            }
            $ticket->touch();

            return $ticket;
        });

        return to_route($staff ? 'portal-admin.cases.show' : 'client-portal.cases.show', $ticket->public_id);
    }

    public function download(Request $request, string $case, int $message): StreamedResponse
    {
        $ticket = $this->scope($request)->where('public_id', $case)->firstOrFail();
        $record = $ticket->messages()->findOrFail($message);
        $disk = Storage::disk('local');
        abort_unless($record->attachment_path && $disk->exists($record->attachment_path), 404);

        return $disk->download($record->attachment_path, $record->attachment_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    private function scope(Request $request): Builder
    {
        $actor = $request->user();
        abort_unless($actor->active, 403);

        return PortalCase::query()
            ->when(EnsureClientPortalSelfService::pilotMode(), fn (Builder $query) => $query
                ->whereHas('client', fn (Builder $client) => $client->where('active', true)
                    ->where('portal_self_service_pilot_enabled', true)))
            ->when(! $this->staff($request) || $actor->client_id !== null, fn (Builder $query) => $query->where('client_id', $actor->client_id))
            ->when(EnsureClientPortalSelfService::pilotMode() || $actor->portal_permissions !== null,
                fn (Builder $query) => $query->whereNull('return_public_id'));
    }

    private function returnDetail(Request $request, ClientReturns $returns, string $publicId): array
    {
        abort_if(EnsureClientPortalSelfService::pilotMode(), 404);
        abort_unless($request->user()->portal_permissions === null, 403);

        return $returns->detail($request->user(), $publicId);
    }

    private function staff(Request $request): bool
    {
        return $request->routeIs('portal-admin.*') && $request->user()->canAccessRole(Role::ADMINISTRACION);
    }

    private function messageRules(): array
    {
        return [
            'body' => ['required', 'string', 'max:6000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:5120'],
        ];
    }

    private function withAttachment(Request $request, callable $persist): PortalCase
    {
        $attachment = [];
        if ($file = $request->file('attachment')) {
            $path = Storage::disk('local')->putFile('portal-private/attachments', $file);
            abort_unless($path, 503, 'El adjunto no se pudo guardar.');
            $attachment = [
                'attachment_path' => $path,
                'attachment_name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 175, ''),
            ];
        }

        try {
            return DB::transaction(fn () => $persist($attachment));
        } catch (Throwable $exception) {
            if ($attachment !== []) {
                Storage::disk('local')->delete($attachment['attachment_path']);
            }
            throw $exception;
        }
    }
}
