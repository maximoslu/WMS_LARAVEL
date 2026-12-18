<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CapacityScenario extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['created_by', 'name', 'assumptions', 'projection'];

    protected function casts(): array
    {
        return ['assumptions' => 'array', 'projection' => 'array'];
    }
}
