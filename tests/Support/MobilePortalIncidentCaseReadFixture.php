<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\OperationalTaskScope;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\PortalUpdate;
use App\Services\ClientPortal\PortalCaseOpening;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class MobilePortalIncidentCaseReadFixture
{
    private const REPLY_RECEIPTS = 'mobile_portal_case_reply_receipts';

    private const ADMIN_REPLY_RECEIPTS = 'mobile_admin_portal_case_reply_receipts';

    private const OPENING_RECEIPTS = 'mobile_portal_case_opening_receipts';

    private readonly string $prefix;

    private readonly bool $staffReply;

    public function __construct(
        private readonly string $cohort,
        private readonly bool $reply = false,
        private readonly bool $adminRead = false,
        private readonly bool $noticeRead = false,
        private readonly bool $caseOpening = false,
    ) {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1 || ($noticeRead && ($reply || $adminRead || $caseOpening))
            || ($caseOpening && ($reply || $adminRead))) {
            throw new RuntimeException('Cohorte sintética de lectura de Atención inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-CAR';
        $this->staffReply = $adminRead && $reply;
    }

    public function queueName(): string
    {
        $action = match (true) {
            $this->caseOpening => 'opening',
            $this->noticeRead => 'notices',
            default => ($this->adminRead ? 'admin-' : '').($this->reply ? 'reply' : 'read'),
        };

        return 'mobile-portal-cases-'.$action.'-'.strtolower($this->cohort);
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
                if ($this->staffReply) {
                    $owner->forceFill(['portal_notices_enabled' => true])->save();
                }
                $delegate = $this->account($template, $client, 'delegate', ['cases']);
                $control = $this->account($template, $client, 'control', ['reports']);
                $other = $this->account($template, $otherClient, 'other');
                $controlAdmin = null;
                if ($this->adminRead) {
                    $controlAdmin = $this->account($staff, null, 'admin-control');
                    $staff = $this->account($staff, null, 'admin');
                }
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
                $primary = $opening->open($owner, $this->subject(), 'service', $body);

                $filename = 'adjunto-privado-'.$this->cohort.'.pdf';
                $savedFile = Storage::disk('local')->put($path, MobileReturnEvidenceFixture::bytes());
                if (! $savedFile) {
                    throw new RuntimeException('No se pudo preparar el adjunto sintético de Atención.');
                }
                $firstMessageAt = now()->subMinutes(2);
                $primary->forceFill(['created_at' => $firstMessageAt])->save();
                $primary->messages()->sole()->forceFill(['created_at' => $firstMessageAt, 'updated_at' => $firstMessageAt])->save();
                $attachment = $primary->messages()->create([
                    'author_id' => $staff->id, 'from_staff' => true, 'body' => $reply,
                    'attachment_path' => $path, 'attachment_name' => $filename,
                ]);
                if (! $this->staffReply) {
                    $primary->update(['status' => 'in_progress', 'assigned_to' => $staff->id]);
                }
                if ($this->reply) {
                    // Distingue la fecha del último aporte preparado del futuro touch de la respuesta Mobile.
                    $staffMessageAt = now()->subMinute();
                    $older = now()->subMinutes(3);
                    $secondary->forceFill(['status' => 'resolved', 'created_at' => $older, 'updated_at' => $older])->save();
                    $secondary->messages()->sole()->forceFill(['created_at' => $older, 'updated_at' => $older])->save();
                    $primary->messages()->where('from_staff', true)->sole()->forceFill(['created_at' => $staffMessageAt, 'updated_at' => $staffMessageAt])->save();
                    $primary->forceFill(['updated_at' => $staffMessageAt])->save();
                }
                $notices = $this->noticeRead ? $this->prepareNotices($owner, $delegate, $other, $primary, $outside, $hidden) : [];

                $baseline = $this->snapshot($this->clients());
                $this->audit($baseline);

                return [
                    'clientId' => (string) $client->id, 'caseId' => $primary->public_id, 'reference' => $primary->subject,
                    'secondCaseId' => $secondary->public_id, 'secondReference' => $secondary->subject,
                    'otherClientId' => (string) $otherClient->id, 'otherCaseId' => $outside->public_id, 'otherReference' => $outside->subject,
                    'returnCaseId' => $hidden->public_id, 'returnReference' => $hidden->subject,
                    'ownerLogin' => $owner->email, 'delegateLogin' => $delegate->email, 'unscopedDelegateLogin' => $control->email, 'otherOwnerLogin' => $other->email,
                    'clientMessage' => $body, 'supervisorMessage' => $reply, 'attachmentName' => $filename,
                    'attachmentId' => (string) $attachment->id, 'fileBytes' => MobileReturnEvidenceFixture::SIZE,
                    'fileSha256' => MobileReturnEvidenceFixture::SHA256,
                    'queue' => $this->queueName(), 'baseline' => $baseline,
                ] + ($this->reply ? [
                    'resolvedCaseId' => $secondary->public_id, 'resolvedReference' => $secondary->subject, 'replyBody' => $this->replyBody(),
                    'updatedAt' => $primary->updated_at->utc()->toIso8601ZuluString(), 'updatedAtSql' => $primary->getRawOriginal('updated_at'),
                ] : []) + ($this->adminRead ? [
                    'adminLogin' => $staff->email, 'unscopedAdminLogin' => $controlAdmin->email,
                    'warehouseLogin' => User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)
                        ->whereHas('role', fn ($query) => $query->where('slug', Role::ALMACEN))->sole()->email,
                ] : []) + ($this->staffReply ? ['expectedCaseState' => 'in_progress', 'assignedToMe' => '1'] : [])
                    + ($this->caseOpening ? $this->openingInput() : []) + $notices;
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

    private function account(User $template, ?Client $client, string $account, ?array $grants = null): User
    {
        $actor = new User;
        $actor->forceFill([
            'name' => 'Cuenta sintética Atención '.$account, 'email' => $this->email($account),
            'client_id' => $client?->id, 'role_id' => $template->role_id, 'active' => true, 'portal_notices_enabled' => false,
            'portal_permissions' => $grants, 'password' => $template->getAuthPassword(),
        ])->save();

        return $actor;
    }

    private function prepareNotices(User $owner, User $delegate, User $other, PortalCase $primary, PortalCase $outside, PortalCase $hidden): array
    {
        foreach ([$owner, $delegate, $other] as $actor) {
            $actor->forceFill(['portal_notices_enabled' => true])->save();
        }
        $ownNotice = $this->notice($owner, $primary);
        $now = now()->subMinutes(2);
        $ownNotice->forceFill(['created_at' => $now, 'updated_at' => $now])->save();

        return [
            'noticeId' => $ownNotice->id,
            'noticeUpdatedAt' => $ownNotice->getRawOriginal('updated_at'),
            'delegateNoticeId' => $this->notice($delegate, $primary)->id,
            'otherNoticeId' => $this->notice($other, $outside)->id,
            'returnNoticeId' => $this->notice($owner, $hidden)->id,
            'invalidUrlNoticeId' => $this->notice($owner, $primary, '/control-sintetico/'.$primary->public_id)->id,
        ];
    }

    private function notice(User $recipient, PortalCase $case, ?string $url = null): DatabaseNotification
    {
        $notification = new PortalUpdate('Respuesta de Administración', $case->subject,
            $url ?? route('client-portal.cases.show', $case->public_id, false));
        $notification->id = (string) Str::uuid();
        $recipient->notify($notification);

        return $recipient->notifications()->findOrFail($notification->id);
    }

    public function audit(array $expected, ?string $previousUpdatedAt = null, ?array $markedNotice = null, bool $openingSeen = false): array
    {
        $clients = $this->clients();
        $change = $this->reply && $previousUpdatedAt !== null ? $this->replyChange($clients, $previousUpdatedAt) : null;
        if ($markedNotice !== null) {
            $this->assertMarkedNotice($markedNotice, $clients);
        }
        $opening = $this->caseOpening && $openingSeen ? $this->openedCase($clients) : null;
        $actual = $this->snapshot($clients, $change, $markedNotice, $opening);
        $newCases = $opening === null ? 0 : 1;
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'alcance.pilotos' => count($clients) === 2
                && Client::query()->where('active', true)->where('portal_self_service_pilot_enabled', true)->orderBy('id')->pluck('id')->all() === $clients,
            'casos.total' => PortalCase::query()->whereIn('client_id', $clients)->count() === 4 + $newCases,
            'casos.devolucion_vinculada' => DB::table('portal_cases as ticket')->join('return_cases as receipt', 'receipt.public_id', '=', 'ticket.return_public_id')
                ->whereColumn('receipt.client_id', 'ticket.client_id')->whereIn('ticket.client_id', $clients)->count() === 1,
            'adjunto.integridad' => $actual['adjunto.bytes'] === MobileReturnEvidenceFixture::SHA256,
        ];
        $empty = hash('sha256', '[]');
        foreach (['stock_pallets', 'inventory_movements', 'stock_reservations', 'goods_receipts', 'goods_dispatches',
            'deliveries', 'jobs', 'case_receipts', 'reply_receipts', 'admin_reply_receipts', 'opening_receipts'] as $key) {
            $checks[$key.'.vacio'] = $actual[$key] === $empty;
        }
        if (! $this->noticeRead) {
            $checks['notices.vacio'] = $actual['notices'] === $empty;
        }
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePortalIncidentCaseReadAuditException($failed);
        }

        return ['cases' => 4 + $newCases, 'generalCases' => 3 + $newCases, 'attachedFiles' => 1,
            'domainWrites' => $change === null && $markedNotice === null && $opening === null ? 0 : 1,
            'notices' => $this->staffReply && $change !== null ? 1 : 0, 'stockEffects' => 0]
            + ($this->reply ? ['replies' => $change === null ? 0 : 1, 'replyReceipts' => $change === null ? 0 : 1] : [])
            + ($this->noticeRead ? ['noticesMarkedRead' => $markedNotice === null ? 0 : 1] : [])
            + ($this->caseOpening ? ['casesOpened' => $newCases, 'openingReceipts' => $newCases, 'openingAudits' => $newCases] : []);
    }

    private function openingInput(): array
    {
        return ['category' => 'service', 'subject' => 'Solicitud sintética de servicio '.$this->prefix,
            'body' => 'Solicito revisar el servicio indicado en la prueba. '.$this->prefix];
    }

    private function openedCase(array $clients): array
    {
        $delegate = User::query()->where('email', $this->email('delegate'))->whereIn('client_id', $clients)->sole();
        $receipts = DB::table(self::OPENING_RECEIPTS)->whereIn('client_id', $clients)->get();
        $receipt = $receipts->first();
        $case = PortalCase::query()->whereIn('client_id', $clients)->find($receipt?->portal_case_id);
        $message = $case?->messages()->first();
        $records = AuditLog::query()->whereIn('client_id', $clients)->where('event', 'mobile_portal_case_opened')->get();
        $record = $records->first();
        $input = $this->openingInput();
        $checks = [
            'apertura.acuse_unico' => $receipts->count() === 1 && (int) $receipt->actor_id === $delegate->id
                && (int) $receipt->client_id === $delegate->client_id && $receipt->category === $input['category']
                && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $receipt->operation_key) === 1,
            'apertura.caso_general' => $case !== null && (int) $case->client_id === $delegate->client_id && (int) $case->opened_by === $delegate->id
                && $case->status === 'open' && $case->subject === $input['subject'] && $case->category === $input['category']
                && $case->return_public_id === null && $case->assigned_to === null,
            'apertura.mensaje' => $message !== null && $case->messages()->count() === 1 && (int) $message->author_id === $delegate->id
                && ! $message->from_staff && $message->body === $input['body'] && $message->attachment_path === null && $message->attachment_name === null,
            'apertura.auditoria' => $records->count() === 1 && (int) $record->user_id === $delegate->id && (int) $record->client_id === $delegate->client_id
                && $record->source === 'mobile_lab' && $record->module === 'portal_cases' && $record->correlation_id === $receipt?->operation_key
                && $case !== null && $record->auditable_type === $case->getMorphClass() && (int) $record->auditable_id === $case->id
                && $record->old_values === null && $record->new_values === null && $record->metadata === null,
        ];
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePortalIncidentCaseReadAuditException($failed);
        }

        return ['caseId' => $case->id, 'messageId' => $message->id, 'key' => $receipt->operation_key, 'auditId' => $record->id];
    }

    private function assertMarkedNotice(array $markedNotice, array $clients): void
    {
        $owner = User::query()->where('email', $this->email('owner'))->whereIn('client_id', $clients)->sole();
        $notice = $owner->notifications()->find($markedNotice['id']);
        $case = PortalCase::query()->where('client_id', $owner->client_id)->where('subject', $this->subject())->sole();
        $readAt = $notice?->getRawOriginal('read_at');
        if (! $this->noticeRead || $notice?->type !== PortalUpdate::class || ($notice->data['type'] ?? null) !== 'portal_update'
            || ($notice->data['url'] ?? null) !== route('client-portal.cases.show', $case->public_id, false)
            || $readAt === null || $readAt <= $markedNotice['updatedAt'] || $notice->getRawOriginal('updated_at') < $readAt) {
            throw new MobilePortalIncidentCaseReadAuditException(['aviso.lectura_propia_canonica']);
        }
    }

    private function replyChange(array $clients, string $previousUpdatedAt): array
    {
        $case = PortalCase::query()->whereIn('client_id', $clients)->where('subject', $this->subject())->sole();
        $writer = User::query()->where('email', $this->email($this->staffReply ? 'admin' : 'delegate'))
            ->where('client_id', $this->staffReply ? null : $case->client_id)->sole();
        $receipts = DB::table($this->staffReply ? self::ADMIN_REPLY_RECEIPTS : self::REPLY_RECEIPTS)->whereIn('client_id', $clients)->get();
        $receipt = $receipts->first();
        $message = $case->messages()->find($receipt?->portal_case_message_id);
        $checks = [
            'respuesta.acuse_unico' => $receipts->count() === 1,
            'respuesta.caso_y_actor' => $receipt !== null && (int) $receipt->actor_id === $writer->id
                && (int) $receipt->client_id === $case->client_id && (int) $receipt->portal_case_id === $case->id
                && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $receipt->operation_key) === 1,
            'respuesta.texto_y_origen' => $message !== null && (int) $message->author_id === $writer->id && $message->from_staff === $this->staffReply
                && $message->body === $this->replyBody() && $message->attachment_path === null && $message->attachment_name === null,
            'respuesta.actualizacion' => $message !== null && $case->getRawOriginal('updated_at') > $previousUpdatedAt
                && $case->getRawOriginal('updated_at') >= $message->getRawOriginal('created_at'),
        ];
        $notice = null;
        if ($this->staffReply) {
            $opener = User::query()->findOrFail($case->opened_by);
            $notices = DB::table('notifications')->where('notifiable_type', $opener->getMorphClass())->where('notifiable_id', $opener->id)->get();
            $notice = $notices->first();
            $data = $notice === null ? null : json_decode($notice->data, true, flags: JSON_THROW_ON_ERROR);
            $checks += [
                'respuesta.estado_y_asignacion' => $case->status === 'in_progress' && (int) $case->assigned_to === $writer->id
                    && $receipt?->case_state === 'in_progress' && (int) $receipt->assigned_to_actor === 1,
                'aviso.denominacion_y_receptor' => $notices->count() === 1 && $opener->portal_notices_enabled && $notice?->type === PortalUpdate::class
                    && $notice->read_at === null && is_array($data) && count($data) === 4
                    && ($data['title'] ?? null) === 'Respuesta de Administración' && ($data['body'] ?? null) === $case->subject
                    && ($data['url'] ?? null) === route('client-portal.cases.show', $case->public_id, false) && ($data['type'] ?? null) === 'portal_update',
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobilePortalIncidentCaseReadAuditException($failed);
        }

        return ['caseId' => $case->id, 'previousUpdatedAt' => $previousUpdatedAt, 'messageId' => $message->id,
            'operationKey' => $receipt->operation_key, 'noticeId' => $notice?->id];
    }

    private function snapshot(array $clients, ?array $change = null, ?array $markedNotice = null, ?array $opening = null): array
    {
        $cases = DB::table('portal_cases')->whereIn('client_id', $clients)->orderBy('id')->get();
        $messages = DB::table('portal_case_messages')->whereIn('portal_case_id', $cases->pluck('id'))->orderBy('id')->get();
        $users = User::query()->whereIn('client_id', $clients)->when($this->adminRead, fn ($query) => $query->orWhereIn('email', $this->adminLogins()))
            ->orderBy('id')->toBase()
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
            'reply_receipts' => ($this->reply && ! $this->staffReply) || Schema::hasTable(self::REPLY_RECEIPTS)
                ? DB::table(self::REPLY_RECEIPTS)->whereIn('client_id', $clients)
                    ->when($change !== null && ! $this->staffReply, fn ($query) => $query->where('operation_key', '<>', $change['operationKey']))
                    ->orderBy('operation_key')->get() : collect(),
            'admin_reply_receipts' => $this->staffReply || Schema::hasTable(self::ADMIN_REPLY_RECEIPTS)
                ? DB::table(self::ADMIN_REPLY_RECEIPTS)->whereIn('client_id', $clients)
                    ->when($change !== null && $this->staffReply, fn ($query) => $query->where('operation_key', '<>', $change['operationKey']))
                    ->orderBy('operation_key')->get() : collect(),
            'opening_receipts' => $this->caseOpening || Schema::hasTable(self::OPENING_RECEIPTS)
                ? DB::table(self::OPENING_RECEIPTS)->whereIn('client_id', $clients)
                    ->when($opening !== null, fn ($query) => $query->where('operation_key', '<>', $opening['key']))
                    ->orderBy('operation_key')->get() : collect(),
            'return_lines' => DB::table('return_lines')->whereIn('return_case_id', $returnIds)->orderBy('id')->get(),
            'return_events' => DB::table('return_events')->whereIn('return_case_id', $returnIds)->orderBy('id')->get(),
            'audit_logs' => DB::table('audit_logs')->where(fn ($query) => $query->whereIn('client_id', $clients)
                ->when($this->adminRead, fn ($query) => $query->orWhereIn('user_id', $users->pluck('id'))))->whereNot(fn ($query) => $query
                ->where('module', 'mobile')->where('source', 'mobile_lab')->whereNotNull('user_id')->whereIn('user_id', $users->pluck('id'))
                ->whereIn('event', ['mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked']))->orderBy('id')->get(),
        ];
        foreach (['return_cases', 'warehouses', 'operational_task_scopes', 'stock_pallets',
            'inventory_movements', 'stock_reservations', 'goods_receipts', 'goods_dispatches'] as $table) {
            $state[$table] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }
        if ($change !== null) {
            $primary = $cases->firstWhere('id', $change['caseId']);
            $primary->updated_at = $change['previousUpdatedAt'];
            $state['messages'] = $messages->where('id', '<>', $change['messageId'])->values();
            if ($this->staffReply) {
                $primary->status = 'open';
                $primary->assigned_to = null;
                $state['notices'] = $state['notices']->where('id', '<>', $change['noticeId'])->values();
            }
        }
        if ($markedNotice !== null) {
            $notice = $state['notices']->firstWhere('id', $markedNotice['id']);
            $notice->read_at = null;
            $notice->updated_at = $markedNotice['updatedAt'];
        }
        if ($opening !== null) {
            $state['cases'] = $cases->where('id', '<>', $opening['caseId'])->values();
            $state['messages'] = $messages->where('id', '<>', $opening['messageId'])->values();
            $state['audit_logs'] = $state['audit_logs']->where('id', '<>', $opening['auditId'])->values();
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

    private function subject(): string
    {
        return 'Atención de servicio '.$this->prefix;
    }

    private function replyBody(): string
    {
        return ($this->staffReply ? 'Administración inicia la revisión solicitada. ' : 'Aportación adicional del cliente. ').$this->prefix;
    }

    private function email(string $account): string
    {
        return 'read-'.strtolower($this->cohort).'-'.$account.'@mobile-lab.test';
    }

    private function adminLogins(): array
    {
        return [$this->email('admin'), $this->email('admin-control')];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = $this->clients();
            $accounts = User::query()->where(fn ($query) => $query->whereIn('client_id', $clients)
                ->whereIn('email', array_map($this->email(...), ['owner', 'delegate', 'control', 'other']))
                ->when($this->adminRead, fn ($query) => $query->orWhere(fn ($query) => $query->whereNull('client_id')->whereIn('email', $this->adminLogins()))));
            $sessions = MobileSession::query()->whereIn('user_id', (clone $accounts)->select('id'))->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $scopes = OperationalTaskScope::query()->whereIn('client_id', $clients)->where('enabled', true)->update(['enabled' => false]);
            $retired = $accounts->where('active', true)->update(['active' => false]);
            $archived = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false, 'portal_self_service_pilot_enabled' => false]);

            return ['retiredClients' => $archived, 'retiredAccounts' => $retired, 'retiredScopes' => $scopes, 'revokedSessions' => $sessions];
        }, 3);
    }
}
