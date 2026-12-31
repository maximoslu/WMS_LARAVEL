<?php

namespace App\Services\Mobile;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\CustomerBookingStatusChangedNotification;
use App\Support\TodayDashboard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;

final class MobilePortalBookingNotices
{
    public const CAPABILITY = 'portal.bookings.notices.read';

    public const NOTICE_ID = '/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/';

    public function page(User $actor, int $page, int $limit, bool $unread): array
    {
        $notices = $this->notifications($actor)->when($unread, fn (Builder $query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id')->simplePaginate($limit, page: $page);
        $targets = $notices->getCollection()
            ->mapWithKeys(fn (DatabaseNotification $notice): array => [$notice->id => $this->target($notice)])->filter();
        $bookings = $this->bookings($actor)->whereIn('id', $targets->pluck('bookingId')->unique()->values())
            ->get(['id', 'booking_code'])->keyBy('id');
        $items = $notices->getCollection()->map(function (DatabaseNotification $notice) use ($targets, $bookings): ?array {
            $target = $targets->get($notice->id);
            $booking = $target === null ? null : $bookings->get($target['bookingId']);

            return $booking instanceof Booking && $booking->referenceCode() === $target['reference']
                ? $this->project($notice, $booking, $target['status']) : null;
        })->filter()->values()->all();

        return [
            'items' => $items, 'page' => $page, 'nextPage' => $notices->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    /** The caller keeps the titular account and its current Mobile session locked until the mark commits. */
    public function markAsRead(User $actor, string $id): array
    {
        $notice = $this->notifications($actor)->whereKey($id)->lockForUpdate()->firstOrFail();
        $target = $this->target($notice);
        abort_if($target === null, 404);
        $booking = $this->bookings($actor)->sharedLock()->findOrFail($target['bookingId'], ['id', 'booking_code']);
        abort_unless($booking->referenceCode() === $target['reference'], 404);
        $notice->markAsRead();

        return $this->project($notice, $booking, $target['status']);
    }

    private function notifications(User $actor): MorphMany
    {
        return $actor->notifications()->where('type', CustomerBookingStatusChangedNotification::class);
    }

    /** @return Builder<Booking> */
    private function bookings(User $actor): Builder
    {
        return TodayDashboard::bookingsFor($actor)->whereHas('client', fn (Builder $client) => $client->where('active', true));
    }

    /** @return array{bookingId: string, reference: string, status: string}|null */
    private function target(DatabaseNotification $notice): ?array
    {
        $data = $notice->data;
        $url = $data['url'] ?? null;
        $reference = $data['reference'] ?? null;
        $status = $data['status'] ?? null;
        if (($data['type'] ?? null) !== 'booking_estado_actualizado' || preg_match(self::NOTICE_ID, (string) $notice->id) !== 1
            || $notice->created_at === null || ! is_string($reference) || $reference === '' || ! in_array($status, Booking::statuses(), true)
            || ! is_string($url) || preg_match('#/([1-9][0-9]{0,17})\z#', $url, $parts) !== 1
            || ! $this->isCanonicalUrl($url, $parts[1])) {
            return null;
        }

        return ['bookingId' => $parts[1], 'reference' => $reference, 'status' => $status];
    }

    private function isCanonicalUrl(string $url, string $bookingId): bool
    {
        $path = route('bookings.show', ['booking' => $bookingId], false);
        if ($url === $path) {
            return true;
        }

        $root = rtrim((string) config('app.url'), '/');
        $parts = parse_url($root);

        return is_array($parts) && in_array($parts['scheme'] ?? null, ['http', 'https'], true) && filled($parts['host'] ?? null)
            && array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment'])) === []
            && $url === $root.$path;
    }

    private function project(DatabaseNotification $notice, Booking $booking, string $status): array
    {
        return [
            'id' => (string) $notice->id, 'bookingId' => (string) $booking->id, 'reference' => $booking->referenceCode(),
            'status' => $status, 'statusLabel' => Booking::statusOptions()[$status],
            'createdAt' => $notice->created_at->utc()->toIso8601ZuluString(),
            'readAt' => $notice->read_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
