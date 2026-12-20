<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IntegrationBuyerGrant extends Model
{
    protected $fillable = ['operation_id', 'buyer_ref_hash', 'token_hash', 'can_request_return', 'expires_at', 'revoked_at'];

    protected $hidden = ['buyer_ref_hash', 'token_hash'];

    protected function casts(): array
    {
        return ['can_request_return' => 'boolean', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function returnRequests(): HasMany
    {
        return $this->hasMany(IntegrationBuyerReturn::class, 'grant_id');
    }
}
