<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MobileSession extends Model
{
    protected $fillable = [
        'user_id', 'installation_id', 'installation_hash', 'platform', 'factor_version', 'password_stamp',
        'access_hash', 'previous_access_hash', 'refresh_hash', 'access_expires_at', 'refresh_expires_at', 'revoked_at',
    ];

    protected $hidden = ['access_hash', 'previous_access_hash', 'refresh_hash', 'password_stamp', 'lab_inbound_alert_consent'];

    protected function casts(): array
    {
        return [
            'factor_version' => 'integer',
            'lab_inbound_alert_consent' => 'boolean',
            'access_expires_at' => 'immutable_datetime',
            'refresh_expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
