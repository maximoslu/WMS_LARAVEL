<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OperationalTask extends Model
{
    public const PENDING = 'pending';

    public const IN_PROGRESS = 'in_progress';

    public const PAUSED = 'paused';

    public const INCIDENT = 'incident';

    public const CLOSED = 'closed';

    public const PRIORITIES = ['urgent' => 1, 'high' => 2, 'normal' => 3, 'low' => 4];

    protected $guarded = [];

    protected $hidden = ['creation_key'];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'version' => 'integer',
            'started_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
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
