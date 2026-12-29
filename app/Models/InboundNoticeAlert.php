<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

final class InboundNoticeAlert extends Model
{
    public const DUE_TODAY = 'due_today';

    public const OVERDUE = 'overdue';

    protected $fillable = [
        'inbound_notice_id', 'expected_on', 'pending_units', 'priority',
        'opened_at', 'acknowledged_at', 'acknowledged_by', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'expected_on' => 'date',
            'pending_units' => 'integer',
            'opened_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(InboundNotice::class, 'inbound_notice_id');
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function history(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    public function priorityLabel(): string
    {
        return $this->priority === self::OVERDUE ? 'Fecha vencida' : 'Previsto para hoy';
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->resolved_at !== null => 'Resuelta',
            $this->acknowledged_at !== null => 'Reconocida',
            default => 'Pendiente de revisión',
        };
    }
}
