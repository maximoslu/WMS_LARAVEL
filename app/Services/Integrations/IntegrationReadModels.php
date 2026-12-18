<?php

namespace App\Services\Integrations;

use App\Models\DispatchManifestShipment;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\ReturnCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class IntegrationReadModels
{
    public const SCOPES = [
        'items' => 'items.read', 'stock' => 'stock.read', 'orders' => 'orders.read',
        'shipments' => 'shipments.read', 'receipts' => 'receipts.read', 'returns' => 'returns.read',
    ];

    public function __construct(private readonly IntegrationStock $stock) {}

    public function query(string $topic, int $client): Builder
    {
        $query = match ($topic) {
            'items', 'stock' => Item::query(),
            'orders' => MerchandiseRequest::query()->where('status', '!=', MerchandiseRequest::STATUS_DRAFT)
                ->with('lines:id,merchandise_request_id,item_id,requested_units,line_type'),
            'shipments' => GoodsDispatch::query()->addSelect([
                'manifest_delivery_at' => DispatchManifestShipment::query()->select('delivered_at')
                    ->whereColumn('goods_dispatch_id', 'goods_dispatches.id')->whereNotNull('delivered_at')->latest('delivered_at')->limit(1),
            ])->withCasts(['manifest_delivery_at' => 'datetime']),
            'receipts' => GoodsReceipt::query()->whereIn('status', [GoodsReceipt::STATUS_CONFIRMED, GoodsReceipt::STATUS_CANCELLED]),
            'returns' => ReturnCase::query(),
        };

        return $query->where('client_id', $client);
    }

    public function record(string $topic, Model $record): array
    {
        return match ($topic) {
            'items' => $record->only(['id', 'sku', 'description', 'lot', 'status', 'units_per_pallet']),
            'stock' => ['item_id' => $record->id, 'units' => $this->stock->forItem($record)],
            'orders' => [
                'id' => $record->id, 'reference' => $record->referenceCode(), 'status' => $record->status,
                'updated_at' => $record->updated_at?->toISOString(),
                'lines' => $record->lines->map(fn ($line) => $line->only(['item_id', 'requested_units', 'line_type']))->values()->all(),
            ],
            'shipments' => [
                'id' => $record->id, 'reference' => $record->dispatchNumber(),
                'order_id' => $record->merchandise_request_id, 'status' => $record->status,
                'sent_at' => $record->sent_at?->toISOString(), 'delivered_at' => $record->manifest_delivery_at?->toISOString(),
                'updated_at' => $record->updated_at?->toISOString(),
            ],
            'receipts' => [
                'id' => $record->id, 'reference' => $record->receipt_number, 'external_id' => $record->external_document_number,
                'status' => $record->status, 'confirmed_at' => $record->confirmed_at?->toISOString(),
            ],
            'returns' => [
                'id' => $record->id, 'reference' => $record->public_id, 'external_id' => $record->external_reference,
                'shipment_id' => $record->goods_dispatch_id, 'status' => $record->state,
                'updated_at' => $record->updated_at?->toISOString(),
            ],
        };
    }
}
