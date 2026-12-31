<?php

namespace App\Services\ClientPortal;

use App\Models\PortalCase;
use App\Models\PortalCaseMessage;
use App\Models\User;

final class PortalCaseReplies
{
    /** The caller holds the lock on the authorized case for the transaction. */
    public function fromClient(PortalCase $case, User $actor, string $body, array $attachment = []): PortalCaseMessage
    {
        abort_if($case->status === 'resolved', 409, 'El caso ya está resuelto.');
        $message = $case->messages()->create(['author_id' => $actor->id, 'from_staff' => false, 'body' => $body] + $attachment);
        $case->touch();

        return $message;
    }
}
