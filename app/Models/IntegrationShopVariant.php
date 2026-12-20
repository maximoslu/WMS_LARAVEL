<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationShopVariant extends Model
{
    protected $fillable = ['item_id', 'external_sku', 'line_type', 'simulated_available', 'last_discrepancy', 'reconciled_at'];

    protected function casts(): array
    {
        return ['simulated_available' => 'integer', 'last_discrepancy' => 'integer', 'reconciled_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
