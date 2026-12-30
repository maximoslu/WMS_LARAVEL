<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GoodsReceiptDocumentCapture extends Model
{
    protected $fillable = [
        'goods_receipt_id', 'client_id', 'user_id', 'capture_key', 'token_hash', 'document_revision',
        'expires_at', 'completed_at', 'revoked_at', 'upload_fingerprint',
    ];

    protected $hidden = ['capture_key', 'token_hash', 'document_revision', 'upload_fingerprint'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
