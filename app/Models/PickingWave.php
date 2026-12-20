<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PickingWave extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['cutoff_date' => 'immutable_date'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PickingWaveOrder::class);
    }

    public function consolidationLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'consolidation_location_id');
    }
}
