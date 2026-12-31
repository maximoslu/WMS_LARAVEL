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

    public function canConfirmByLabel(): bool
    {
        return filled($this->plan['logistic_unit'] ?? null) && empty($this->plan['serials']);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(StockReservation::class, 'stock_reservation_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(OperationalTaskStep::class, 'operational_task_step_id');
    }

    public function picking(): BelongsTo
    {
        return $this->belongsTo(GuidedPickingRun::class, 'guided_picking_id');
    }
}
