<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PickingWaveEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['assignment_id', 'fingerprint'];
}
