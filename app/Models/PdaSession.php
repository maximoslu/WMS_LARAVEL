<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PdaSession extends Model
{
    protected $fillable = [
        'pda_device_id', 'pda_pin_id', 'session_hash', 'browser_session_hash', 'pin_generation', 'expires_at', 'revoked_at',
    ];

    protected $hidden = ['session_hash', 'browser_session_hash', 'pin_generation'];

    protected function casts(): array
    {
        return ['pin_generation' => 'integer', 'expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
