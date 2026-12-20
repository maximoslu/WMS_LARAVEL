<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationOperation extends Model
{
    public const ORDER = 'order';

    public const RECEIPT_NOTICE = 'receipt_notice';

    public const RETURN_REQUEST = 'return_request';

    public const WEBHOOK = 'webhook';

    public const LABEL = 'transport_label';

    public const SHOP_CHANGE = 'shop_change';

    public const SHOP_CANCEL = 'shop_cancel';

    public const LABEL_CANCEL = 'transport_cancel';

    public const RETURN_LABEL = 'transport_return';

    public const SCOPES = [
        self::ORDER => 'orders.write', self::WEBHOOK => 'webhooks.read', self::LABEL => 'transport.write',
        self::LABEL_CANCEL => 'transport.write', self::RETURN_LABEL => 'transport.write',
        self::SHOP_CHANGE => 'orders.write', self::SHOP_CANCEL => 'orders.write',
        self::RECEIPT_NOTICE => 'receipts.write', self::RETURN_REQUEST => 'returns.write',
    ];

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
