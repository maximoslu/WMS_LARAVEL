<?php

namespace App\Services\Integrations;

use App\Models\GoodsDispatch;
use Illuminate\Database\Eloquent\Builder;

final readonly class BuyerOperationContext
{
    public function __construct(
        public int $clientId,
        public int $orderId,
        public int $buyerGrantId,
        public string $externalOrder,
        public bool $canRequestReturn,
    ) {}

    public function dispatches(): Builder
    {
        return GoodsDispatch::query()->where('client_id', $this->clientId)->where('merchandise_request_id', $this->orderId);
    }

    public function sentDispatch(string $reference): GoodsDispatch
    {
        return $this->dispatches()->where('dispatch_number', $reference)->whereNotNull('stock_applied_at')
            ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])->firstOrFail();
    }
}
