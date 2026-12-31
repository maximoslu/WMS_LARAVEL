<?php

namespace App\Services\ClientPortal;

use App\Models\PortalCase;
use App\Models\PortalCaseMessage;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PortalUpdate;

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

    /** The caller holds the lock on the authorized case for the transaction. */
    public function fromStaff(
        PortalCase $case,
        User $actor,
        string $body,
        ?string $status = null,
        bool $assignToMe = false,
        array $attachment = [],
    ): PortalCaseMessage {
        $message = $case->messages()->create($attachment + ['author_id' => $actor->id, 'from_staff' => true, 'body' => $body]);
        $case->update([
            'status' => $status ?? $case->status,
            'assigned_to' => $assignToMe ? $actor->id : $case->assigned_to,
        ]);
        $recipient = $case->client->users()->whereKey($case->opened_by)->where('active', true)
            ->where('portal_notices_enabled', true)->first();
        if ($recipient?->hasRole(Role::CLIENTE) && ($recipient->portal_permissions === null
            || ($case->return_public_id === null && in_array('cases', $recipient->portal_permissions, true)))) {
            $recipient->notify(new PortalUpdate('Respuesta de Administración', $case->subject,
                route('client-portal.cases.show', $case->public_id, false)));
        }
        $case->touch();

        return $message;
    }
}
