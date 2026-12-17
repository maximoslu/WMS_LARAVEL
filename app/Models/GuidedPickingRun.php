<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GuidedPickingRun extends Model
{
    protected $table = 'guided_pickings';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'handoff' => 'array',
            'handed_off_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(OperationalTask::class, 'operational_task_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(MerchandiseRequest::class, 'merchandise_request_id');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'continued_from_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GuidedPickingLine::class, 'guided_picking_id');
    }
}
