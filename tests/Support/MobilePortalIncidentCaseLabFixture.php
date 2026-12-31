<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\PortalCase;
use App\Models\PortalCaseMessage;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobilePortalIncidentCaseLabFixture
{
    private const GRANTS = ['owner' => null, 'delegate' => ['cases'], 'control' => ['reports']];

    private readonly string $code;

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->code = 'MOB-'.$cohort.'-CASE';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $logins = $this->logins();
            if (Client::query()->where('code', $this->code)->exists() || User::query()->whereIn('email', $logins)->exists()) {
                throw new RuntimeException('Conserva el resultado existente y usa una cohorte nueva de casos.');
            }
            if ($this->accreditedClients()->exists()) {
                throw new RuntimeException('El piloto de autoservicio ya tiene un cliente activo acreditado.');
            }

            $prototype = User::query()->where('email', 'aurora@mobile-lab.test')->where('active', true)
                ->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA')->where('active', true))
                ->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))->sole();
            $client = Client::query()->create(['code' => $this->code, 'name' => 'Cliente sintético de casos '.$this->cohort, 'active' => true]);
            $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
            foreach (self::GRANTS as $account => $grants) {
                User::query()->create([
                    'name' => 'Cuenta sintética '.$account.' '.$this->cohort, 'email' => $logins[$account],
                    'client_id' => $client->id, 'role_id' => $prototype->role_id, 'active' => true,
                    'portal_permissions' => $grants, 'password' => $prototype->getAuthPassword(),
                ]);
            }

            return [
                'clientId' => (string) $client->id, 'ownerLogin' => $logins['owner'],
                'delegateLogin' => $logins['delegate'], 'controlLogin' => $logins['control'],
                'subject' => $this->subject(), 'body' => $this->body(),
            ];
        }, 3);
    }

    public function audit(): array
    {
        $client = $this->client();
        if ($this->accreditedClients()->pluck('id')->all() !== [$client->id]) {
            throw new RuntimeException('La cohorte debe ser el único cliente activo del piloto.');
        }

        $accounts = $this->accounts($client)->get()->keyBy('email');
        $logins = $this->logins();
        foreach (self::GRANTS as $name => $grants) {
            $actor = $accounts->get($logins[$name]);
            if (! $actor?->active || ! $actor->hasRole(Role::CLIENTE) || $actor->portal_permissions !== $grants) {
                throw new RuntimeException('La acreditación de las cuentas de ensayo de casos cambió.');
            }
        }
        $actors = $accounts->modelKeys();
        $case = PortalCase::query()->where(fn ($query) => $query
            ->where('client_id', $client->id)->orWhereIn('opened_by', $actors))->sole();
        $message = PortalCaseMessage::query()->where(fn ($query) => $query
            ->where('portal_case_id', $case->id)->orWhereIn('author_id', $actors))->sole();
        $saved = DB::table('mobile_portal_incident_case_receipts')
            ->where(fn (Builder $query) => $query->where('client_id', $client->id)->orWhereIn('actor_id', $actors))->sole();
        $audit = AuditLog::query()->where('event', 'mobile_portal_incident_case_created')
            ->where(fn ($query) => $query->where('client_id', $client->id)->orWhereIn('user_id', $actors))->sole();

        if (! in_array($case->opened_by, [$accounts->get($logins['owner'])->id, $accounts->get($logins['delegate'])->id], true)
            || $case->client_id !== $client->id || $case->category !== PortalCase::CATEGORY_INCIDENT || $case->status !== 'open'
            || $case->subject !== $this->subject() || $case->return_public_id !== null || $case->assigned_to !== null
            || $message->portal_case_id !== $case->id || $message->author_id !== $case->opened_by || $message->from_staff || $message->body !== $this->body()
            || $message->attachment_path !== null || $message->attachment_name !== null
            || $saved->case_public_id !== $case->public_id || (int) $saved->client_id !== $client->id
            || (int) $saved->actor_id !== $case->opened_by || $saved->completed_at === null
            || ! hash_equals($saved->fingerprint, hash('sha256', json_encode([$this->subject(), $this->body()], JSON_THROW_ON_ERROR)))
            || $audit->auditable_id !== $case->id || $audit->auditable_type !== $case->getMorphClass()
            || $audit->user_id !== $case->opened_by || $audit->client_id !== $client->id || $audit->source !== 'mobile_lab'
            || $audit->correlation_id !== $saved->correlation_id || $audit->getRawOriginal('occurred_at') !== $saved->completed_at) {
            throw new RuntimeException('Caso, mensaje, comprobante y auditoría no corresponden a una misma alta sintética.');
        }

        foreach (['stock_pallets', 'inventory_movements', 'stock_reservations', 'goods_receipts', 'goods_dispatches'] as $table) {
            if (DB::table($table)->where('client_id', $client->id)->exists()) {
                throw new RuntimeException('Se detectó un efecto de stock o un documento operativo en la cohorte de casos.');
            }
        }
        $this->assertNoNotices($case, $actors);

        return ['cases' => 1, 'messages' => 1, 'receipts' => 1, 'auditEvents' => 1, 'stockEffects' => 0, 'notices' => 0];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $client = Client::query()->where('code', $this->code)->lockForUpdate()->sole();
            $accounts = $this->accounts($client)->lockForUpdate()->get();
            $sessions = MobileSession::query()->whereIn('user_id', $accounts->modelKeys())->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            $this->accounts($client)->update(['active' => false]);
            $client->forceFill(['portal_self_service_pilot_enabled' => false, 'active' => false])->save();

            return ['retiredClients' => 1, 'retiredAccounts' => $accounts->count(), 'revokedSessions' => $sessions];
        }, 3);
    }

    private function accreditedClients(): EloquentBuilder
    {
        return Client::query()->where('active', true)->where('portal_self_service_pilot_enabled', true);
    }

    private function client(): Client
    {
        return Client::query()->where('code', $this->code)->sole();
    }

    private function accounts(Client $client): EloquentBuilder
    {
        return User::query()->where('client_id', $client->id)->whereIn('email', $this->logins())->with('role');
    }

    /** @param list<int> $actorIds */
    private function assertNoNotices(PortalCase $case, array $actorIds): void
    {
        $hasNotice = DB::table('notifications')->where(fn (Builder $query) => $query
            ->where(fn (Builder $recipient) => $recipient->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id', $actorIds))
            ->orWhere('data', 'like', '%'.$this->code.'%')->orWhere('data', 'like', '%'.$case->public_id.'%'))->exists();
        $hasDelivery = DB::table('notification_deliveries')->whereIn('source_type', ['portal_case', 'portal_cases', $case->getMorphClass()])
            ->whereIn('source_id', [(string) $case->id, $case->public_id])->exists();
        $hasJob = DB::table('jobs')->where(fn (Builder $query) => $query
            ->where('payload', 'like', '%'.$this->code.'%')->orWhere('payload', 'like', '%'.$case->public_id.'%'))->exists();

        if ($hasNotice || $hasDelivery || $hasJob) {
            throw new RuntimeException('Se detectó un aviso, envío o trabajo vinculado al caso sintético.');
        }
    }

    private function logins(): array
    {
        $prefix = 'cases-'.strtolower($this->cohort);

        return [
            'owner' => $prefix.'-owner@mobile-lab.test',
            'delegate' => $prefix.'-delegate@mobile-lab.test',
            'control' => $prefix.'-control@mobile-lab.test',
        ];
    }

    private function subject(): string
    {
        return 'Incidencia sintética '.$this->code;
    }

    private function body(): string
    {
        return 'Revisar el embalaje de prueba '.$this->code.'.';
    }
}
