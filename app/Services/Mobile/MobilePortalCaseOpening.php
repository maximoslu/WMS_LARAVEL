<?php

namespace App\Services\Mobile;

use App\Models\PortalCase;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\ClientPortal\PortalCaseOpening;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalCaseOpening
{
    public const CAPABILITY = 'portal.incident-cases.open';

    private const RECEIPTS = 'mobile_portal_case_opening_receipts';

    public function __construct(
        private readonly PortalCaseOpening $opening,
        private readonly AuditLogService $audit,
    ) {}

    /** The caller locks the actor, session and authorized client until the case and receipt commit. */
    public function open(User $actor, string $key, string $category, string $subject, string $body): array
    {
        $fingerprint = hash('sha256', json_encode([$category, $subject, $body], JSON_THROW_ON_ERROR));
        $receipts = DB::table(self::RECEIPTS);

        try {
            $receipts->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $actor->client_id,
                'fingerprint' => $fingerprint, 'category' => $category,
            ]);
        } catch (UniqueConstraintViolationException) {
            $saved = $this->visibleReceipt($actor, $key);
            if (! hash_equals($saved->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($actor, $saved);
        }

        $case = $this->opening->open($actor, $subject, $category, $body);
        $this->audit->record(
            'mobile_portal_case_opened', 'portal_cases', 'Caso general abierto desde el laboratorio móvil.',
            auditable: $case, user: $actor, clientId: $actor->client_id, correlationId: $key, source: 'mobile_lab',
        );
        $receipts->where('operation_key', $key)->update(['portal_case_id' => $case->id]);

        return $this->project($actor, $this->visibleReceipt($actor, $key));
    }

    public function operation(User $actor, string $key): array
    {
        return $this->project($actor, $this->visibleReceipt($actor, $key));
    }

    private function visibleReceipt(User $actor, string $key): object
    {
        return DB::table(self::RECEIPTS)->where('operation_key', $key)->where('actor_id', $actor->id)
            ->where('client_id', $actor->client_id)->whereNotNull('portal_case_id')->sharedLock()->firstOrFail();
    }

    private function project(User $actor, object $receipt): array
    {
        $case = PortalCase::query()->where('client_id', $receipt->client_id)->where('opened_by', $actor->id)
            ->whereNull('return_public_id')->sharedLock()->findOrFail($receipt->portal_case_id, ['public_id', 'created_at']);

        return [
            'operationKey' => $receipt->operation_key, 'clientId' => (string) $receipt->client_id, 'caseId' => $case->public_id,
            'category' => $receipt->category, 'caseState' => 'open', 'state' => 'completed',
            'recordedAt' => $case->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->operation_key,
        ];
    }
}
