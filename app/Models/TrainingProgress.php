<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingProgress extends Model
{
    protected $table = 'training_progress';

    protected $fillable = ['user_id', 'lesson', 'lesson_version', 'step', 'revision', 'corrections', 'completed_at'];

    protected $attributes = ['step' => 0, 'revision' => 0, 'corrections' => 0];

    protected function casts(): array
    {
        return ['lesson_version' => 'integer', 'step' => 'integer', 'revision' => 'integer',
            'corrections' => 'integer', 'completed_at' => 'datetime'];
    }
}
