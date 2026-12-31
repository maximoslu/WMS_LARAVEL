<?php

namespace App\Services\Mobile;

use App\Models\AuditLog;
use App\Models\GuidedPickingRun;
use App\Models\MerchandiseRequest;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MobilePortalOrderCancellation
{
    public const CAPABILITY = 'portal.orders.cancel';

    private const TABLE = 'mobile_portal_order_cancellation_receipts';

    public function __construct(private readonly MerchandiseRequestCancellationService $cancellation) {}

    public function context(User $actor, string $orderId): array
    {
        $order = $this->order($actor, $orderId);

        return [
            'orderId' => $orderId, 'clientId' => (string) $order->client_id, 'reference' => $order->referenceCode(),
            'state' => $order->status, 'precondition' => $this->precondition($order),
        ];
    }

    /** The caller locks the actor, active session and client until the order and receipt commit. */
    public function cancel(User $actor, string $orderId, string $key, string $precondition): array
    {
        $order = $this->order($actor, $orderId);
        $fingerprint = hash('sha256', json_encode([self::CAPABILITY, $orderId, $precondition], JSON_THROW_ON_ERROR));
        $receipts = DB::table(self::TABLE);
        try {
            $receipts->insert([
                'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $order->client_id,
                'merchandise_request_id' => $order->id, 'fingerprint' => $fingerprint, 'order_reference' => $order->referenceCode(),
            ]);
        } catch (UniqueConstraintViolationException) {
            $receipt = $this->findReceipt($actor, $key);
            if ((int) $receipt->merchandise_request_id !== $order->id || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new MobileProblem(409, 'idempotency_conflict');
            }

            return $this->project($order, $receipt);
        }

        $current = $this->precondition($order);
        abort_unless($current !== null && hash_equals($current, $precondition), 409);
        try {
            $audit = $this->cancellation->cancel($order, $actor, correlationId: $key, source: 'mobile');
        } catch (ValidationException) {
            throw new MobileProblem(409, 'conflict');
        }
        $receipts->where('operation_key', $key)->update(['audit_log_id' => $audit->id]);

        return $this->project($order, $this->findReceipt($actor, $key));
    }

    public function operation(User $actor, string $orderId, string $key): array
    {
        $order = $this->order($actor, $orderId);
        $receipt = $this->findReceipt($actor, $key);
        abort_unless((int) $receipt->merchandise_request_id === $order->id, 404);

        return $this->project($order, $receipt);
    }

    private function order(User $actor, string $orderId): MerchandiseRequest
    {
        $order = MerchandiseRequest::query()->where('client_id', $actor->client_id)
            ->where('status', '<>', MerchandiseRequest::STATUS_DRAFT)->lockForUpdate()
            ->findOrFail(substr($orderId, strlen('pedido-')));
        abort_unless('pedido-'.$order->id === $orderId, 404);

        return $order;
    }

    private function precondition(MerchandiseRequest $order): ?string
    {
        if ($order->status !== MerchandiseRequest::STATUS_PENDING || $order->prepared_at !== null
            || $order->prepared_by !== null || $order->shipped_at !== null || $order->shipped_by !== null
            || $order->completed_at !== null || $order->remainder_closed_at !== null || $order->cancelled_at !== null
            || $order->goodsDispatches()->sharedLock()->first(['id']) !== null
            || StockReservation::query()->where('merchandise_request_id', $order->id)->active()->sharedLock()->first(['id']) !== null
            || GuidedPickingRun::query()->where('merchandise_request_id', $order->id)->whereNull('cancelled_at')->sharedLock()->first(['id']) !== null
            || DB::table('packing_jobs')->where('merchandise_request_id', $order->id)->sharedLock()->first(['id']) !== null
            || DB::table('order_process_assignments')->where('merchandise_request_id', $order->id)->sharedLock()->first(['id']) !== null
            || ! $this->cancellation->canCancel($order)) {
            return null;
        }

        $seal = hash_init('sha256', HASH_HMAC, (string) config('app.key'));
        hash_update($seal, json_encode([self::CAPABILITY, $order->getRawOriginal()], JSON_THROW_ON_ERROR));
        foreach ($order->lines()->orderBy('id')->sharedLock()->cursor() as $line) {
            if ($line->logistics_authorization !== null || $line->prepared_units > 0
                || $line->prepared_pallets > 0 || $line->prepared_peaks > 0) {
                return null;
            }
            hash_update($seal, json_encode($line->getRawOriginal(), JSON_THROW_ON_ERROR));
        }

        return hash_final($seal);
    }

    private function findReceipt(User $actor, string $key): object
    {
        return DB::table(self::TABLE)->where('operation_key', $key)->where('actor_id', $actor->id)
            ->where('client_id', $actor->client_id)->whereNotNull('audit_log_id')->sharedLock()->firstOrFail();
    }

    private function project(MerchandiseRequest $order, object $receipt): array
    {
        $audit = AuditLog::query()->whereKey($receipt->audit_log_id)->where('event', 'merchandise_request_cancelled')
            ->where('source', 'mobile')->where('correlation_id', $receipt->operation_key)->where('client_id', $receipt->client_id)
            ->where('user_id', $receipt->actor_id)->where('auditable_type', $order->getMorphClass())
            ->where('auditable_id', $order->id)->sharedLock()->firstOrFail();
        abort_unless(($audit->old_values['status'] ?? null) === MerchandiseRequest::STATUS_PENDING
            && ($audit->new_values['status'] ?? null) === MerchandiseRequest::STATUS_CANCELLED
            && ($audit->new_values['cancelled_dispatch_ids'] ?? null) === [], 404);

        return [
            'operationKey' => $receipt->operation_key, 'orderId' => 'pedido-'.$order->id, 'clientId' => (string) $receipt->client_id,
            'reference' => $receipt->order_reference, 'state' => MerchandiseRequest::STATUS_CANCELLED,
            'recordedAt' => $audit->occurred_at->utc()->toIso8601ZuluString(), 'correlationId' => $receipt->operation_key,
        ];
    }
}
