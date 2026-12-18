<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingWorkspace extends Model
{
    protected $fillable = ['client_id', 'warehouse_id', 'lab_name', 'device_label', 'modules', 'scenario_items', 'recognitions_enabled', 'revision'];

    protected function casts(): array
    {
        return ['modules' => 'array', 'scenario_items' => 'array', 'recognitions_enabled' => 'boolean', 'revision' => 'integer'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(TrainingProgress::class, 'workspace_id');
    }

    public function goals(): HasMany
    {
        return $this->hasMany(TrainingGoal::class, 'workspace_id');
    }
}
