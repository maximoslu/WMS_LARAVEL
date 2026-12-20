<?php

namespace App\Services\Logistics;

use App\Http\Middleware\IntegrationLabEnabled;
use App\Models\Client;
use App\Models\ClientDeliveryRecipient;
use App\Models\Item;
use App\Models\Warehouse;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PackingStation;

final class ClientLogisticsProfile
{
    public const RULES = [
        'exact' => 'Cantidad exacta',
        'whole_pallets' => 'Palés completos',
        'round_up' => 'Redondeo superior autorizado',
        'round_down' => 'Redondeo inferior autorizado',
        'manual' => 'Autorización manual de diferencias',
    ];

    public function __construct(private readonly PackingStation $packing) {}

    public function resolve(Client $client, ?Item $item = null, ?Warehouse $warehouse = null, ?ClientDeliveryRecipient $recipient = null): array
    {
        abort_if(($item && (int) $item->client_id !== $client->id)
            || ($recipient && (int) $recipient->client_id !== $client->id)
            || ($warehouse && $warehouse->client_id !== null && (int) $warehouse->client_id !== $client->id), 404);

        $mode = $item?->merchandise_management_mode ?? $client->merchandiseManagementModeForSku($item?->sku ?? '');
        $catalog = $item?->catalog ?? [];
        $packing = $warehouse ? $this->packing->profile($client->id, $warehouse->id) : null;
        $data = [
            'schema_version' => 1,
            'client_id' => $client->id,
            'item_id' => $item?->id,
            'warehouse_id' => $warehouse?->id,
            'recipient_id' => $recipient?->id,
            'merchandise' => [
                'mode' => $mode->value,
                'units_per_pallet' => $item?->units_per_pallet,
                'presentations' => $catalog['packages'] ?? [],
                'article_measurements' => array_intersect_key($catalog, array_flip(['length_mm', 'width_mm', 'height_mm', 'gross_weight_kg'])),
                'source' => $item?->merchandise_management_mode ? 'item' : 'client',
            ],
            'storage' => [
                'default_location_id' => $item?->default_location_id,
                'warehouse_active' => $warehouse?->active,
            ],
            'traceability' => [
                'rotation_policy' => $client->stock_rotation_policy?->value,
                'shelf_life' => $catalog['shelf_life'] ?? null,
            ],
            'preparation' => $client->logistics_preparation,
            'capabilities' => [
                'traditional' => $client->active,
                'stock_reservations' => $client->stock_reservations_enabled_at !== null,
                'pda' => null,
                'directed_putaway' => null,
                'guided_picking_lab' => GuidedPicking::enabled(),
                'packing_profile_enabled' => $warehouse ? (bool) ($packing?->enabled ?? false) : null,
                'waves' => null,
                'cross_docking' => null,
                'quality' => null,
                'returns' => null,
                'billing_portal' => (bool) config('wms.client_billing_enabled'),
                'portal' => $client->active,
                'integrations_lab' => IntegrationLabEnabled::enabled(),
                'custom_workflows' => null,
                'b2b_fba' => null,
            ],
        ];

        return $data + [
            'version' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)),
            'sources' => [
                'client_updated_at' => $client->updated_at?->toISOString(),
                'item_updated_at' => $item?->updated_at?->toISOString(),
            ],
        ];
    }
}
