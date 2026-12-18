<?php

namespace App\Services\Integrations;

use App\Models\GoodsDispatch;
use App\Models\IntegrationCarrierLabel;
use App\Models\IntegrationOperation;
use App\Models\ReturnCase;
use Illuminate\Database\UniqueConstraintViolationException;

final class SimulatedCarrier
{
    /**
     * The simulator stores its result before emulating a lost reply. A retry resolves the same
     * destination record instead of creating another label or acting twice.
     */
    public function execute(IntegrationOperation $operation): array
    {
        $dispatch = GoodsDispatch::query()->where('client_id', $operation->connection->client_id)
            ->find($operation->payload['dispatch_id']);
        if (! $dispatch) {
            return [null, 'shipment_unavailable'];
        }

        if ($operation->kind === IntegrationOperation::LABEL_CANCEL) {
            return $this->cancel($operation, $dispatch);
        }

        $isReturn = $operation->kind === IntegrationOperation::RETURN_LABEL;
        $returnId = null;
        if ($isReturn) {
            $returnId = ReturnCase::query()->where('client_id', $dispatch->client_id)->where('goods_dispatch_id', $dispatch->id)
                ->where('public_id', $operation->payload['return_reference'])->whereNotNull('authorized_at')
                ->whereIn('state', ['authorized', 'inspection'])->value('id');
            if ($returnId === null || ! $dispatch->hasStockApplied()) {
                return [null, 'return_unavailable'];
            }
        }

        $key = $returnId === null ? 'outbound' : 'return-'.$returnId;
        $label = IntegrationCarrierLabel::query()->where('goods_dispatch_id', $dispatch->id)->where('target_key', $key)->first();
        if (! $label && in_array($dispatch->status, [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_CANCELLED], true)) {
            return [null, 'shipment_unavailable'];
        }

        if (! $label) {
            try {
                $label = IntegrationCarrierLabel::query()->create([
                    'goods_dispatch_id' => $dispatch->id, 'target_key' => $key,
                    'connection_id' => $operation->connection_id, 'return_case_id' => $returnId,
                    'tracking' => 'LAB-'.$operation->connection_id.'-'.$dispatch->id.($isReturn ? '-R'.$returnId : ''),
                ]);
            } catch (UniqueConstraintViolationException) {
                $label = IntegrationCarrierLabel::query()->where('goods_dispatch_id', $dispatch->id)
                    ->where('target_key', $key)->lockForUpdate()->firstOrFail();
            }
        }
        if ((int) $label->connection_id !== (int) $operation->connection_id) {
            return [null, 'label_on_other_connection'];
        }
        if ($label->cancelled_at !== null) {
            return [null, 'label_cancelled'];
        }
        if ($label->wasRecentlyCreated && $operation->connection->simulate_failure && $operation->attempts === 1) {
            return [null, 'connector_timeout'];
        }

        return [[
            'provider' => 'maximo_lab', 'simulated' => true, 'dispatch_id' => $dispatch->id,
            'direction' => $isReturn ? 'return' : 'outbound', 'tracking' => $label->tracking,
            'label_text' => "SIMULACIÓN · NO VÁLIDA PARA TRANSPORTE\n{$label->tracking}\n{$dispatch->dispatchNumber()}",
        ], null];
    }

    private function cancel(IntegrationOperation $operation, GoodsDispatch $dispatch): array
    {
        $label = IntegrationCarrierLabel::query()->where('goods_dispatch_id', $dispatch->id)
            ->where('connection_id', $operation->connection_id)->where('target_key', 'outbound')->lockForUpdate()->first();
        if (! $label) {
            return [null, 'label_unavailable'];
        }
        if ($label->cancelled_at === null) {
            if ($dispatch->sent_at !== null || in_array($dispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)) {
                return [null, 'shipment_already_sent'];
            }

            $label->update(['cancelled_at' => now()]);
            if ($operation->connection->simulate_failure && $operation->attempts === 1) {
                return [null, 'connector_timeout'];
            }
        }

        return [['provider' => 'maximo_lab', 'simulated' => true, 'tracking' => $label->tracking, 'status' => 'cancelled'], null];
    }
}
