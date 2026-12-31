<?php

namespace App\Services\Mobile;

use App\Models\PortalCase;
use App\Models\User;
use App\Services\ClientPortal\PortalCaseReplies;
use App\Services\ClientPortal\PortalCaseVisibility;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobilePortalCaseReply
{
    public const CAPABILITY = 'portal.incident-cases.reply';

    private const RECEIPTS = 'mobile_portal_case_reply_receipts';

    public function __construct(
        private readonly PortalCaseVisibility $visibility,
        private readonly PortalCaseReplies $replies,
    ) {}

    /** The caller locks the actor, session and client until the message and receipt commit. */
    public function reply(User $actor, string $publicId, string $body, string $key): array
    {
        $case = $this->visibility->scope($actor)->whereNull('return_public_id')
            ->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
        $fingerprint = $this->fingerprint($actor, $case, $body);
        $receipts = DB::table(self::RECEIPTS);

        try {
            $receipts->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $case->client_id,
                'portal_case_id' => $case->id, 'fingerprint' => $fingerprint,
            ]);
        } catch (UniqueConstraintViolationException) {
            $saved = $this->receipt($actor, $key);
            if ((int) $saved->portal_case_id !== (int) $case->id || ! hash_equals($saved->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($actor, $case, $saved);
        }

        $message = $this->replies->fromClient($case, $actor, $body);
        $receipts->where('operation_key', $key)->update(['portal_case_message_id' => $message->id]);

        return $this->project($actor, $case, $this->receipt($actor, $key, $case));
    }

    public function operation(User $actor, string $publicId, string $key): array
    {
        $case = $this->visibility->scope($actor)->whereNull('return_public_id')
            ->where('public_id', $publicId)->sharedLock()->firstOrFail();

        return $this->project($actor, $case, $this->receipt($actor, $key, $case));
    }

    private function fingerprint(User $actor, PortalCase $case, string $body): string
    {
        return hash('sha256', json_encode([(int) $actor->id, (int) $case->client_id, $case->public_id, $body], JSON_THROW_ON_ERROR));
    }

    private function receipt(User $actor, string $key, ?PortalCase $case = null): object
    {
        return DB::table(self::RECEIPTS)->where('operation_key', $key)->where('actor_id', $actor->id)
            ->where('client_id', $actor->client_id)->whereNotNull('portal_case_message_id')
            ->when($case !== null, fn ($query) => $query->where('portal_case_id', $case->id))
            ->sharedLock()->firstOrFail();
    }

    private function project(User $actor, PortalCase $case, object $receipt): array
    {
        $message = $case->messages()->whereKey($receipt->portal_case_message_id)->where('author_id', $actor->id)
            ->where('from_staff', false)->whereNull('attachment_path')->whereNull('attachment_name')
            ->sharedLock()->firstOrFail(['id', 'body', 'created_at']);
        abort_unless(hash_equals($receipt->fingerprint, $this->fingerprint($actor, $case, $message->body)), 404);

        return [
            'operationKey' => $receipt->operation_key, 'caseId' => $case->public_id, 'state' => 'completed',
            'recordedAt' => $message->created_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->operation_key,
        ];
    }
}
