<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingGoal extends Model
{
    protected $fillable = ['activity', 'target'];

    protected function casts(): array
    {
        return ['target' => 'integer'];
    }
}
