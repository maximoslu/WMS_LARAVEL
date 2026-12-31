<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Client;
use App\Models\MobileSession;
use App\Models\OperationalTaskScope;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ClientPortal\PortalCaseOpening;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class MobilePortalIncidentCaseReadFixture
{
    private readonly string $prefix;

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de lectura de Atención inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-CAR';
    }

    public function queueName(): string
    {
        return 'mobile-portal-cases-read-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        $path = 'portal-private/attachments/'.Str::random(40).'.pdf';
        $savedFile = false;
        try {
            return DB::transaction(function () use ($path, &$savedFile): array {
                if ($this->clients() !== [] || Client::query()->where('active', true)->where('portal_self_service_pilot_enabled', true)->exists()) {
                    throw new RuntimeException('La lectura de Atención exige una cohorte nueva y un piloto sin otros clientes activos.');
                }

                $template = User::query()->where('email', 'aurora@mobile-lab.test')->where('active', true)
                    ->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA')->where('active', true))
                    ->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))->sole();
                $staff = User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)
                    ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->sole();
                $client = $this->pilotClient('A');
                $otherClient = $this->pilotClient('B');
                $owner = $this->account($template, $client, 'owner');
                $delegate = $this->account($template, $client, 'delegate', ['cases']);
                $control = $this->account($template, $client, 'control', ['reports']);
                $other = $this->account($template, $otherClient, 'other');
                $warehouse = Warehouse::query()->create([
                    'client_id' => $client->id, 'name' => 'Nave sintética Atención '.$this->cohort, 'code' => $this->prefix, 'active' => true,
                ]);
                OperationalTaskScope::query()->create([
                    'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'user_id' => $staff->id, 'enabled' => true,
                ]);
                $return = app(ReturnWorkflow::class)->create($staff, [
                    'operation_key' => (string) Str::uuid(), 'kind' => 'unannounced', 'client_id' => $client->id,
                    'warehouse_id' => $warehouse->id, 'reason' => 'Devolución sintética vinculada a un caso de control',
                ]);

                $opening = app(PortalCaseOpening::class);
                $body = 'Cliente solicita aclaración del servicio. '.$this->prefix;
                $reply = 'Administración confirma que se revisó el servicio. '.$this->prefix;
                $hidden = $opening->open($owner, 'Devolución vinculada '.$this->prefix, 'question', 'Consulta sobre la devolución.', $return->public_id);
                $outside = $opening->open($other, 'Atención de otra empresa '.$this->prefix, 'incident', 'Caso sintético de otra empresa.');
                $secondary = $opening->open($delegate, 'Consulta secundaria '.$this->prefix, 'question', 'Consulta sintética de seguimiento.');
                $primary = $opening->open($owner, 'Atención de servicio '.$this->prefix, 'service', $body);

                $filename = 'adjunto-privado-'.$this->cohort.'.pdf';
                $savedFile = Storage::disk('local')->put($path, MobileReturnEvidenceFixture::bytes());
                if (! $savedFile) {
                    throw new RuntimeException('No se pudo preparar el adjunto sintético de Atención.');
                }
                $firstMessageAt = now()->subMinutes(2);
                $primary->forceFill(['created_at' => $firstMessageAt])->save();
                $primary->messages()->sole()->forceFill(['created_at' => $firstMessageAt, 'updated_at' => $firstMessageAt])->save();
                $primary->messages()->create([
                    'author_id' => $staff->id, 'from_staff' => true, 'body' => $reply,
                    'attachment_path' => $path, 'attachment_name' => $filename,
                ]);
                $primary->update(['status' => 'in_progress', 'assigned_to' => $staff->id]);

                $baseline = $this->snapshot($this->clients());
                $this->audit($baseline);

                return [
                    'clientId' => (string) $client->id, 'caseId' => $primary->public_id, 'reference' => $primary->subject,
                    'secondCaseId' => $secondary->public_id, 'secondReference' => $secondary->subject,
                    'otherClientId' => (string) $otherClient->id, 'otherCaseId' => $outside->public_id, 'otherReference' => $outside->subject,
                    'returnCaseId' => $hidden->public_id, 'returnReference' => $hidden->subject,
                    'ownerLogin' => $owner->email, 'delegateLogin' => $delegate->email, 'unscopedDelegateLogin' => $control->email, 'otherOwnerLogin' => $other->email,
                    'clientMessage' => $body, 'supervisorMessage' => $reply, 'attachmentName' => $filename,
                    'queue' => $this->queueName(), 'baseline' => $baseline,
                ];
            });
        } catch (Throwable $exception) {
            if ($savedFile) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    private function pilotClient(string $side): Client
    {
        $client = new Client;
        $client->forceFill([
            'code' => $this->prefix.'-'.$side, 'name' => 'Cliente sintético Atención '.$side.' '.$this->cohort,
            'active' => true, 'portal_self_service_pilot_enabled' => true,
        ])->save();

        return $client;
    }

    private function account(User $template, Client $client, string $account, ?array $grants = null): User
    {
        $actor = new User;
        $actor->forceFill([
            'name' => 'Cuenta sintética Atención '.$account, 'email' => 'read-'.strtolower($this->cohort).'-'.$account.'@mobile-lab.test',
            'client_id' => $client->id, 'role_id' => $template->role_id, 'active' => true, 'portal_notices_enabled' => false,
            'portal_permissions' => $grants, 'password' => $template->getAuthPassword(),
        ])->save();

        return $actor;
    }

    public function audit(array $expected): array
    {
        $clients = $this->clients();
        $actual = $this->snapshot($clients);
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'alcance.pilotos' => count($clients) === 2
                && Client::query()->where('active', true)->where('portal_self_service_pilot_enabled', true)->orderBy('id')->pluck('id')->all() === $clients,
            'casos.total' => PortalCase::query()->whereIn('client_id', $clients)->count() === 4,
            'casos.devolucion_vinculada' => DB::table('portal_cases as ticket')->join('return_cases as receipt', 'receipt.public_id', '=', 'ticket.return_public_id')
                ->whereColumn('receipt.client_id', 'ticket.client_id')->whereIn('ticket.client_id', $clients)->count() === 1,
            'adjunto.integridad' => $actual['adjunto.bytes'] === MobileReturnEvidenceFixture::SHA256,
        ];
        $empty = hash('sha256', '[]');
        foreach (['stock_pallets', 'inventory_movements', 'stock_reservations', 'goods_receipts', 'goods_dispatches',
            'notices', 'deliveries', 'jobs', 'case_receipts'] as $key) {
            $checks[$key.'.vacio'] = $actual[$key] === $empty;
        }
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePortalIncidentCaseReadAuditException($failed);
        }

        return ['cases' => 4, 'generalCases' => 3, 'attachedFiles' => 1, 'domainWrites' => 0, 'notices' => 0, 'stockEffects' => 0];
    }

    private function snapshot(array $clients): array
    {
        $cases = DB::table('portal_cases')->whereIn('client_id', $clients)->orderBy('id')->get();
        $messages = DB::table('portal_case_messages')->whereIn('portal_case_id', $cases->pluck('id'))->orderBy('id')->get();
        $users = DB::table('users')->whereIn('client_id', $clients)->orderBy('id')
            ->get(['id', 'client_id', 'role_id', 'active', 'portal_permissions', 'portal_notices_enabled']);
        $returnIds = DB::table('return_cases')->select('id')->whereIn('client_id', $clients);
        $state = [
            'clients' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'accounts' => $users, 'cases' => $cases, 'messages' => $messages,
            'notices' => DB::table('notifications')->where(fn ($query) => $query->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $users->pluck('id')))->orWhere('data', 'like', '%'.$this->prefix.'%')->orderBy('id')->get(),
            'deliveries' => DB::table('notification_deliveries')->whereIn('source_type', ['portal_case', 'portal_cases', (new PortalCase)->getMorphClass()])
                ->whereIn('source_id', $cases->pluck('public_id')->merge($cases->pluck('id')->map(strval(...))))->orderBy('id')->get(),
            'jobs' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
            'case_receipts' => Schema::hasTable('mobile_portal_incident_case_receipts')
                ? DB::table('mobile_portal_incident_case_receipts')->whereIn('client_id', $clients)->orderBy('operation_key')->get() : collect(),
            'return_lines' => DB::table('return_lines')->whereIn('return_case_id', $returnIds)->orderBy('id')->get(),
            'return_events' => DB::table('return_events')->whereIn('return_case_id', $returnIds)->orderBy('id')->get(),
            'audit_logs' => DB::table('audit_logs')->whereIn('client_id', $clients)->whereNot(fn ($query) => $query
                ->where('module', 'mobile')->where('source', 'mobile_lab')->whereNotNull('user_id')->whereIn('user_id', $users->pluck('id'))
                ->whereIn('event', ['mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked']))->orderBy('id')->get(),
        ];
        foreach (['return_cases', 'warehouses', 'operational_task_scopes', 'stock_pallets',
            'inventory_movements', 'stock_reservations', 'goods_receipts', 'goods_dispatches'] as $table) {
            $state[$table] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }
        $attachments = $messages->whereNotNull('attachment_path');
        $path = $attachments->count() === 1 ? $attachments->first()->attachment_path : '';
        $bytes = preg_match('/\Aportal-private\/attachments\/[A-Za-z0-9]{40}\.pdf\z/', $path) === 1
            ? Storage::disk('local')->get($path) : null;

        return array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $state)
            + ['adjunto.bytes' => is_string($bytes) ? hash('sha256', $bytes) : ''];
    }

    private function clients(): array
    {
        return Client::query()->whereIn('code', [$this->prefix.'-A', $this->prefix.'-B'])->orderBy('id')->pluck('id')->all();
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = $this->clients();
            $accounts = User::query()->whereIn('client_id', $clients)->where('email', 'like', 'read-'.strtolower($this->cohort).'-%@mobile-lab.test');
            $sessions = MobileSession::query()->whereIn('user_id', (clone $accounts)->select('id'))->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $scopes = OperationalTaskScope::query()->whereIn('client_id', $clients)->where('enabled', true)->update(['enabled' => false]);
            $retired = $accounts->where('active', true)->update(['active' => false]);
            $archived = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false, 'portal_self_service_pilot_enabled' => false]);

            return ['retiredClients' => $archived, 'retiredAccounts' => $retired, 'retiredScopes' => $scopes, 'revokedSessions' => $sessions];
        }, 3);
    }
}
