<?php

namespace App\Services\Mobile;

use App\Models\PortalCase;
use App\Models\User;
use App\Notifications\PortalUpdate;
use App\Services\ClientPortal\PortalCaseVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;

final class MobilePortalCaseNotices
{
    public const CAPABILITY = 'portal.incident-cases.notices.read';

    public function __construct(private readonly PortalCaseVisibility $visibility) {}

    public function page(User $actor, int $page, int $limit, bool $unread): array
    {
        $notices = $this->notifications($actor)->when($unread, fn (Builder $query) => $query->whereNull('read_at'))
            ->orderByDesc('id')->simplePaginate($limit, page: $page);
        $targets = $notices->getCollection()->mapWithKeys(fn (DatabaseNotification $notice): array => [$notice->id => $this->caseReference($notice)]);
        $visible = $this->cases($actor)->whereIn('public_id', $targets->filter()->unique()->values())
            ->get(['public_id', 'subject'])->keyBy('public_id');
        $items = $notices->getCollection()
            ->map(function (DatabaseNotification $notice) use ($targets, $visible): ?array {
                $caseId = $targets->get($notice->id);
                $case = $caseId === null ? null : $visible->get($caseId);

                return $case instanceof PortalCase ? $this->notice($notice, $case) : null;
            })->filter()->values()->all();

        return [
            'items' => $items,
            'page' => $page,
            'nextPage' => $notices->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    public function markAsRead(User $actor, string $id): array
    {
        $notice = $this->notifications($actor)->whereKey($id)->lockForUpdate()->firstOrFail();
        $caseId = $this->caseReference($notice);
        abort_if($caseId === null, 404);
        $case = $this->cases($actor)->where('public_id', $caseId)->sharedLock()->firstOrFail(['public_id', 'subject']);
        $notice->markAsRead();

        return $this->notice($notice, $case);
    }

    private function notifications(User $actor): MorphMany
    {
        return $actor->notifications()->where('type', PortalUpdate::class);
    }

    /** @return Builder<PortalCase> */
    private function cases(User $actor): Builder
    {
        return $this->visibility->scope($actor)->whereNull('return_public_id');
    }

    private function caseReference(DatabaseNotification $notice): ?string
    {
        $url = $notice->data['url'] ?? null;
        if (($notice->data['type'] ?? null) !== 'portal_update' || ! is_string($url)
            || preg_match('#/([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})\z#', $url, $parts) !== 1) {
            return null;
        }

        return $url === route('client-portal.cases.show', ['case' => $parts[1]], false) ? $parts[1] : null;
    }

    private function notice(DatabaseNotification $notice, PortalCase $case): array
    {
        return [
            'id' => (string) $notice->id,
            'caseId' => $case->public_id,
            'subject' => $case->subject,
            'createdAt' => $notice->created_at->utc()->toIso8601ZuluString(),
            'readAt' => $notice->read_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
