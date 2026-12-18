<?php

namespace App\Services\Integrations;

use App\Http\Middleware\IntegrationLabEnabled;
use App\Models\GoodsDispatch;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use Illuminate\Support\Str;

final class IntegrationEvents
{
    public function recordShipmentChange(GoodsDispatch $dispatch, ?string $deliveredAt = null): void
    {
        if (! IntegrationLabEnabled::enabled()) {
            return;
        }

        $connections = IntegrationConnection::query()
            ->with(['actor.role', 'client'])
            ->where('client_id', $dispatch->client_id)
            ->whereNotNull('webhook_secret')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->get();

        foreach ($connections as $connection) {
            $this->record($connection, $deliveredAt === null ? 'shipment.status_changed' : 'shipment.delivered', [
                'dispatch_id' => $dispatch->id,
                'reference' => $dispatch->dispatchNumber(),
                'order_id' => $dispatch->merchandise_request_id,
                'status' => $dispatch->status,
                'delivered_at' => $deliveredAt,
            ]);
        }
    }

    public function record(IntegrationConnection $connection, string $type, array $data): void
    {
        if (! $connection->permits('webhooks.read') || $connection->webhook_secret === null || ! $connection->isUsable()) {
            return;
        }

        $id = (string) Str::uuid();
        $payload = ['id' => $id, 'type' => $type, 'occurred_at' => now()->toISOString(), 'data' => $data];
        $connection->operations()->create([
            'kind' => IntegrationOperation::WEBHOOK,
            'request_key' => $id,
            'fingerprint' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
            'payload' => $payload,
            'status' => IntegrationOperation::PENDING,
            'available_at' => now(),
        ]);
    }
}
