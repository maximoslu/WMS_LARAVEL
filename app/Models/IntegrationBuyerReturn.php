<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationBuyerReturn extends Model
{
    protected $table = 'integration_buyer_returns';

    protected $fillable = ['dispatch_id', 'public_id', 'request_key', 'fingerprint', 'reason', 'comment'];

    protected $hidden = ['fingerprint', 'request_key'];

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(GoodsDispatch::class);
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ReturnCase::class, 'return_case_id');
    }
}
