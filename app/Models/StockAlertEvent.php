<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAlertEvent extends Model
{
    public const STATUS_WARNING = 'warning';

    public const STATUS_CRITICAL = 'critical';

    public const STATUS_ACKNOWLEDGED = 'acknowledged';

    public const STATUS_SILENCED = 'silenced';

    public const STATUS_RESOLVED = 'resolved';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'recipients' => 'array',
            'coverage_days' => 'decimal:2',
            'estimated_exhaustion_date' => 'date',
            'triggered_at' => 'datetime',
            'notified_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'silenced_until' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function scopePendingAction(Builder $query): Builder
    {
        return $query->whereNull('resolved_at')
            ->where(fn (Builder $events) => $events->whereNull('silenced_until')->orWhere('silenced_until', '<=', now()));
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(StockAlertRule::class, 'stock_alert_rule_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
