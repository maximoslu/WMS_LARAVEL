<?php

namespace App\Services\GoodsReceipts;

use App\Models\InboundNotice;
use App\Models\InboundNoticeAlert;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class InboundNoticeAlerts
{
    public function __construct(
        private readonly InboundNotices $notices,
        private readonly TaskAccess $access,
        private readonly AuditLogService $audit,
    ) {}

    public function visible(User $actor): Builder
    {
        return InboundNoticeAlert::query()
            ->whereIn('inbound_notice_id', $this->notices->visible($actor)->select('inbound_notices.id'));
    }

    public function evaluate(): int
    {
        $day = $this->day();
        $checked = 0;
        InboundNotice::query()->where(function (Builder $query) use ($day): void {
            $query->whereIn('id', $this->notices->withPendingOnOrBefore($day)->select('inbound_notices.id'))
                ->orWhereIn('id', InboundNoticeAlert::query()->whereNull('resolved_at')->select('inbound_notice_id'));
        })->select('id')->chunkById(100, function ($notices) use ($day, &$checked): void {
            foreach ($notices as $candidate) {
                DB::transaction(function () use ($candidate, $day): void {
                    $notice = InboundNotice::query()->lockForUpdate()->find($candidate->id);
                    if ($notice !== null) {
                        $existing = InboundNoticeAlert::query()->where('inbound_notice_id', $notice->id)->lockForUpdate()->first();
                        $this->synchronize($notice, $existing, $day);
                    }
                }, 3);
            }
            $checked += $notices->count();
        });

        return $checked;
    }

    public function review(User $user, InboundNoticeAlert $alert, bool $acknowledge): InboundNoticeAlert
    {
        return DB::transaction(function () use ($user, $alert, $acknowledge): InboundNoticeAlert {
            $actor = $this->access->actor($user);
            abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);
            $notice = InboundNotice::query()->lockForUpdate()->findOrFail($alert->inbound_notice_id);
            abort_unless($this->access->allows($actor, $notice->client_id, $notice->warehouse_id, lock: true), 404);
            $current = InboundNoticeAlert::query()->lockForUpdate()->findOrFail($alert->id);
            $current = $this->synchronize($notice, $current, $this->day(), $actor) ?? $current;

            if ($acknowledge && $current->resolved_at === null && $current->acknowledged_at === null) {
                $current->update(['acknowledged_at' => now(), 'acknowledged_by' => $actor->id]);
                $this->record('inbound_alert_acknowledged', 'Recepción revisada y pendiente de resolución.', $notice, $current, $actor);
            }

            return $current;
        }, 3);
    }

    private function synchronize(InboundNotice $notice, ?InboundNoticeAlert $alert, string $day, ?User $actor = null): ?InboundNoticeAlert
    {
        $expected = $notice->expected_on?->toDateString();
        $pending = $expected !== null && $expected <= $day
            && $this->access->compatibleWarehouse($notice->client_id, $notice->warehouse_id)
                ? (int) $this->notices->summary($notice)->sum('pending_units')
                : null;

        if ($pending === null || $pending === 0) {
            if ($alert !== null && $alert->resolved_at === null) {
                $alert->update(['resolved_at' => now(), 'pending_units' => $pending ?? $alert->pending_units]);
                $reason = $pending === 0
                    ? 'Registro de llegada completo para el aviso.'
                    : 'El aviso ha dejado de estar pendiente en la fecha o el ámbito evaluados.';
                $this->record('inbound_alert_resolved', $reason, $notice, $alert, $actor);
            }

            return $alert;
        }

        $priority = $expected < $day ? InboundNoticeAlert::OVERDUE : InboundNoticeAlert::DUE_TODAY;
        $attributes = ['expected_on' => $expected, 'pending_units' => $pending, 'priority' => $priority];
        if ($alert === null) {
            $alert = InboundNoticeAlert::query()->create([
                ...$attributes,
                'inbound_notice_id' => $notice->id,
                'opened_at' => now(),
            ]);
            $this->record('inbound_alert_opened', 'Recepción pendiente en la fecha prevista o después de ella.', $notice, $alert, $actor);

            return $alert;
        }

        if ($alert->resolved_at !== null) {
            $alert->update([...$attributes, 'opened_at' => now(), 'resolved_at' => null, 'acknowledged_at' => null, 'acknowledged_by' => null]);
            $this->record('inbound_alert_reopened', 'El aviso vuelve a tener unidades pendientes en fecha de alerta.', $notice, $alert, $actor);
        } elseif ($alert->priority !== $priority || $alert->expected_on->toDateString() !== $expected) {
            $alert->update([...$attributes, 'acknowledged_at' => null, 'acknowledged_by' => null]);
            $this->record('inbound_alert_priority_changed', 'Cambió la fecha o la prioridad y se vuelve a solicitar revisión.', $notice, $alert, $actor);
        } elseif ($alert->pending_units !== $pending) {
            $alert->update(['pending_units' => $pending]);
        }

        return $alert;
    }

    private function day(): string
    {
        return Carbon::today('Europe/Madrid')->toDateString();
    }

    private function record(string $event, string $description, InboundNotice $notice, InboundNoticeAlert $alert, ?User $actor): void
    {
        $this->audit->record(
            event: $event,
            module: 'inbound_notice_alerts',
            description: $description,
            auditable: $alert,
            subject: $notice,
            user: $actor,
            clientId: $notice->client_id,
            newValues: [
                'notice_id' => $notice->id,
                'warehouse_id' => $notice->warehouse_id,
                'expected_on' => $alert->expected_on->toDateString(),
                'pending_units' => $alert->pending_units,
                'priority' => $alert->priority,
                'status' => $alert->statusLabel(),
            ],
            source: $actor === null ? 'scheduler' : 'web',
        );
    }
}
