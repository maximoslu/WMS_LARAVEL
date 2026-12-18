<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationCarrierLabel extends Model
{
    protected $fillable = ['connection_id', 'goods_dispatch_id', 'return_case_id', 'target_key', 'tracking', 'cancelled_at'];

    protected function casts(): array
    {
        return ['cancelled_at' => 'datetime'];
    }
}
