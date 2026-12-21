<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OperationalTask extends Model
{
    public const PENDING = 'pending';

    public const IN_PROGRESS = 'in_progress';

    public const PAUSED = 'paused';

    public const INCIDENT = 'incident';

    public const CLOSED = 'closed';

    public const CANCELLED = 'cancelled';

    public const TERMINAL_STATES = [self::CLOSED, self::CANCELLED];

    public const PRIORITIES = ['urgent' => 1, 'high' => 2, 'normal' => 3, 'low' => 4];

    protected $guarded = [];

    protected $hidden = ['creation_key', 'assignment_id', 'assignment_session_hash'];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'version' => 'integer',
            'started_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'assignment_expires_at' => 'immutable_datetime',
        ];
    }

    public function hasActiveAssignment(): bool
    {
        return $this->assignment_id !== null && $this->assignment_expires_at?->isFuture() === true;
    }

    public function forgetAssignment(): void
    {
        $this->fill(['assignment_id' => null, 'assignment_session_hash' => null, 'assignment_expires_at' => null]);
    }

    public function nextStep(): ?OperationalTaskStep
    {
        return $this->steps->first(fn (OperationalTaskStep $step) => $step->status !== OperationalTaskStep::CONFIRMED
            && ($step->required || $step->status === self::IN_PROGRESS));
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(OperationalTaskStep::class)->orderBy('position');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OperationalTaskEvent::class);
    }
}
