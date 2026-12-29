<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientAcademyAttempt extends Model
{
    protected $fillable = ['user_id', 'client_id', 'module', 'revision', 'passed_in_attempt', 'challenge_in_attempt',
        'assessment_passed_at', 'challenge_completed_at'];

    protected $attributes = ['revision' => 0, 'passed_in_attempt' => false, 'challenge_in_attempt' => false];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'passed_in_attempt' => 'boolean', 'challenge_in_attempt' => 'boolean',
            'assessment_passed_at' => 'datetime', 'challenge_completed_at' => 'datetime'];
    }
}
