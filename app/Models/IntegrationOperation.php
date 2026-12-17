<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationOperation extends Model
{
    public const ORDER = 'order';

    public const WEBHOOK = 'webhook';

    public const LABEL = 'transport_label';

    public const SCOPES = [self::ORDER => 'orders.write', self::WEBHOOK => 'webhooks.read', self::LABEL => 'transport.write'];

    public const PENDING = 'pending';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    protected $attributes = ['attempts' => 0, 'manual_retry' => false];

    protected $fillable = ['kind', 'request_key', 'external_id', 'fingerprint', 'payload', 'result', 'history',
        'status', 'attempts', 'manual_retry', 'available_at', 'last_error', 'order_id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'result' => 'array',
            'history' => 'array',
            'attempts' => 'integer',
            'manual_retry' => 'boolean',
            'available_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(IntegrationConnection::class);
    }
}
