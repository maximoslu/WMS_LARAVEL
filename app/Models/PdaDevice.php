<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PdaDevice extends Model
{
    protected $fillable = [
        'client_id', 'warehouse_id', 'registered_by', 'label', 'device_hash',
        'failed_attempts', 'attempts_expires_at', 'revoked_at',
    ];

    protected $hidden = ['device_hash', 'failed_attempts', 'attempts_expires_at'];

    protected function casts(): array
    {
        return [
            'failed_attempts' => 'integer',
            'attempts_expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
