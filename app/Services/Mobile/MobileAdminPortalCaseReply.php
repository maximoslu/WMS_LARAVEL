<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\PortalCase;
use App\Models\User;
use App\Services\ClientPortal\PortalCaseReplies;
use App\Services\ClientPortal\PortalCaseVisibility;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobileAdminPortalCaseReply
{
    public const CAPABILITY = 'administration.incident-cases.reply';

    private const RECEIPTS = 'mobile_admin_portal_case_reply_receipts';

    public function __construct(
        private readonly PortalCaseVisibility $visibility,
        private readonly PortalCaseReplies $replies,
    ) {}

    /** The caller locks the actor, session, client and scope until the message, notice and receipt commit. */
    public function reply(User $actor, Client $client, string $publicId, array $input, string $key): array
    {
        $case = $this->cases($actor, $client, $publicId)->lockForUpdate()->firstOrFail();
        $status = $input['status'] ?? null;
        $assignToMe = $input['assignToMe'] ?? false;
        $fingerprint = hash('sha256', json_encode([
            (string) $actor->id, (string) $client->id, $case->public_id, $input['body'], $status, $assignToMe,
        ], JSON_THROW_ON_ERROR));
        $receipts = DB::table(self::RECEIPTS);

        try {
            $receipts->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $client->id,
                'portal_case_id' => $case->id, 'fingerprint' => $fingerprint,
            ]);
        } catch (UniqueConstraintViolationException) {
            $saved = $this->receipt($actor, $key)->sharedLock()->firstOrFail();
            if ((string) $saved->client_id !== (string) $client->id || (string) $saved->portal_case_id !== (string) $case->id
                || ! hash_equals($saved->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($actor, $case, $saved);
        }

        $message = $this->replies->fromStaff($case, $actor, $input['body'], $status, $assignToMe);
        $receipts->where('operation_key', $key)->update([
            'portal_case_message_id' => $message->id,
            'case_state' => $case->status,
            'assigned_to_actor' => (string) $case->assigned_to === (string) $actor->id,
        ]);

        return $this->project($actor, $case, $this->receipt($actor, $key)->firstOrFail());
    }

    public function operation(User $actor, Client $client, string $publicId, string $key): array
    {
        $case = $this->cases($actor, $client, $publicId)->sharedLock()->firstOrFail();
        $receipt = $this->receipt($actor, $key)->where('client_id', $client->id)
            ->where('portal_case_id', $case->id)->sharedLock()->firstOrFail();

        return $this->project($actor, $case, $receipt);
    }

    /** @return Builder<PortalCase> */
    private function cases(User $actor, Client $client, string $publicId): Builder
    {
        return $this->visibility->scope($actor, staff: true)->whereNull('return_public_id')
            ->where('client_id', $client->id)->where('public_id', $publicId);
    }

    private function receipt(User $actor, string $key): QueryBuilder
    {
        return DB::table(self::RECEIPTS)->where('operation_key', $key)->where('actor_id', $actor->id)
            ->whereNotNull('portal_case_message_id')->whereNotNull('case_state')->whereNotNull('assigned_to_actor');
    }

    private function project(User $actor, PortalCase $case, object $receipt): array
    {
        $message = $case->messages()->whereKey($receipt->portal_case_message_id)->where('author_id', $actor->id)
            ->where('from_staff', true)->whereNull('attachment_path')->whereNull('attachment_name')
            ->sharedLock()->firstOrFail(['id', 'created_at']);

        return [
            'operationKey' => $receipt->operation_key, 'clientId' => (string) $receipt->client_id,
            'caseId' => $case->public_id, 'state' => 'completed', 'caseState' => $receipt->case_state,
            'assignedToMe' => (bool) $receipt->assigned_to_actor,
            'recordedAt' => $message->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->operation_key,
        ];
    }
}
