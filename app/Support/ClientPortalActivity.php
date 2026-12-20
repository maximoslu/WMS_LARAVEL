<?php

namespace App\Support;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use Illuminate\Database\Eloquent\Builder;

final class ClientPortalActivity
{
    public static function movements(int $clientId): Builder
    {
        return InventoryMovement::query()->where('client_id', $clientId)
            ->whereIn('movement_type', [InventoryMovement::RECEIPT, InventoryMovement::DISPATCH])
            ->where('source', 'live')->where('units_delta', '<>', 0);
    }

    public static function incidents(int $clientId): Builder
    {
        return TodayDashboard::receiptIncidents(GoodsReceipt::query()->where('client_id', $clientId))
            ->whereNotNull('document_path')->where('document_path', '<>', '');
    }
}
