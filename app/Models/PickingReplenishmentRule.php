<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PickingReplenishmentRule extends Model
{
    protected $guarded = [];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function reserve(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'reserve_location_id');
    }

    public function picking(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'picking_location_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'managed_by');
    }

    public function open(): HasOne
    {
        return $this->hasOne(PickingReplenishment::class, 'rule_id')->whereNull('closed_at');
    }
}
