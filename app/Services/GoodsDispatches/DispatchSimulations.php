<?php

namespace App\Services\GoodsDispatches;

use App\Http\Middleware\IntegrationLabEnabled;
use App\Models\ClientDispatchEmailRecipient;
use App\Models\DispatchManifest;
use App\Models\DispatchManifestShipment;
use App\Models\GoodsDispatch;
use App\Models\IntegrationCarrierLabel;
use App\Models\IntegrationConnection;
use Illuminate\Support\Collection;

final class DispatchSimulations
{
    private const NOTICE_TITLES = [
        'departed' => 'Expedición registrada',
        'delivered' => 'Entrega registrada',
    ];

    public function profile(DispatchManifest $manifest): array
    {
        $profile = app()->environment(['local', 'testing'])
            ? config('transport.dispatch_simulations.'.$manifest->client_id.'-'.$manifest->warehouse_id, [])
            : [];

        return [
            'carrier_label' => IntegrationLabEnabled::enabled() && ($profile['carrier_label'] ?? null) === true,
            'notice_events' => array_filter(self::NOTICE_TITLES,
                fn (string $event) => in_array($event, (array) ($profile['notice_events'] ?? []), true), ARRAY_FILTER_USE_KEY),
            'notice_contact_ids' => (array) ($profile['notice_contact_ids'] ?? []),
        ];
    }

    public function available(array $profile): bool
    {
        return $profile['carrier_label'] || $profile['notice_events'] !== [];
    }

    public function carrierLabel(GoodsDispatch $dispatch): ?IntegrationCarrierLabel
    {
        $label = IntegrationCarrierLabel::query()->where('goods_dispatch_id', $dispatch->id)
            ->where('target_key', 'outbound')->whereNull('cancelled_at')->first();
        if ($label === null) {
            return null;
        }

        $connection = IntegrationConnection::query()->where('client_id', $dispatch->client_id)
            ->with(['client:id,active', 'actor:id,active,client_id,role_id', 'actor.role'])
            ->find($label->connection_id, ['id', 'actor_id', 'client_id', 'scopes', 'expires_at', 'revoked_at']);
        if (! $connection?->isUsable() || ! $connection->permits('transport.write')) {
            return null;
        }

        return $label;
    }

    /** @return Collection<int, ClientDispatchEmailRecipient> */
    public function noticeContacts(int $client, array $profile): Collection
    {
        $ids = array_filter($profile['notice_contact_ids'], fn ($id) => is_int($id) && $id > 0);

        return ClientDispatchEmailRecipient::query()->where('client_id', $client)->whereKey($ids)
            ->orderBy('id')->get(['id', 'name', 'email'])
            ->filter(fn ($contact) => filter_var($contact->email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique(fn ($contact) => mb_strtolower($contact->email))->values();
    }

    public function notices(DispatchManifestShipment $shipment, array $profile): array
    {
        $dispatch = $shipment->dispatch;
        $departed = $dispatch->hasStockApplied()
            && in_array($dispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)
            ? $dispatch->sent_at : null;
        $milestones = ['departed' => $departed, 'delivered' => $departed ? $shipment->delivered_at : null];
        $notices = [];
        foreach ($profile['notice_events'] as $event => $title) {
            if ($milestones[$event] !== null) {
                $notices[] = ['title' => $title, 'occurred_at' => $milestones[$event]];
            }
        }

        return $notices;
    }
}
