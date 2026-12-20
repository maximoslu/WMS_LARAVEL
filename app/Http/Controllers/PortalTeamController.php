<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Http\Middleware\RestrictPortalDelegates;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class PortalTeamController extends Controller
{
    public function index(Request $request, ?Client $client = null): View
    {
        $client = $this->company($request, $client);

        return view('client.portal.team', [
            'company' => $client,
            'staff' => $request->routeIs('portal-admin.*'),
            'members' => $client->users()->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
                ->orderBy('name')->paginate(25),
            'actions' => $this->configurableActions(),
        ]);
    }

    public function store(Request $request, ?Client $client = null): RedirectResponse
    {
        $client = $this->company($request, $client);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')],
            'current_password' => ['required', 'current_password'],
            ...$this->permissionRules(),
        ]);

        $token = DB::transaction(function () use ($client, $data): string {
            $member = User::query()->create([
                'client_id' => $client->id, 'name' => $data['name'], 'email' => strtolower($data['email']),
                'role_id' => Role::query()->where('slug', Role::CLIENTE)->valueOrFail('id'),
                'password' => Str::random(80), 'active' => false,
                'portal_permissions' => $data['actions'],
            ]);

            return $this->invite($member);
        });

        return back()->with('invitation', route('portal-invitation.show', $token))
            ->with('status', 'Invitación privada creada. Caduca en 24 horas.');
    }

    public function update(Request $request, int $memberId, ?Client $client = null): RedirectResponse
    {
        $client = $this->company($request, $client);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'operation' => ['required', Rule::in(['permissions', 'revoke', 'invite', 'manager'])],
            ...($request->input('operation') === 'permissions' ? $this->permissionRules() : []),
            'manager' => ['nullable', 'boolean'],
        ]);
        $token = DB::transaction(function () use ($request, $client, $memberId, $data): ?string {
            $member = $client->users()->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
                ->lockForUpdate()->findOrFail($memberId);
            if ($data['operation'] === 'manager') {
                abort_unless($request->routeIs('portal-admin.*') && $member->portal_permissions === null, 403);
                $member->forceFill(['portal_team_manager' => (bool) ($data['manager'] ?? false)])->save();

                return null;
            }

            abort_unless($member->portal_permissions !== null, 404);
            if ($data['operation'] === 'permissions') {
                $permissions = $data['actions'];
                if (EnsureClientPortalSelfService::pilotMode() && in_array('returns', $member->portal_permissions, true)) {
                    $permissions[] = 'returns';
                }
                $member->forceFill(['portal_permissions' => $permissions])->save();

                return null;
            }
            $member->forceFill(['active' => false, 'remember_token' => Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $member->id)->delete();
            DB::table('portal_team_invitations')->where('user_id', $member->id)->delete();

            return $data['operation'] === 'invite' ? $this->invite($member) : null;
        });

        $response = back()->with('status', 'Equipo actualizado.');

        return $token ? $response->with('invitation', route('portal-invitation.show', $token)) : $response;
    }

    public function invitation(string $token): Response
    {
        $this->lookup($token)->firstOrFail();

        return response()->view('auth.portal-invitation', compact('token'), headers: [
            'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'confirmed', 'string', 'min:12', 'max:72']]);
        DB::transaction(function () use ($token, $data): void {
            $candidate = $this->lookup($token)->firstOrFail();
            $member = User::query()->lockForUpdate()->findOrFail($candidate->user_id);
            $invitation = $this->lookup($token)->lockForUpdate()->firstOrFail();
            abort_unless($invitation->user_id === $member->id && $member->portal_permissions !== null
                && $member->hasRole(Role::CLIENTE) && $member->client?->active && ! $member->active, 404);
            if (EnsureClientPortalSelfService::pilotMode()) {
                $client = Client::query()->lockForUpdate()->find($member->client_id);
                abort_unless(EnsureClientPortalSelfService::allowsClient($client), 404);
            }

            $member->forceFill(['password' => $data['password'], 'active' => true])->save();
            DB::table('portal_team_invitations')->where('id', $invitation->id)->delete();
        });

        return to_route('login')->with('status', 'Acceso de equipo activado. Ya puedes iniciar sesión.');
    }

    private function company(Request $request, ?Client $client): Client
    {
        $actor = $request->user();
        if ($request->routeIs('portal-admin.*')) {
            abort_unless($actor->active && $actor->canAccessRole(Role::ADMINISTRACION)
                && EnsureClientPortalSelfService::allowsClient($client)
                && ($actor->client_id === null || $actor->client_id === $client->id), 404);

            return $client;
        }
        abort_unless($actor->portal_team_manager && $actor->portal_permissions === null, 403);

        return $actor->client;
    }

    private function invite(User $member): string
    {
        $token = Str::random(64);
        DB::table('portal_team_invitations')->insert([
            'user_id' => $member->id, 'token_hash' => hash('sha256', $token),
            'expires_at' => CarbonImmutable::now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $token;
    }

    private function lookup(string $token)
    {
        return DB::table('portal_team_invitations')
            ->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())
            ->when(EnsureClientPortalSelfService::pilotMode(), fn ($query) => $query->whereIn('user_id',
                User::query()->select('id')->whereHas('client', fn ($client) => $client->where('active', true)
                    ->where('portal_self_service_pilot_enabled', true))));
    }

    private function permissionRules(): array
    {
        $actions = $this->configurableActions();

        return [
            'actions' => ['required', 'array', 'min:1', 'max:'.count($actions)],
            'actions.*' => ['required', 'distinct', Rule::in(array_keys($actions))],
        ];
    }

    private function configurableActions(): array
    {
        $actions = RestrictPortalDelegates::actions();
        if (EnsureClientPortalSelfService::pilotMode()) {
            unset($actions['returns']);
        }

        return $actions;
    }
}
