<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PickingWaveOrder extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function wave(): BelongsTo
    {
        return $this->belongsTo(PickingWave::class, 'picking_wave_id');
    }

    public function picking(): BelongsTo
    {
        return $this->belongsTo(GuidedPickingRun::class, 'guided_picking_id');
    }

    public function latestEvent(): HasOne
    {
        return $this->hasOne(PickingWaveEvent::class)->latestOfMany();
    }
}
