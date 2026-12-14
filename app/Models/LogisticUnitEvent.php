<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogisticUnitEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['event', 'user_id', 'detail'];

    protected function casts(): array
    {
        return ['detail' => 'array'];
    }
}
