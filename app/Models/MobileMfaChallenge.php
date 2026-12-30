<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class MobileMfaChallenge extends Model
{
    protected $fillable = [
        'user_id', 'challenge_hash', 'installation_id', 'platform', 'factor_version', 'password_stamp',
        'expires_at', 'attempts', 'used_at',
    ];

    protected $hidden = ['challenge_hash', 'password_stamp'];

    protected function casts(): array
    {
        return [
            'factor_version' => 'integer',
            'expires_at' => 'immutable_datetime',
            'attempts' => 'integer',
            'used_at' => 'immutable_datetime',
        ];
    }
}
