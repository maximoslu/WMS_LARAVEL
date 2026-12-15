<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PdaPin extends Model
{
    protected $fillable = ['user_id', 'client_id', 'warehouse_id', 'pin_hash', 'generation', 'revoked_at'];

    protected $hidden = ['pin_hash', 'generation'];

    protected function casts(): array
    {
        return ['generation' => 'integer', 'revoked_at' => 'immutable_datetime'];
    }
}
