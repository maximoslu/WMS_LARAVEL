<?php

namespace App\Services\ClientPortal;

use App\Models\PortalCase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PortalCaseOpening
{
    /** @param array{attachment_path?: string, attachment_name?: string} $attachment */
    public function open(
        User $actor,
        string $subject,
        string $category,
        string $body,
        ?string $returnPublicId = null,
        array $attachment = [],
    ): PortalCase {
        return DB::transaction(function () use ($actor, $subject, $category, $body, $returnPublicId, $attachment): PortalCase {
            $case = PortalCase::query()->create([
                'public_id' => (string) Str::uuid(), 'client_id' => $actor->client_id, 'opened_by' => $actor->id,
                'status' => 'open', 'subject' => $subject, 'category' => $category, 'return_public_id' => $returnPublicId,
            ]);
            $case->messages()->create($attachment + ['author_id' => $actor->id, 'from_staff' => false, 'body' => $body]);

            return $case;
        });
    }
}
