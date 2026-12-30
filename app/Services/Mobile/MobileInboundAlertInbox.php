<?php

namespace App\Services\Mobile;

use App\Models\InboundNoticeAlert;
use App\Models\User;
use App\Services\GoodsReceipts\InboundNoticeAlerts;
use App\Services\OperationalTasks\TaskAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class MobileInboundAlertInbox
{
    private const NEW_GENERATION = [
        'inbound_alert_opened', 'inbound_alert_reopened', 'inbound_alert_priority_changed',
    ];

    public function __construct(
        private readonly InboundNoticeAlerts $alerts,
        private readonly MobileAccess $mobile,
        private readonly TaskAccess $taskAccess,
    ) {}

    public function list(User $actor, int $page, int $limit): array
    {
        $alerts = $this->visible($actor)->orderByDesc('opened_at')->orderByDesc('id')
            ->simplePaginate($limit, page: $page);
        $reads = DB::table('mobile_inbound_alert_reads')->where('user_id', $actor->id)
            ->whereIn('inbound_notice_alert_id', $alerts->getCollection()->modelKeys())
            ->get()->keyBy('inbound_notice_alert_id');

        return [
            'items' => $alerts->getCollection()->map(fn (InboundNoticeAlert $alert): array => $this->entry(
                $actor,
                $alert,
                $reads->get($alert->id),
            ))->all(),
            'page' => $alerts->currentPage(),
            'nextPage' => $alerts->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ];
    }

    public function open(User $actor, string $reference): array
    {
        $alert = $this->fromReference($actor, $reference);
        $read = DB::table('mobile_inbound_alert_reads')->where([
            'user_id' => $actor->id, 'inbound_notice_alert_id' => $alert->id,
        ])->first();

        return $this->entry($actor, $alert, $read);
    }

    /** The caller holds the actor and session locks for the complete transaction. */
    public function markRead(User $actor, string $reference): void
    {
        $alert = $this->fromReference($actor, $reference, lock: true);
        abort_unless($this->taskAccess->allows(
            $actor, $alert->notice->client_id, $alert->notice->warehouse_id, lock: true,
        ), 404);

        $identity = ['user_id' => $actor->id, 'inbound_notice_alert_id' => $alert->id];
        $read = DB::table('mobile_inbound_alert_reads')->where($identity)->first();
        $generation = $this->generation($alert);
        if ($read?->generation !== $generation) {
            DB::table('mobile_inbound_alert_reads')->updateOrInsert($identity, [
                'generation' => $generation,
                'read_at' => now(),
            ]);
        }
    }

    private function visible(User $actor): Builder
    {
        abort_unless(config('mobile.inbound_inbox') === true, 404);
        abort_unless($this->mobile->hasOperationalScope($actor), 403);

        return $this->alerts->visible($actor)->whereNull('resolved_at')->with('notice')
            ->withMax(['history as inbox_revision' => fn (Builder $history) => $history->whereIn('event', self::NEW_GENERATION)], 'id');
    }

    private function fromReference(User $actor, string $reference, bool $lock = false): InboundNoticeAlert
    {
        $visible = $this->visible($actor);
        try {
            $parts = explode(':', Crypt::decryptString(strtr($reference, '-_', '+/')), 4);
        } catch (DecryptException) {
            abort(404);
        }

        abort_unless(count($parts) === 4 && $parts[0] === 'inbound-v1' && $parts[1] === (string) $actor->id
            && preg_match('/\A[1-9][0-9]{0,18}\z/', $parts[2]) === 1, 404);
        $alert = $visible->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($parts[2]);
        abort_unless(hash_equals($this->generation($alert), $parts[3]), 404);

        return $alert;
    }

    private function entry(User $actor, InboundNoticeAlert $alert, ?object $read): array
    {
        $generation = $this->generation($alert);
        $identity = 'inbound-v1:'.$actor->id.':'.$alert->id.':'.$generation;
        $reference = rtrim(strtr(Crypt::encryptString($identity), '+/', '-_'), '=');

        return [
            'id' => hash_hmac('sha256', $identity, (string) config('app.key')),
            'reference' => $reference,
            'kind' => 'inbound_notice_alert',
            'noticeReference' => $alert->notice->referenceCode(),
            'priority' => $alert->priority,
            'expectedOn' => $alert->expected_on->toDateString(),
            'pendingUnits' => $alert->pending_units,
            'openedAt' => $alert->opened_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'readAt' => $read?->generation === $generation
                ? CarbonImmutable::parse($read->read_at)->utc()->format('Y-m-d\TH:i:s\Z') : null,
        ];
    }

    private function generation(InboundNoticeAlert $alert): string
    {
        return hash('sha256', implode(':', [
            $alert->inbox_revision, $alert->opened_at->getTimestamp(),
            $alert->expected_on->toDateString(), $alert->priority,
        ]));
    }
}
