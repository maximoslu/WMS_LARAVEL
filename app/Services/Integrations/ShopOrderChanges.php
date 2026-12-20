<?php

namespace App\Services\Integrations;

use App\Models\IntegrationOperation;
use App\Models\MerchandiseRequest;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\MerchandiseRequests\MerchandiseRequestCreationService;
use Illuminate\Validation\ValidationException;

final class ShopOrderChanges
{
    public function __construct(
        private readonly MerchandiseRequestCreationService $orders,
        private readonly MerchandiseRequestCancellationService $cancellation,
        private readonly IntegrationEvents $events,
    ) {}

    public function execute(IntegrationOperation $operation, callable $resolveLines): array
    {
        $connection = $operation->connection;
        $payload = $operation->payload;
        $initial = $connection->operations()->where('kind', IntegrationOperation::ORDER)
            ->where('external_id', $payload['order'])->where('status', IntegrationOperation::SUCCEEDED)->first();
        if (! $initial?->order_id) {
            return [null, 'order_unavailable'];
        }
        $order = MerchandiseRequest::query()->where('client_id', $connection->client_id)->lockForUpdate()->findOrFail($initial->order_id);
        $operation->order_id = $order->id;
        $cancel = $operation->kind === IntegrationOperation::SHOP_CANCEL;
        if ($cancel && $order->status === MerchandiseRequest::STATUS_CANCELLED) {
            return [['status' => $order->status, 'reference' => $order->referenceCode()], null];
        }

        $revision = $payload['revision'] ?? null;
        if (! $cancel) {
            $last = $connection->operations()->where('kind', IntegrationOperation::SHOP_CHANGE)
                ->where('status', IntegrationOperation::SUCCEEDED)->where('order_id', $order->id)->get(['result'])->max(fn (IntegrationOperation $entry) => $entry->result['revision']);
            if ($revision <= ($last ?? 0)) {
                return [null, 'revision_outdated'];
            }
        }

        try {
            if ($cancel) {
                $this->cancellation->cancel($order, $connection->actor);
            } else {
                $lines = $resolveLines($connection->client_id, $payload['lines']);
                $this->orders->replacePending($order, $connection->actor, $payload, $lines);
            }
        } catch (ValidationException $exception) {
            return [null, isset($exception->errors()['order_state']) || $cancel ? 'order_locked' : 'invalid_order_lines'];
        }

        $order->refresh();
        $result = ['order_id' => $order->id, 'reference' => $order->referenceCode(), 'status' => $order->status, 'revision' => $revision];
        $this->events->record($connection, $cancel ? 'order.cancelled' : 'order.changed', ['external_id' => $payload['order'], ...$result]);

        return [$result, null];
    }
}
