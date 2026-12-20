<?php

namespace App\Services\Integrations;

use App\Models\IntegrationOperation;

final class SimulatedConnector
{
    /**
     * Receptor local. El identificador de evento y el cuerpo se conservan al reintentar.
     */
    public function deliverEvent(IntegrationOperation $operation): array
    {
        $body = json_encode($operation->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) now()->timestamp;
        $secret = $operation->connection->webhook_secret;
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        return [
            'receiver' => 'maximo_lab',
            'http_status' => $this->receive($body, $timestamp, $signature, $secret),
            'body' => $body,
            'headers' => [
                'X-WMS-Event-Id' => $operation->payload['id'],
                'X-WMS-Timestamp' => $timestamp,
                'X-WMS-Signature' => $signature,
            ],
        ];
    }

    private function receive(string $body, string $timestamp, string $signature, string $secret): int
    {
        if (abs(now()->timestamp - (int) $timestamp) > 300
            || ! hash_equals('sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret), $signature)) {
            return 401;
        }

        return 202;
    }
}
