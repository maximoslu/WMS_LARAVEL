<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Bookings\BookingStatusChanges;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MobileBookingOperations
{
    public const OPERATION = 'bookings.operate';

    private const AUDIT_EVENT = 'booking_operational_status_changed';

    private const TRANSITIONS = [
        'start' => [Booking::STATUS_PLANNED, Booking::STATUS_IN_PROGRESS],
        'complete' => [Booking::STATUS_IN_PROGRESS, Booking::STATUS_COMPLETED],
    ];

    public function __construct(
        private readonly TaskAccess $tasks,
        private readonly BookingStatusChanges $status,
        private readonly AuditLogService $audit,
    ) {}

    public static function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.booking_operation') === true;
    }

    /** @return list<string> */
    public static function actions(): array
    {
        return array_keys(self::TRANSITIONS);
    }

    public function queue(User $actor, int $clientId, int $warehouseId, int $page): array
    {
        abort_unless($this->tasks->allows($actor, $clientId, $warehouseId), 404);
        $rows = $this->visible($actor)->where('bookings.client_id', $clientId)->where('bookings.warehouse_id', $warehouseId)
            ->whereIn('status', [Booking::STATUS_PLANNED, Booking::STATUS_IN_PROGRESS])
            ->whereHas('requestedBy', $this->internalRequesters(...))->with('requestedBy.role')
            ->orderBy('scheduled_date')->orderBy('scheduled_time_from')->orderBy('id')->simplePaginate(25, page: $page);

        return [
            'clientId' => (string) $clientId, 'warehouseId' => (string) $warehouseId, 'page' => $page,
            'nextPage' => $rows->hasMorePages() && $page < 1000 ? $page + 1 : null,
            'items' => $rows->getCollection()->map(fn (Booking $booking): array => $this->review($actor, $booking))->all(),
        ];
    }

    public function context(User $actor, int $id): array
    {
        $booking = $this->booking($actor, $id);
        $this->loadInternalRequester($booking);
        abort_unless(in_array($booking->status, [Booking::STATUS_PLANNED, Booking::STATUS_IN_PROGRESS, Booking::STATUS_COMPLETED], true), 409);

        return $this->review($actor, $booking);
    }

    /** The caller locks the actor and session until the command, audit and receipt commit. */
    public function transition(User $actor, int $id, string $key, string $action, string $precondition): array
    {
        $booking = $this->booking($actor, $id);
        $receipts = DB::table('mobile_operation_receipts')->where('operation_key', $key);
        $fingerprint = $this->digest([self::OPERATION, $id, $action, $precondition]);
        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $booking->client_id, 'warehouse_id' => $booking->warehouse_id,
                'operation' => self::OPERATION, 'subject_id' => $booking->id, 'fingerprint' => $fingerprint, 'correlation_id' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = (clone $receipts)->sharedLock()->firstOrFail();
            abort_unless((int) $receipt->actor_id === $actor->id && (int) $receipt->client_id === (int) $booking->client_id
                && (int) $receipt->warehouse_id === (int) $booking->warehouse_id, 404);
            if ($receipt->operation !== self::OPERATION || (int) $receipt->subject_id !== $id || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->receipt($booking, $receipt);
        }

        $this->loadInternalRequester($booking);
        $context = $this->review($actor, $booking);
        abort_unless($context['nextAction'] === $action && $context['precondition'] !== null
            && hash_equals($context['precondition'], $precondition), 409);
        [$previous, $state] = self::TRANSITIONS[$action];
        abort_unless($this->status->apply($actor, $booking, ['status' => $state]), 409);
        $booking->refresh();
        $event = $this->audit->record(
            self::AUDIT_EVENT, 'bookings', 'Estado operativo de cita registrado desde Mobile.',
            auditable: $booking, user: $actor, clientId: $booking->client_id,
            oldValues: ['status' => $previous], newValues: ['status' => $state],
            metadata: ['warehouse_id' => $booking->warehouse_id, 'action' => $action,
                'booking_updated_at' => $booking->updated_at->format('Y-m-d H:i:s.u')], correlationId: $key, source: 'mobile',
        );
        $receipts->update(['completed_at' => $event->occurred_at]);

        return $this->receipt($booking, $receipts->sharedLock()->firstOrFail());
    }

    public function operation(User $actor, int $id, string $key): array
    {
        $booking = $this->booking($actor, $id);
        $receipt = DB::table('mobile_operation_receipts')->where('operation_key', $key)->where('operation', self::OPERATION)
            ->where('subject_id', $id)->where('actor_id', $actor->id)->where('client_id', $booking->client_id)
            ->where('warehouse_id', $booking->warehouse_id)->sharedLock()->firstOrFail();

        return $this->receipt($booking, $receipt);
    }

    private function visible(User $actor): Builder
    {
        return $this->tasks->withinScopes(Booking::query(), $actor, 'bookings')->whereNotNull('bookings.warehouse_id');
    }

    private function booking(User $actor, int $id): Booking
    {
        $booking = $this->visible($actor)->lockForUpdate()->findOrFail($id);
        abort_unless($this->tasks->allows($actor, $booking->client_id, $booking->warehouse_id, lock: true)
            && $this->tasks->compatibleWarehouse($booking->client_id, $booking->warehouse_id, lock: true), 404);

        return $booking;
    }

    private function internalRequesters(Builder $users): Builder
    {
        return $users->where('active', true)->whereHas('role', fn (Builder $roles) => $roles
            ->whereIn('slug', [Role::ALMACEN, Role::ADMINISTRACION, Role::SUPERADMIN]));
    }

    private function loadInternalRequester(Booking $booking): void
    {
        $requester = $this->internalRequesters(User::query())->whereKey($booking->requested_by)->with('role')->sharedLock()->firstOrFail();
        $booking->setRelation('requestedBy', $requester);
    }

    private function review(User $actor, Booking $booking): array
    {
        $allowed = $this->status->allowedStatusesFor($actor, $booking);
        $nextAction = null;
        foreach (self::TRANSITIONS as $action => [$previous, $next]) {
            if ($booking->status === $previous && in_array($next, $allowed, true)) {
                $nextAction = $action;
                break;
            }
        }

        return MobileBookingSnapshot::context($booking) + [
            'state' => $booking->status, 'nextAction' => $nextAction,
            'precondition' => $nextAction === null ? null : $this->digest([
                self::OPERATION, $nextAction, MobileBookingSnapshot::precondition($booking), $booking->assigned_to,
            ]),
        ];
    }

    private function receipt(Booking $booking, object $receipt): array
    {
        abort_if($receipt->completed_at === null || $receipt->correlation_id !== $receipt->operation_key, 404);
        $event = AuditLog::query()->where('event', self::AUDIT_EVENT)->where('source', 'mobile')
            ->where('auditable_type', $booking->getMorphClass())->where('auditable_id', $booking->id)
            ->where('user_id', $receipt->actor_id)->where('client_id', $receipt->client_id)->where('correlation_id', $receipt->operation_key)
            ->where('metadata->warehouse_id', (int) $receipt->warehouse_id)->sharedLock()->firstOrFail();
        $action = $event->metadata['action'] ?? null;
        $previous = $event->old_values['status'] ?? null;
        $state = $event->new_values['status'] ?? null;
        abort_unless(is_string($action) && (self::TRANSITIONS[$action] ?? null) === [$previous, $state], 404);

        return [
            'operationKey' => $receipt->operation_key, 'bookingId' => (string) $booking->id, 'clientId' => (string) $receipt->client_id,
            'warehouseId' => (string) $receipt->warehouse_id, 'action' => $action, 'previousState' => $previous, 'state' => $state,
            'recordedAt' => $event->occurred_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->correlation_id,
        ];
    }

    private function digest(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
