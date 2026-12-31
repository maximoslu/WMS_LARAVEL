<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\PortalCase;
use App\Models\PortalCaseMessage;
use App\Models\User;
use App\Services\ClientPortal\PortalCaseAttachmentStorage;
use App\Services\ClientPortal\PortalCaseVisibility;
use Illuminate\Database\Eloquent\Builder;

final class MobilePortalCaseReading
{
    public const CAPABILITY = 'portal.incident-cases.read';

    public const ATTACHMENT_CAPABILITY = 'portal.incident-cases.attachments.read';

    public const ADMIN_CAPABILITY = 'administration.incident-cases.read';

    public function __construct(
        private readonly PortalCaseVisibility $visibility,
        private readonly PortalCaseAttachmentStorage $files,
    ) {}

    public function page(User $actor, int $page, int $limit): array
    {
        return $this->casePage($this->cases($actor), $page, $limit);
    }

    public function thread(User $actor, string $publicId, int $page, int $limit): array
    {
        return $this->caseThread($this->cases($actor), $publicId, $page, $limit, attachments: true);
    }

    public function adminPage(User $actor, Client $client, int $page, int $limit): array
    {
        return ['clientId' => (string) $client->id] + $this->casePage($this->cases($actor, $client), $page, $limit);
    }

    public function adminThread(User $actor, Client $client, string $publicId, int $page, int $limit): array
    {
        return ['clientId' => (string) $client->id] + $this->caseThread($this->cases($actor, $client), $publicId, $page, $limit, attachments: false);
    }

    /** @param Builder<PortalCase> $query */
    private function casePage(Builder $query, int $page, int $limit): array
    {
        $cases = $query->latest('updated_at')->latest('id')->simplePaginate($limit, page: $page);

        return [
            'items' => $cases->getCollection()->map($this->summary(...))->all(),
            'page' => $page,
            'nextPage' => $cases->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** @param Builder<PortalCase> $query */
    private function caseThread(Builder $query, string $publicId, int $page, int $limit, bool $attachments): array
    {
        $case = $query->where('public_id', $publicId)->firstOrFail();
        $messages = $case->messages()->select(['id', 'body', 'created_at', 'from_staff'])
            ->when($attachments, fn ($query) => $query
                ->selectRaw("CASE WHEN attachment_path <> '' AND attachment_name <> '' THEN 1 ELSE 0 END AS has_attachment"))
            ->orderBy('id')->simplePaginate($limit, page: $page);

        return [
            'case' => $this->summary($case),
            'items' => $messages->getCollection()->map(static fn (PortalCaseMessage $message): array => [
                'body' => $message->body,
                'createdAt' => $message->created_at->utc()->toIso8601ZuluString(),
                'origin' => $message->from_staff ? 'staff' : 'client',
                ...($attachments ? ['hasAttachment' => (bool) $message->has_attachment] : []),
            ])->all(),
            'page' => $page,
            'nextPage' => $messages->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    public function attachments(User $actor, string $publicId, int $page, int $limit): array
    {
        $case = $this->cases($actor)->where('public_id', $publicId)->sharedLock()->firstOrFail();
        $messages = $case->messages()->whereNotNull('attachment_path')->whereNotNull('attachment_name')
            ->orderBy('id')->simplePaginate($limit, page: $page);
        $items = $messages->getCollection()->filter($this->files->available(...))
            ->map(static fn (PortalCaseMessage $message): array => [
                'id' => (string) $message->id,
                'createdAt' => $message->created_at->utc()->toIso8601ZuluString(),
                'origin' => $message->from_staff ? 'staff' : 'client',
            ])->values()->all();

        return [
            'caseId' => $case->public_id,
            'items' => $items,
            'page' => $page,
            'nextPage' => $messages->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** @return array{bytes: string, mime: string, extension: string} */
    public function attachment(User $actor, string $publicId, string $attachment): array
    {
        $case = $this->cases($actor)->where('public_id', $publicId)->sharedLock()->firstOrFail();
        $message = $case->messages()->whereKey($attachment)->sharedLock()->firstOrFail();
        $file = $this->files->read($message);
        abort_if($file === null, 404);

        return $file;
    }

    /** @return Builder<PortalCase> */
    private function cases(User $actor, ?Client $client = null): Builder
    {
        return $this->visibility->scope($actor, staff: $client !== null)->whereNull('return_public_id')
            ->when($client !== null, fn (Builder $query) => $query->where('client_id', $client->id))
            ->select(['id', 'public_id', 'subject', 'category', 'status', 'created_at', 'updated_at']);
    }

    private function summary(PortalCase $case): array
    {
        return [
            'id' => $case->public_id,
            'subject' => $case->subject,
            'category' => $case->category,
            'state' => $case->status,
            'createdAt' => $case->created_at->utc()->toIso8601ZuluString(),
            'updatedAt' => $case->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
