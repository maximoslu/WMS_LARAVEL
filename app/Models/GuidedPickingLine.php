<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuidedPickingLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'plan' => 'array',
            'observation' => 'array',
            'planned_units' => 'integer',
            'picked_units' => 'integer',
        ];
    }

    public function picking(): BelongsTo
    {
        return $this->belongsTo(GuidedPickingRun::class, 'guided_picking_id');
    }
}
